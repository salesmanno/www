<?php
declare(strict_types=1);

class PortalWebsiteSchemaException extends RuntimeException {}

/**
 * Manages company website presentation & operational settings in tenant_website_general.
 * Matches the documented public website settings specification and keeps SEO / system audit columns protected.
 */
final class PortalCompanyWebsiteService
{
    public const HEADER_LAYOUTS = ['standard', 'centered', 'minimal'];
    public const LOGO_POSITIONS = ['left', 'center', 'right'];
    public const NAVIGATION_STYLES = ['top', 'header', 'side'];
    public const NAV_POSITIONS = ['left', 'center', 'right', 'header left', 'header center', 'header right'];
    public const CHROME_MODES = ['static', 'dynamic'];
    public const FOOTER_LAYOUTS = ['standard', 'centered', 'minimal'];
    public const BUTTON_STYLES = ['rounded', 'square', 'pill'];

    public const SOCIALS_POSITIONS = [
        'footer',
        'left',
        'center',
        'right',
        'nav left',
        'nav center',
        'nav right',
        'header left',
        'header center',
        'header right',
    ];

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

    public const CORE_HEADER_FIELDS = [
        'navigation_style',
        'header_bg_alpha',
        'nav_bg_alpha',
        'nav_style',
    ];

    /** Columns managed elsewhere (SEO tab) or owned by the system; never writable here. */
    private const PROTECTED_COLUMNS = [
        'id',
        'company_id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'seo_title',
        'seo_description',
        'seo_keywords',
        'canonical_url',
    ];

