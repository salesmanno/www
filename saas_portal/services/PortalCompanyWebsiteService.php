<?php
declare(strict_types=1);

class PortalWebsiteSchemaException extends RuntimeException {}

/** Manages company website header/navigation alpha and nav_style settings in tenant_website_general. */
final class PortalCompanyWebsiteService
{
    public const NAVIGATION_STYLES = ['top', 'header', 'side'];

    public const NAV_STYLES = [
        'line',
        'none',
        'micro_dot',
        'top_accent',
        'outline_capsule',
        'tonal_backdrop',
        'recessed_brackets',
        'slim_underline',
        'editorial_offset',
        'stepped_arch',
        'split_brutalist',
        'minimalist_index',
        'frosted_gallery',
    ];

    public const EDITABLE_FIELDS = [
        'navigation_style',
        'header_bg_alpha',
        'nav_bg_alpha',
        'nav_style',
    ];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function isSqlite(): bool
    {
        return strtolower((string)$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    }

    /** @return list<string> */
    private function tableColumns(string $table): array
    {
        if ($this->isSqlite()) {
            $rows = $this->db->query("PRAGMA table_info(`{$table}`)")->fetchAll(PDO::FETCH_ASSOC);
            return array_values(array_map(static fn(array $r): string => (string)$r['name'], $rows));
        }
        return array_values($this->db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN));
    }

    private function tableExists(string $table): bool
    {
        if ($this->isSqlite()) {
            $stmt = $this->db->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?");
            $stmt->execute([$table]);
            return (bool)$stmt->fetchColumn();
        }
        $stmt = $this->db->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $stmt->execute([$table]);
        return (bool)$stmt->fetchColumn();
    }

    private function requireTransactional(array $tables): void
    {
        if ($this->isSqlite()) {
            return;
        }
        $stmt = $this->db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        foreach ($tables as $table) {
            $stmt->execute([$table]);
            if (strcasecmp((string)$stmt->fetchColumn(), 'InnoDB') !== 0) {
                throw new RuntimeException('Oppsettet støtter ikke sikker lagring. Ingen endringer er gjort.');
            }
        }
    }

