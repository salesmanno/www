<?php
declare(strict_types=1);

/**
 * Discovers active public offerings across tenant subdomains for the main landing page.
 * Read-only, schema-defensive, and aligned with the subdomain share-code URL contract.
 */
final class PublicSubdomainOffers
{
    private const RESERVED_SUBDOMAINS = [
        'www', 'admin', 'api', 'mail', 'ftp', 'localhost', 'saas-portal', 'saas_portal',
    ];

    private const TYPE_LABELS = [
        'event' => 'Arrangement',
        'rental' => 'Utleie',
        'membership' => 'Medlemskap',
        'reservation' => 'Timebestilling',
        'announcement' => 'Nyhet',
    ];

    private const RENTAL_CATEGORY_LABELS = [
        'venue' => 'Lokale',
        'cabin' => 'Hytte',
        'vehicle' => 'Kjøretøy',
        'tool' => 'Verktøy',
        'tools' => 'Verktøy',
        'trailer' => 'Tilhenger',
        'office' => 'Kontor',
        'parking' => 'Parkering',
        'residence' => 'Bolig',
        'container' => 'Container',
        'rv' => 'Bobil',
        'sports_equipment' => 'Sportsutstyr',
    ];

    private const NORWEGIAN_MONTHS = [
        1 => 'jan', 2 => 'feb', 3 => 'mar', 4 => 'apr', 5 => 'mai', 6 => 'jun',
        7 => 'jul', 8 => 'aug', 9 => 'sep', 10 => 'okt', 11 => 'nov', 12 => 'des',
    ];

    private array $tables = [];
    private array $columns = [];

    public function __construct(private PDO $db)
    {
        $driver = (string)$db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = match ($driver) {
            'mysql' => 'SHOW TABLES',
            'sqlite' => "SELECT name FROM sqlite_master WHERE type = 'table'",
            'pgsql' => 'SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema()',
            default => throw new RuntimeException('Unsupported database driver.'),
        };
        foreach ($db->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $this->tables[strtolower((string)$table)] = (string)$table;
        }
    }