    /**
     * Exact documented fields in tenant_website_general.
     * Types: text | textarea | url | https_url | email | color | css_length | alpha | choice | bool | ga_id | social_links
     */
    private const CURATED_FIELDS = [
        // 1. Identitet og merkevare
        'site_title' => ['type' => 'text', 'max' => 255, 'default' => ''],
        'site_description' => ['type' => 'textarea', 'max' => 10000, 'default' => ''],
        'logo_url' => ['type' => 'url', 'max' => 500, 'default' => ''],
        'favicon_url' => ['type' => 'url', 'max' => 500, 'default' => ''],
        'header_layout' => ['type' => 'choice', 'choices' => self::HEADER_LAYOUTS, 'default' => 'standard'],
        'logo_position' => ['type' => 'choice', 'choices' => self::LOGO_POSITIONS, 'aliases' => ['centered' => 'center'], 'default' => 'left'],
        'logo_height' => ['type' => 'css_length', 'max' => 32, 'default' => ''],
        'company_header_font_size' => ['type' => 'css_length', 'max' => 32, 'default' => ''],
        'font_family' => ['type' => 'text', 'max' => 150, 'default' => ''],

        // 2. Toppfelt, navigasjon og bunnfelt
        'navigation_style' => ['type' => 'choice', 'choices' => self::NAVIGATION_STYLES, 'default' => 'top'],
        'nav_position' => ['type' => 'choice', 'choices' => self::NAV_POSITIONS, 'aliases' => ['centered' => 'center', 'header centered' => 'header center'], 'default' => 'center'],
        'nav_style' => ['type' => 'choice', 'choices' => self::NAV_STYLES, 'default' => 'line'],
        'header_height' => ['type' => 'css_length', 'max' => 32, 'default' => ''],
        'header_mode' => ['type' => 'choice', 'choices' => self::CHROME_MODES, 'default' => 'dynamic'],
        'footer_mode' => ['type' => 'choice', 'choices' => self::CHROME_MODES, 'default' => 'dynamic'],
        'footer_layout' => ['type' => 'choice', 'choices' => self::FOOTER_LAYOUTS, 'default' => 'standard'],
        'socials_position' => ['type' => 'choice', 'choices' => self::SOCIALS_POSITIONS, 'aliases' => ['centered' => 'center'], 'default' => 'footer'],
        'header_bg_alpha' => ['type' => 'alpha', 'default' => 1.0],
        'nav_bg_alpha' => ['type' => 'alpha', 'default' => 1.0],

        // 3. Farger og dimensjoner
        'header_bg_color' => ['type' => 'color', 'default' => '#FFFFFF'],
        'body_bg_color' => ['type' => 'color', 'default' => '#FFFFFF'],
        'primary_color' => ['type' => 'color', 'default' => '#3366CC'],
        'secondary_color' => ['type' => 'color', 'default' => '#666666'],
        'header_text_color' => ['type' => 'color', 'default' => '#111827'],
        'hero_text_color' => ['type' => 'color', 'default' => '#111827'],
        'reservation_form_bg_color' => ['type' => 'color', 'default' => '#FFFFFF'],
        'border_radius' => ['type' => 'css_length', 'max' => 32, 'default' => ''],
        'spacing_unit' => ['type' => 'css_length', 'max' => 32, 'default' => ''],
        'button_style' => ['type' => 'choice', 'choices' => self::BUTTON_STYLES, 'default' => 'rounded'],
        'backdrop_image_url' => ['type' => 'https_url', 'max' => 500, 'default' => ''],

        // 4. Startinnhold og kontakt
        'hero_enabled' => ['type' => 'bool', 'default' => 1],
        'hero_title' => ['type' => 'text', 'max' => 255, 'default' => ''],
        'hero_description' => ['type' => 'textarea', 'max' => 10000, 'default' => ''],
        'hero_image_url' => ['type' => 'url', 'max' => 500, 'default' => ''],
        'hero_button_text' => ['type' => 'text', 'max' => 100, 'default' => ''],
        'hero_button_url' => ['type' => 'url', 'max' => 500, 'default' => ''],
        'contact_email' => ['type' => 'email', 'max' => 255, 'default' => ''],
        'contact_phone' => ['type' => 'text', 'max' => 50, 'default' => ''],
        'contact_address' => ['type' => 'textarea', 'max' => 2000, 'default' => ''],
        'social_media_links' => ['type' => 'social_links', 'max' => 10000, 'default' => ''],
        'footer_text' => ['type' => 'textarea', 'max' => 10000, 'default' => ''],
        'footer_links' => ['type' => 'textarea', 'max' => 10000, 'default' => ''],

        // 5. Startside, drift og analyse
        'homepage_module' => ['type' => 'text', 'max' => 100, 'default' => ''],
        'is_active' => ['type' => 'bool', 'default' => 1],
        'maintenance_mode' => ['type' => 'bool', 'default' => 0],
        'maintenance_message' => ['type' => 'textarea', 'max' => 10000, 'default' => ''],
        'google_analytics_id' => ['type' => 'ga_id', 'max' => 100, 'default' => ''],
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

    /** @return array<string, array{name:string, type:string, nullable:bool}> */
    private function columnMetadata(string $table): array
    {
        $meta = [];
        if ($this->isSqlite()) {
            $rows = $this->db->query("PRAGMA table_info(`{$table}`)")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $name = (string)$row['name'];
                $meta[$name] = [
                    'name' => $name,
                    'type' => strtolower((string)($row['type'] ?? 'text')),
                    'nullable' => ((int)($row['notnull'] ?? 0)) === 0,
                ];
            }
            return $meta;
        }
        $rows = $this->db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $name = (string)$row['Field'];
            $meta[$name] = [
                'name' => $name,
                'type' => strtolower((string)($row['Type'] ?? 'text')),
                'nullable' => strcasecmp((string)($row['Null'] ?? 'YES'), 'YES') === 0,
            ];
        }
        return $meta;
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
        $companyCols = array_keys($this->columnMetadata('tenant_companies'));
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