    private function company(string $companyId, bool $lock = false): array
    {
        if ($companyId === '' || strlen($companyId) > 64) {
            throw new InvalidArgumentException('Ugyldig bedrifts-ID.');
        }
        $companyCols = $this->tableColumns('tenant_companies');
        $select = ['id', 'name'];
        foreach (['subdomain', 'logo_url'] as $opt) {
            if (in_array($opt, $companyCols, true)) {
                $select[] = $opt;
            }
        }
        $sql = 'SELECT ' . implode(', ', $select) . ' FROM tenant_companies WHERE id = ?' . ($lock && !$this->isSqlite() ? ' FOR UPDATE' : '');
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new InvalidArgumentException('Bedriften finnes ikke.');
        }
        return $row;
    }

    public static function normalizeAlpha(mixed $value, string $fieldLabel): float
    {
        if (is_bool($value) || (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric(trim($value))))) {
            throw new InvalidArgumentException("{$fieldLabel} må være et tall mellom 0 og 1.");
        }
        $float = (float)$value;
        if (!is_finite($float) || $float < 0.0 || $float > 1.0) {
            throw new InvalidArgumentException("{$fieldLabel} må være mellom 0 og 1.");
        }
        return round($float, 2);
    }

    public static function effectiveAlphas(string $navigationStyle, float $headerAlpha, float $navAlpha): array
    {
        if ($navigationStyle === 'header') {
            $combined = min($headerAlpha, $navAlpha);
            return [
                'effective_header_bg_alpha' => $combined,
                'effective_nav_bg_alpha' => $combined,
            ];
        }
        return [
            'effective_header_bg_alpha' => $headerAlpha,
            'effective_nav_bg_alpha' => $navAlpha,
        ];
    }

    public function get(string $companyId): array
    {
        $company = $this->company($companyId);
        if (!$this->tableExists('tenant_website_general')) {
            throw new PortalWebsiteSchemaException('Tabellen tenant_website_general finnes ikke i den aktive databasen.');
        }

        $columns = $this->tableColumns('tenant_website_general');
        $available = array_values(array_intersect(self::EDITABLE_FIELDS, $columns));
        $missing = array_values(array_diff(self::EDITABLE_FIELDS, $columns));

        $previewCandidates = [
            'site_title',
            'primary_color',
            'secondary_color',
            'header_bg_color',
            'nav_bg_color',
            'body_bg_color',
            'header_bg_image',
            'header_background_image',
            'hero_image_url',
        ];
        $selectCols = array_values(array_unique(array_merge(
            ['company_id'],
            $available,
            array_values(array_intersect($previewCandidates, $columns))
        )));

        $quoted = implode(', ', array_map(static fn(string $c): string => "`{$c}`", $selectCols));
        $stmt = $this->db->prepare("SELECT {$quoted} FROM tenant_website_general WHERE company_id = ? LIMIT 1");
        $stmt->execute([$companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $navigationStyle = isset($row['navigation_style']) && in_array((string)$row['navigation_style'], self::NAVIGATION_STYLES, true)
            ? (string)$row['navigation_style']
            : 'top';

        $headerAlpha = array_key_exists('header_bg_alpha', $row) && $row['header_bg_alpha'] !== null && is_numeric($row['header_bg_alpha'])
            ? max(0.0, min(1.0, round((float)$row['header_bg_alpha'], 2)))
            : 1.0;

        $navAlpha = array_key_exists('nav_bg_alpha', $row) && $row['nav_bg_alpha'] !== null && is_numeric($row['nav_bg_alpha'])
            ? max(0.0, min(1.0, round((float)$row['nav_bg_alpha'], 2)))
            : 1.0;

        $navStyle = isset($row['nav_style']) && in_array((string)$row['nav_style'], self::NAV_STYLES, true)
            ? (string)$row['nav_style']
            : 'line';

        $effective = self::effectiveAlphas($navigationStyle, $headerAlpha, $navAlpha);

        $headerBgImage = '';
        foreach (['header_bg_image', 'header_background_image'] as $imgCol) {
            if (!empty($row[$imgCol]) && is_string($row[$imgCol])) {
                $headerBgImage = trim($row[$imgCol]);
                break;
            }
        }

        return [
            'settings' => [
                'navigation_style' => $navigationStyle,
                'header_bg_alpha' => $headerAlpha,
                'nav_bg_alpha' => $navAlpha,
                'nav_style' => $navStyle,
                'effective_header_bg_alpha' => $effective['effective_header_bg_alpha'],
                'effective_nav_bg_alpha' => $effective['effective_nav_bg_alpha'],
            ],
            'preview' => [
                'company_name' => (string)($company['name'] ?? ''),
                'site_title' => trim((string)($row['site_title'] ?? '')) !== '' ? (string)$row['site_title'] : (string)($company['name'] ?? ''),
                'subdomain' => (string)($company['subdomain'] ?? ''),
                'logo_url' => (string)($company['logo_url'] ?? ''),
                'primary_color' => (string)($row['primary_color'] ?? '#28635c'),
                'secondary_color' => (string)($row['secondary_color'] ?? '#4a7c73'),
                'header_bg_color' => (string)($row['header_bg_color'] ?? '#ffffff'),
                'nav_bg_color' => (string)($row['nav_bg_color'] ?? ($row['header_bg_color'] ?? '#f8faf8')),
                'header_bg_image' => $headerBgImage,
                'has_header_bg_image' => $headerBgImage !== '',
            ],
            'schema' => [
                'available_fields' => $available,
                'missing_fields' => $missing,
            ],
        ];
    }

    public function save(string $companyId, array $input): array
    {
        if (!$this->tableExists('tenant_website_general')) {
            throw new PortalWebsiteSchemaException('Tabellen tenant_website_general finnes ikke i den aktive databasen.');
        }

        $updates = [];
        if (array_key_exists('navigation_style', $input)) {
            $navPlacement = is_string($input['navigation_style']) ? trim($input['navigation_style']) : '';
            if (!in_array($navPlacement, self::NAVIGATION_STYLES, true)) {
                throw new InvalidArgumentException('Ugyldig navigasjonsplassering. Velg top, header eller side.');
            }
            $updates['navigation_style'] = $navPlacement;
        }
        if (array_key_exists('header_bg_alpha', $input)) {
            $updates['header_bg_alpha'] = self::normalizeAlpha($input['header_bg_alpha'], 'header_bg_alpha');
        }
        if (array_key_exists('nav_bg_alpha', $input)) {
            $updates['nav_bg_alpha'] = self::normalizeAlpha($input['nav_bg_alpha'], 'nav_bg_alpha');
        }
        if (array_key_exists('nav_style', $input)) {
            $navStyle = is_string($input['nav_style']) ? trim($input['nav_style']) : '';
            if (!in_array($navStyle, self::NAV_STYLES, true)) {
                throw new InvalidArgumentException('Ugyldig nav_style-variant.');
            }
            $updates['nav_style'] = $navStyle;
        }

        if ($updates === []) {
            throw new InvalidArgumentException('Ingen gyldige website-felter ble sendt inn.');
        }

        $columns = $this->tableColumns('tenant_website_general');
        $missing = array_values(array_diff(array_keys($updates), $columns));
        if ($missing !== []) {
            throw new PortalWebsiteSchemaException(
                'Databasen mangler følgende kolonner i tenant_website_general: ' . implode(', ', $missing) . '.'
            );
        }

        $this->requireTransactional(['tenant_companies', 'tenant_website_general']);

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $this->company($companyId, true);

            $lockSql = 'SELECT id FROM tenant_website_general WHERE company_id = ?' . (!$this->isSqlite() ? ' FOR UPDATE' : '');
            $stmt = $this->db->prepare($lockSql);
            $stmt->execute([$companyId]);
            $existingId = $stmt->fetchColumn();

            if ($existingId) {
                $setParts = array_map(static fn(string $col): string => "`{$col}` = ?", array_keys($updates));
                $sql = 'UPDATE tenant_website_general SET ' . implode(', ', $setParts) . ' WHERE company_id = ?';
                $stmt = $this->db->prepare($sql);
                $stmt->execute(array_merge(array_values($updates), [$companyId]));
            } else {
                $insert = array_merge([
                    'id' => self::uuidV4(),
                    'company_id' => $companyId,
                ], $updates);
                foreach (['is_published', 'is_enabled', 'is_active'] as $flag) {
                    if (in_array($flag, $columns, true) && !array_key_exists($flag, $insert)) {
                        $insert[$flag] = 0;
                    }
                }
                $colNames = '`' . implode('`, `', array_keys($insert)) . '`';
                $placeholders = implode(', ', array_fill(0, count($insert), '?'));
                $stmt = $this->db->prepare("INSERT INTO tenant_website_general ({$colNames}) VALUES ({$placeholders})");
                $stmt->execute(array_values($insert));
            }

            if ($ownsTransaction) {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $this->get($companyId);
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