    private function quote(string $name): string
    {
        $char = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`' : '"';
        return $char . str_replace($char, $char . $char, $name) . $char;
    }

    private function rows(string $name, array $required, array $optional = []): array
    {
        $table = $this->tables[strtolower($name)] ?? null;
        if ($table === null) {
            return [];
        }
        if (!isset($this->columns[$table])) {
            $driver = (string)$this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $cols = $this->db->query('SHOW COLUMNS FROM ' . $this->quote($table))->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($driver === 'sqlite') {
                $cols = array_column(
                    $this->db->query('PRAGMA table_info(' . $this->quote($table) . ')')->fetchAll(PDO::FETCH_ASSOC),
                    'name'
                );
            } else {
                $stmt = $this->db->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ?');
                $stmt->execute([$table]);
                $cols = $stmt->fetchAll(PDO::FETCH_COLUMN);
            }
            $this->columns[$table] = array_combine(array_map('strtolower', $cols), $cols) ?: [];
        }
        $available = $this->columns[$table];
        foreach ($required as $col) {
            if (!isset($available[$col])) {
                return [];
            }
        }
        $fields = array_intersect_key($available, array_flip(array_unique(array_merge($required, $optional))));
        $select = implode(
            ', ',
            array_map(fn($actual, $alias) => $this->quote($actual) . ' AS ' . $this->quote($alias), $fields, array_keys($fields))
        );
        return $this->db->query('SELECT ' . $select . ' FROM ' . $this->quote($table))->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function on(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 't', 'true'], true);
    }

    private static function isPublicRow(array $row): bool
    {
        foreach (['is_active', 'is_public', 'is_visible', 'is_published'] as $key) {
            if (array_key_exists($key, $row) && !self::on($row[$key])) {
                return false;
            }
        }
        foreach (['is_private', 'requires_login', 'is_member_exclusive', 'member_exclusive', 'noindex', 'is_noindex'] as $key) {
            if (self::on($row[$key] ?? false)) {
                return false;
            }
        }
        if (!empty($row['deleted_at'])) {
            return false;
        }
        return true;
    }

    private static function safeShareCode(mixed $value): ?string
    {
        $code = trim((string)($value ?? ''));
        if ($code === '' || !preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $code)) {
            return null;
        }
        return $code;
    }

    private static function safeImageUrl(mixed $value): ?string
    {
        $url = trim((string)($value ?? ''));
        if ($url === '' || !preg_match('#^https://[^\s<>"\']{4,2000}$#iD', $url)) {
            return null;
        }
        return $url;
    }

    private static function cleanSummary(mixed $value, int $maxLength = 135): string
    {
        $text = html_entity_decode(strip_tags((string)($value ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return '';
        }
        if (mb_strlen($text, 'UTF-8') <= $maxLength) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $maxLength - 1, 'UTF-8'), " \t\n\r\0\x0B.,;:-") . '…';
    }

    private static function formatDate(?string $dateStr): ?string
    {
        if (!is_string($dateStr) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim($dateStr), $m)) {
            return null;
        }
        $year = (int)$m[1];
        $month = (int)$m[2];
        $day = (int)$m[3];
        if (!checkdate($month, $day, $year)) {
            return null;
        }
        $monthName = self::NORWEGIAN_MONTHS[$month] ?? (string)$month;
        return "{$day}. {$monthName} {$year}";
    }

    /**
     * @return array{offers:array<int,array<string,mixed>>, companies:array<int,array<string,mixed>>}
     */
    public function listPublicOffers(?DateTimeImmutable $now = null): array
    {
        $zone = new DateTimeZone('Europe/Oslo');
        $now = $now ? $now->setTimezone($zone) : new DateTimeImmutable('now', $zone);
        $today = $now->format('Y-m-d');

        $companyRows = $this->rows('tenant_companies', ['id', 'subdomain'], ['name', 'is_active', 'logo_url']);
        $companies = [];
        $companyList = [];
        foreach ($companyRows as $c) {
            if (array_key_exists('is_active', $c) && !self::on($c['is_active'])) {
                continue;
            }
            $subdomain = strtolower(trim((string)$c['subdomain']));
            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $subdomain)
                || in_array($subdomain, self::RESERVED_SUBDOMAINS, true)) {
                continue;
            }
            $companyName = trim((string)($c['name'] ?? ''));
            if ($companyName === '') {
                $companyName = ucfirst($subdomain);
            }
            $entry = [
                'id' => (string)$c['id'],
                'name' => $companyName,
                'subdomain' => $subdomain,
                'url' => "https://{$subdomain}.salesman.no/",
                'logo_url' => self::safeImageUrl($c['logo_url'] ?? null),
            ];
            $companies[(string)$c['id']] = $entry;
            $companyList[] = [
                'name' => $entry['name'],
                'subdomain' => $entry['subdomain'],
                'url' => $entry['url'],
            ];
        }

        $offers = [];

        // 1. Upcoming / ongoing events
        foreach ($this->rows('events_eventdata', ['company_id', 'share_code', 'title'], [
            'description', 'start_date', 'start_time', 'end_date', 'venue_name', 'event_city',
            'event_image_url', 'is_active', 'is_member_exclusive', 'deleted_at', 'created_at',
        ]) as $row) {
            $company = $companies[(string)$row['company_id']] ?? null;
            $code = self::safeShareCode($row['share_code'] ?? null);
            if (!$company || !$code || !self::isPublicRow($row)) {
                continue;
            }
            $startDate = is_string($row['start_date'] ?? null) ? substr(trim($row['start_date']), 0, 10) : '';
            $endDate = is_string($row['end_date'] ?? null) && trim($row['end_date']) !== ''
                ? substr(trim($row['end_date']), 0, 10)
                : $startDate;
            if ($endDate !== '' && $endDate < $today) {
                continue;
            }
            $title = trim((string)($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $metaParts = [];
            if ($formatted = self::formatDate($startDate)) {
                $metaParts[] = $formatted;
            }
            $place = trim((string)($row['venue_name'] ?? ''));
            if ($place === '') {
                $place = trim((string)($row['event_city'] ?? ''));
            }
            if ($place !== '') {
                $metaParts[] = $place;
            }
            $offers[] = [
                'type' => 'event',
                'type_label' => self::TYPE_LABELS['event'],
                'title' => $title,
                'summary' => self::cleanSummary($row['description'] ?? ''),
                'meta' => implode(' · ', $metaParts),
                'image_url' => self::safeImageUrl($row['event_image_url'] ?? null),
                'company_name' => $company['name'],
                'subdomain' => $company['subdomain'],
                'company_url' => $company['url'],
                'url' => $company['url'] . $code . '?type=event',
                '_sort_group' => 1,
                '_sort_key' => $startDate !== '' ? $startDate : '9999-12-31',
            ];
        }

        // 2. Rentals
        $rentalTable = isset($this->tables['rental_objects']) ? 'rental_objects' : 'rental_object';
        foreach ($this->rows($rentalTable, ['company_id', 'share_code'], [
            'object_name', 'name', 'title', 'description', 'category', 'image_url',
            'is_active', 'is_available', 'member_exclusive', 'is_member_exclusive', 'deleted_at', 'created_at',
        ]) as $row) {
            $company = $companies[(string)$row['company_id']] ?? null;
            $code = self::safeShareCode($row['share_code'] ?? null);
            if (!$company || !$code || !self::isPublicRow($row)) {
                continue;
            }
            if (array_key_exists('is_available', $row) && !self::on($row['is_available'])) {
                continue;
            }
            $title = trim((string)($row['object_name'] ?? $row['name'] ?? $row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $rawCat = trim((string)($row['category'] ?? ''));
            $catKey = strtolower($rawCat);
            $catLabel = self::RENTAL_CATEGORY_LABELS[$catKey] ?? $rawCat;
            $offers[] = [
                'type' => 'rental',
                'type_label' => self::TYPE_LABELS['rental'],
                'title' => $title,
                'summary' => self::cleanSummary($row['description'] ?? ''),
                'meta' => $catLabel,
                'image_url' => self::safeImageUrl($row['image_url'] ?? null),
                'company_name' => $company['name'],
                'subdomain' => $company['subdomain'],
                'company_url' => $company['url'],
                'url' => $company['url'] . $code . '?type=rental',
                '_sort_group' => 2,
                '_sort_key' => strtolower($title),
            ];
        }

        // 3. Memberships
        foreach ($this->rows('membership_plans', ['company_id', 'share_code', 'name'], [
            'description', 'billing_cycle', 'image_url', 'is_active', 'for_sale', 'deleted_at', 'created_at',
        ]) as $row) {
            $company = $companies[(string)$row['company_id']] ?? null;
            $code = self::safeShareCode($row['share_code'] ?? null);
            if (!$company || !$code || !self::isPublicRow($row)) {
                continue;
            }
            if (array_key_exists('for_sale', $row) && !self::on($row['for_sale'])) {
                continue;
            }
            $title = trim((string)($row['name'] ?? ''));
            if ($title === '') {
                continue;
            }
            $offers[] = [
                'type' => 'membership',
                'type_label' => self::TYPE_LABELS['membership'],
                'title' => $title,
                'summary' => self::cleanSummary($row['description'] ?? ''),
                'meta' => '',
                'image_url' => self::safeImageUrl($row['image_url'] ?? null),
                'company_name' => $company['name'],
                'subdomain' => $company['subdomain'],
                'company_url' => $company['url'],
                'url' => $company['url'] . $code . '?type=membership',
                '_sort_group' => 3,
                '_sort_key' => strtolower($title),
            ];
        }

        // 4. Reservations
        foreach ($this->rows('reservation_services', ['company_id', 'share_code'], [
            'service_name', 'name', 'title', 'description', 'duration_minutes', 'img_url', 'image_url',
            'is_active', 'member_exclusive', 'is_member_exclusive', 'deleted_at', 'created_at',
        ]) as $row) {
            $company = $companies[(string)$row['company_id']] ?? null;
            $code = self::safeShareCode($row['share_code'] ?? null);
            if (!$company || !$code || !self::isPublicRow($row)) {
                continue;
            }
            $title = trim((string)($row['service_name'] ?? $row['name'] ?? $row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $duration = isset($row['duration_minutes']) && (int)$row['duration_minutes'] > 0
                ? (int)$row['duration_minutes'] . ' min'
                : '';
            $offers[] = [
                'type' => 'reservation',
                'type_label' => self::TYPE_LABELS['reservation'],
                'title' => $title,
                'summary' => self::cleanSummary($row['description'] ?? ''),
                'meta' => $duration,
                'image_url' => self::safeImageUrl($row['img_url'] ?? $row['image_url'] ?? null),
                'company_name' => $company['name'],
                'subdomain' => $company['subdomain'],
                'company_url' => $company['url'],
                'url' => $company['url'] . $code . '?type=reservation',
                '_sort_group' => 4,
                '_sort_key' => strtolower($title),
            ];
        }

        // 5. Public announcements with share_code
        foreach ($this->rows('tenant_announcements', ['company_id', 'share_code', 'title'], [
            'content', 'is_published', 'target_audience', 'publish_at', 'expire_at', 'image_url', 'deleted_at', 'created_at',
        ]) as $row) {
            $company = $companies[(string)$row['company_id']] ?? null;
            $code = self::safeShareCode($row['share_code'] ?? null);
            if (!$company || !$code || !self::isPublicRow($row)) {
                continue;
            }
            if (isset($row['target_audience']) && !in_array(strtolower((string)$row['target_audience']), ['all', 'public'], true)) {
                continue;
            }
            if (!self::announcementWindowOpen($row, $now, $zone)) {
                continue;
            }
            $title = trim((string)($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $pubDate = self::formatDate(is_string($row['publish_at'] ?? null) ? $row['publish_at'] : null);
            $offers[] = [
                'type' => 'announcement',
                'type_label' => self::TYPE_LABELS['announcement'],
                'title' => $title,
                'summary' => self::cleanSummary($row['content'] ?? ''),
                'meta' => $pubDate ?? '',
                'image_url' => self::safeImageUrl($row['image_url'] ?? null),
                'company_name' => $company['name'],
                'subdomain' => $company['subdomain'],
                'company_url' => $company['url'],
                'url' => $company['url'] . $code . '?type=announcement',
                '_sort_group' => 5,
                '_sort_key' => (string)($row['publish_at'] ?? $row['created_at'] ?? ''),
            ];
        }

        usort($offers, static function (array $a, array $b): int {
            if ($a['_sort_group'] !== $b['_sort_group']) {
                return $a['_sort_group'] <=> $b['_sort_group'];
            }
            if ($a['type'] === 'announcement') {
                return strcmp($b['_sort_key'], $a['_sort_key']);
            }
            return strcmp($a['_sort_key'], $b['_sort_key']);
        });

        $cleanOffers = [];
        $seenUrls = [];
        foreach ($offers as $offer) {
            if (isset($seenUrls[$offer['url']])) {
                continue;
            }
            $seenUrls[$offer['url']] = true;
            unset($offer['_sort_group'], $offer['_sort_key']);
            $cleanOffers[] = $offer;
        }

        return [
            'offers' => $cleanOffers,
            'companies' => $companyList,
        ];
    }

    private static function announcementWindowOpen(array $row, DateTimeImmutable $now, DateTimeZone $zone): bool
    {
        foreach (['publish_at', 'expire_at'] as $field) {
            if (empty($row[$field])) {
                continue;
            }
            try {
                $dt = new DateTimeImmutable((string)$row[$field], $zone);
            } catch (Throwable $e) {
                return false;
            }
            if ($field === 'publish_at' && $dt > $now) {
                return false;
            }
            if ($field === 'expire_at' && $dt <= $now) {
                return false;
            }
        }
        return true;
    }
}