    /**
     * Normalizes alpha to 0.00–1.00.
     * Supports decimal 0–1 as well as percentage strings/numbers (>1 up to 100, e.g. "50%" or 50 -> 0.50).
     */
    public static function normalizeAlpha(mixed $value, string $fieldLabel): float
    {
        if (is_bool($value)) {
            throw new InvalidArgumentException("{$fieldLabel} må være et tall mellom 0 og 1.");
        }
        $isPercent = false;
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                throw new InvalidArgumentException("{$fieldLabel} må være et tall mellom 0 og 1.");
            }
            if (str_ends_with($trimmed, '%')) {
                $isPercent = true;
                $trimmed = trim(substr($trimmed, 0, -1));
            }
            if (!is_numeric($trimmed)) {
                throw new InvalidArgumentException("{$fieldLabel} må være et tall mellom 0 og 1.");
            }
            $float = (float)$trimmed;
        } elseif (is_int($value) || is_float($value)) {
            $float = (float)$value;
        } else {
            throw new InvalidArgumentException("{$fieldLabel} må være et tall mellom 0 og 1.");
        }

        if (!is_finite($float) || $float < 0.0) {
            throw new InvalidArgumentException("{$fieldLabel} må være mellom 0 og 1.");
        }
        if ($isPercent || $float > 1.0) {
            if ($float > 100.0) {
                throw new InvalidArgumentException("{$fieldLabel} må være mellom 0 og 1 (eller 0–100%).");
            }
            $float /= 100.0;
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

    private static function validateCuratedValue(string $field, mixed $value, array $spec): mixed
    {
        $type = $spec['type'];
        if ($type === 'alpha') {
            return self::normalizeAlpha($value, $field);
        }
        if ($type === 'choice') {
            $str = is_string($value) ? strtolower(trim(preg_replace('/\s+/', ' ', $value))) : '';
            if (isset($spec['aliases'][$str])) {
                $str = $spec['aliases'][$str];
            }
            if (!in_array($str, $spec['choices'], true)) {
                throw new InvalidArgumentException("Ugyldig verdi for {$field}.");
            }
            return $str;
        }
        if ($type === 'bool') {
            $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed === null) {
                throw new InvalidArgumentException("Ugyldig av/på-verdi for {$field}.");
            }
            return $parsed ? 1 : 0;
        }
        if ($type === 'color') {
            if (!is_string($value)) {
                throw new InvalidArgumentException("Ugyldig fargeverdi for {$field}.");
            }
            $trimmed = trim($value);
            if ($trimmed === '') {
                return '';
            }
            if (!preg_match('/^#[0-9a-f]{6}$/iD', $trimmed)) {
                throw new InvalidArgumentException("Fargen {$field} må ha formatet #RRGGBB.");
            }
            return strtoupper($trimmed);
        }
        if ($type === 'css_length') {
            if (!is_string($value) && !is_int($value) && !is_float($value)) {
                throw new InvalidArgumentException("Ugyldig størrelse for {$field}.");
            }
            $trimmed = strtolower(trim((string)$value));
            if ($trimmed === '') {
                return '';
            }
            if (strlen($trimmed) > ($spec['max'] ?? 32) || !preg_match('/^(?:0(?:\.0+)?|\d+(?:\.\d+)?(?:px|rem|em|%))$/D', $trimmed)) {
                throw new InvalidArgumentException("Ugyldig CSS-størrelse for {$field}. Bruk f.eks. 0px, 40px eller 1.5rem.");
            }
            return $trimmed;
        }
        if ($type === 'https_url') {
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $spec['max']) {
                throw new InvalidArgumentException("Ugyldig eller for lang adresse for {$field}.");
            }
            $trimmed = trim($value);
            if ($trimmed === '') {
                return '';
            }
            if (!preg_match('#^https://[^\s<>"\']+$#iD', $trimmed) || !filter_var($trimmed, FILTER_VALIDATE_URL)) {
                throw new InvalidArgumentException("{$field} må være en gyldig HTTPS-adresse (https://...).");
            }
            return $trimmed;
        }
        if ($type === 'url') {
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $spec['max']) {
                throw new InvalidArgumentException("Ugyldig eller for lang adresse for {$field}.");
            }
            $trimmed = trim($value);
            if ($trimmed === '') {
                return '';
            }
            if (preg_match('/^\s*(?:javascript|data|vbscript):/i', $trimmed)) {
                throw new InvalidArgumentException("Ugyldig adresseformat for {$field}.");
            }
            if (!preg_match('~^(?:https?://|/|#)[^\s<>"\']*$~iD', $trimmed)) {
                throw new InvalidArgumentException("{$field} må være en HTTP(S)-URL, lokal sti (/...) eller anker (#...).");
            }
            return $trimmed;
        }
        if ($type === 'social_links') {
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $spec['max']) {
                throw new InvalidArgumentException("Ugyldig eller for lang verdi for {$field}.");
            }
            $trimmed = trim($value);
            if ($trimmed === '') {
                return '';
            }
            $parts = array_filter(array_map('trim', explode(',', $trimmed)), static fn(string $p): bool => $p !== '');
            foreach ($parts as $part) {
                if (!preg_match('#^https?://[^\s<>"\']+$#iD', $part) || !filter_var($part, FILTER_VALIDATE_URL)) {
                    throw new InvalidArgumentException('Sosiale medier må være en kommadelt liste med gyldige HTTP(S)-lenker.');
                }
            }
            return implode(', ', $parts);
        }
        if ($type === 'ga_id') {
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $spec['max']) {
                throw new InvalidArgumentException("Ugyldig eller for lang verdi for {$field}.");
            }
            $trimmed = trim($value);
            if ($trimmed === '') {
                return '';
            }
            if (!preg_match('/^(?:G|GT|AW|DC)-[A-Z0-9]{4,20}$|^(?:UA)-\d{4,12}-\d{1,4}$|^GTM-[A-Z0-9]{4,12}$/D', $trimmed)) {
                throw new InvalidArgumentException('Ugyldig Google Analytics-ID (bruk f.eks. G-XXXXXXXXXX).');
            }
            return $trimmed;
        }
        if ($type === 'email') {
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $spec['max']) {
                throw new InvalidArgumentException("Ugyldig eller for lang verdi for {$field}.");
            }
            $trimmed = trim($value);
            if ($trimmed !== '' && !filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Ugyldig kontakt-e-post.');
            }
            return $trimmed;
        }
        // text / textarea
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $spec['max']) {
            throw new InvalidArgumentException("Ugyldig eller for lang verdi for {$field}.");
        }
        return $type === 'text' ? trim($value) : $value;
    }

    private static function validateExtraColumnValue(string $field, mixed $value, array $colMeta): mixed
    {
        $sqlType = $colMeta['type'];
        if ($value === null || $value === '') {
            if (preg_match('/\b(int|decimal|float|double|real|numeric)\b/', $sqlType)) {
                return $colMeta['nullable'] ? null : 0;
            }
            return '';
        }
        if (str_contains($sqlType, 'tinyint(1)') || str_contains($sqlType, 'bool')) {
            $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed === null) {
                throw new InvalidArgumentException("Ugyldig av/på-verdi for {$field}.");
            }
            return $parsed ? 1 : 0;
        }
        if (preg_match('/\b(decimal|float|double|real|numeric)\b/', $sqlType)) {
            if (is_bool($value) || !is_numeric($value)) {
                throw new InvalidArgumentException("Ugyldig tallverdi for {$field}.");
            }
            $num = (float)$value;
            if (!is_finite($num)) {
                throw new InvalidArgumentException("Ugyldig tallverdi for {$field}.");
            }
            return $num;
        }
        if (preg_match('/\bint\b/', $sqlType)) {
            if (is_bool($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
                throw new InvalidArgumentException("Ugyldig heltall for {$field}.");
            }
            return (int)$value;
        }
        if (!is_string($value) && !is_numeric($value)) {
            throw new InvalidArgumentException("Ugyldig tekstverdi for {$field}.");
        }
        $str = (string)$value;
        if (!mb_check_encoding($str, 'UTF-8') || mb_strlen($str, 'UTF-8') > 20000) {
            throw new InvalidArgumentException("Ugyldig eller for lang verdi for {$field}.");
        }
        return $str;
    }

    public function get(string $companyId): array
    {
        $company = $this->company($companyId);
        if (!$this->tableExists('tenant_website_general')) {
            throw new PortalWebsiteSchemaException('Tabellen tenant_website_general finnes ikke i den aktive databasen.');
        }

        $meta = $this->columnMetadata('tenant_website_general');
        $columns = array_keys($meta);
        $availableCurated = array_values(array_intersect(array_keys(self::CURATED_FIELDS), $columns));
        $missingCore = array_values(array_diff(self::CORE_HEADER_FIELDS, $columns));

        $extraColumnNames = array_values(array_filter(
            $columns,
            static fn(string $c): bool =>
                !in_array($c, self::PROTECTED_COLUMNS, true) &&
                !array_key_exists($c, self::CURATED_FIELDS) &&
                $c !== 'is_published' &&
                $c !== 'is_enabled'
        ));

        $selectCols = array_values(array_unique(array_merge(['company_id'], $availableCurated, $extraColumnNames)));
        $quoted = implode(', ', array_map(static fn(string $c): string => "`{$c}`", $selectCols));
        $stmt = $this->db->prepare("SELECT {$quoted} FROM tenant_website_general WHERE company_id = ? LIMIT 1");
        $stmt->execute([$companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $settings = [];
        foreach (self::CURATED_FIELDS as $field => $spec) {
            $present = array_key_exists($field, $meta);
            if (!$present && !in_array($field, self::CORE_HEADER_FIELDS, true)) {
                continue;
            }
            $raw = array_key_exists($field, $row) ? $row[$field] : null;
            if ($spec['type'] === 'alpha') {
                $settings[$field] = ($raw !== null && is_numeric($raw))
                    ? max(0.0, min(1.0, round((float)$raw, 2)))
                    : (float)$spec['default'];
            } elseif ($spec['type'] === 'choice') {
                $norm = is_string($raw) ? strtolower(trim(preg_replace('/\s+/', ' ', $raw))) : '';
                if (isset($spec['aliases'][$norm])) {
                    $norm = $spec['aliases'][$norm];
                }
                $settings[$field] = in_array($norm, $spec['choices'], true) ? $norm : $spec['default'];
            } elseif ($spec['type'] === 'bool') {
                $settings[$field] = $raw === null ? (int)$spec['default'] : ((int)$raw ? 1 : 0);
            } else {
                $settings[$field] = $raw === null ? (string)$spec['default'] : (string)$raw;
            }
        }

        $effective = self::effectiveAlphas(
            (string)$settings['navigation_style'],
            (float)$settings['header_bg_alpha'],
            (float)$settings['nav_bg_alpha']
        );
        $settings['effective_header_bg_alpha'] = $effective['effective_header_bg_alpha'];
        $settings['effective_nav_bg_alpha'] = $effective['effective_nav_bg_alpha'];

        $extraFields = [];
        foreach ($extraColumnNames as $colName) {
            $sqlType = $meta[$colName]['type'];
            $inputKind = 'text';
            if (str_contains($sqlType, 'tinyint(1)') || str_contains($sqlType, 'bool')) {
                $inputKind = 'bool';
            } elseif (preg_match('/\b(int|decimal|float|double|real|numeric)\b/', $sqlType)) {
                $inputKind = 'number';
            } elseif (str_contains($sqlType, 'text') || str_contains($sqlType, 'json')) {
                $inputKind = 'textarea';
            }
            $extraFields[] = [
                'name' => $colName,
                'kind' => $inputKind,
                'value' => array_key_exists($colName, $row) && $row[$colName] !== null ? (string)$row[$colName] : '',
            ];
        }

        $backdropUrl = trim((string)($settings['backdrop_image_url'] ?? ''));

        return [
            'settings' => $settings,
            'extra_fields' => $extraFields,
            'preview' => [
                'company_name' => (string)($company['name'] ?? ''),
                'site_title' => trim((string)($settings['site_title'] ?? '')) !== ''
                    ? (string)$settings['site_title']
                    : (string)($company['name'] ?? ''),
                'subdomain' => (string)($company['subdomain'] ?? ''),
                'logo_url' => trim((string)($settings['logo_url'] ?? '')) !== ''
                    ? (string)$settings['logo_url']
                    : (string)($company['logo_url'] ?? ''),
                'primary_color' => (string)($settings['primary_color'] ?? '#28635C'),
                'header_bg_color' => (string)($settings['header_bg_color'] ?? '#FFFFFF'),
                'header_text_color' => (string)($settings['header_text_color'] ?? '#111827'),
                'body_bg_color' => (string)($settings['body_bg_color'] ?? '#FFFFFF'),
                'backdrop_image_url' => $backdropUrl,
            ],
            'schema' => [
                'available_fields' => $availableCurated,
                'missing_fields' => $missingCore,
            ],
        ];
    }

    public function save(string $companyId, array $input, ?string $actorId = null): array
    {
        if (!$this->tableExists('tenant_website_general')) {
            throw new PortalWebsiteSchemaException('Tabellen tenant_website_general finnes ikke i den aktive databasen.');
        }

        $meta = $this->columnMetadata('tenant_website_general');
        $columns = array_keys($meta);

        $rawFields = is_array($input['settings'] ?? null) ? $input['settings'] : $input;
        $rawExtra = is_array($input['extra_fields'] ?? null) ? $input['extra_fields'] : [];

        $ignoreKeys = ['company_id', 'csrf_token', 'settings', 'extra_fields'];
        $updates = [];
        $missingRequested = [];

        foreach ($rawFields as $key => $value) {
            if (!is_string($key) || in_array($key, $ignoreKeys, true)) {
                continue;
            }
            if (in_array($key, self::PROTECTED_COLUMNS, true)) {
                throw new InvalidArgumentException("Feltet {$key} kan ikke endres fra Website-fanen.");
            }
            if (array_key_exists($key, self::CURATED_FIELDS)) {
                $validated = self::validateCuratedValue($key, $value, self::CURATED_FIELDS[$key]);
                if (!in_array($key, $columns, true)) {
                    $missingRequested[] = $key;
                    continue;
                }
                $updates[$key] = $validated;
            } elseif (in_array($key, $columns, true)) {
                $updates[$key] = self::validateExtraColumnValue($key, $value, $meta[$key]);
            } else {
                throw new InvalidArgumentException("Ukjent website-felt: {$key}.");
            }
        }

        foreach ($rawExtra as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            if (in_array($key, self::PROTECTED_COLUMNS, true)) {
                throw new InvalidArgumentException("Feltet {$key} kan ikke endres fra Website-fanen.");
            }
            if (!in_array($key, $columns, true)) {
                $missingRequested[] = $key;
                continue;
            }
            $updates[$key] = self::validateExtraColumnValue($key, $value, $meta[$key]);
        }

        if ($missingRequested !== []) {
            throw new PortalWebsiteSchemaException(
                'Databasen mangler følgende kolonner i tenant_website_general: ' . implode(', ', array_unique($missingRequested)) . '.'
            );
        }

        if ($updates === []) {
            throw new InvalidArgumentException('Ingen gyldige website-felter ble sendt inn.');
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
                if ($actorId !== null && in_array('created_by', $columns, true) && $this->creatorColumnAllowsSaasAdmin()) {
                    $insert['created_by'] = $actorId;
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

    private function creatorColumnAllowsSaasAdmin(): bool
    {
        if ($this->isSqlite()) {
            return true;
        }
        $stmt = $this->db->query(
            "SELECT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tenant_website_general'
               AND COLUMN_NAME = 'created_by' AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1"
        );
        $target = $stmt ? $stmt->fetchColumn() : false;
        return $target === false || $target === 'saas_admins';
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
