<?php
declare(strict_types=1);

/**
 * Manages and enforces IP, CIDR, and Trusted Device whitelisting for the SaaS Admin Portal login.
 * Lockout-safe by design: disabled by default, requires current IP or device to be allowed before enabling,
 * and prevents removing the last entry matching the current admin session while enabled.
 */
final class PortalLoginWhitelistService
{
    public const DEVICE_COOKIE_NAME = 'saas_trusted_device';
    public const DEVICE_COOKIE_TTL = 31536000; // 365 days

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function isSqlite(): bool
    {
        return strtolower((string)$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    }

    public function ensureTables(): void
    {
        if ($this->isSqlite()) {
            $this->db->exec("CREATE TABLE IF NOT EXISTS saas_login_whitelist_settings (
                id INTEGER PRIMARY KEY,
                enabled INTEGER NOT NULL DEFAULT 0,
                updated_at TEXT NOT NULL,
                updated_by TEXT NULL
            )");
            $this->db->exec("CREATE TABLE IF NOT EXISTS saas_login_whitelist_entries (
                id TEXT PRIMARY KEY,
                entry_type TEXT NOT NULL,
                value TEXT NOT NULL,
                label TEXT NOT NULL DEFAULT '',
                user_agent_hint TEXT NOT NULL DEFAULT '',
                is_active INTEGER NOT NULL DEFAULT 1,
                last_used_at TEXT NULL,
                created_by TEXT NULL,
                created_at TEXT NOT NULL,
                UNIQUE(entry_type, value)
            )");
            return;
        }

        $this->db->exec("CREATE TABLE IF NOT EXISTS saas_login_whitelist_settings (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            enabled TINYINT(1) NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            updated_by VARCHAR(64) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->exec("CREATE TABLE IF NOT EXISTS saas_login_whitelist_entries (
            id VARCHAR(36) NOT NULL PRIMARY KEY,
            entry_type VARCHAR(16) NOT NULL,
            value VARCHAR(191) NOT NULL,
            label VARCHAR(120) NOT NULL DEFAULT '',
            user_agent_hint VARCHAR(191) NOT NULL DEFAULT '',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            last_used_at DATETIME NULL,
            created_by VARCHAR(64) NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_saas_whitelist_type_val (entry_type, value),
            KEY idx_saas_whitelist_active (is_active, entry_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function tablesExist(): bool
    {
        if ($this->isSqlite()) {
            $stmt = $this->db->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('saas_login_whitelist_settings', 'saas_login_whitelist_entries')");
            return (int)$stmt->fetchColumn() === 2;
        }
        $stmt = $this->db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('saas_login_whitelist_settings', 'saas_login_whitelist_entries')");
        return (int)$stmt->fetchColumn() === 2;
    }

    public static function clientIp(): string
    {
        $raw = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($raw === '') {
            return '';
        }
        $packed = @inet_pton($raw);
        if ($packed === false) {
            return '';
        }
        $normalized = @inet_ntop($packed);
        return is_string($normalized) ? $normalized : '';
    }

    public static function currentDeviceToken(): string
    {
        $raw = $_COOKIE[self::DEVICE_COOKIE_NAME] ?? '';
        if (!is_string($raw) || !preg_match('/^[0-9a-f]{64}$/iD', $raw)) {
            return '';
        }
        return strtolower($raw);
    }

    public static function userAgentHint(): string
    {
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua === '') {
            return 'Ukjent enhet';
        }
        $os = 'Ukjent OS';
        if (stripos($ua, 'iPhone') !== false) $os = 'iPhone';
        elseif (stripos($ua, 'iPad') !== false) $os = 'iPad';
        elseif (stripos($ua, 'Android') !== false) $os = 'Android';
        elseif (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) $os = 'macOS';
        elseif (stripos($ua, 'Windows') !== false) $os = 'Windows';
        elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';

        $browser = 'Nettleser';
        if (stripos($ua, 'Edg/') !== false) $browser = 'Edge';
        elseif (stripos($ua, 'Chrome/') !== false && stripos($ua, 'Chromium') === false) $browser = 'Chrome';
        elseif (stripos($ua, 'Firefox/') !== false) $browser = 'Firefox';
        elseif (stripos($ua, 'Safari/') !== false) $browser = 'Safari';

        return "{$os} · {$browser}";
    }

    /** @return array{entry_type:string, value:string} */
    public static function parseIpOrCidr(string $input): array
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Oppgi en gyldig IP-adresse eller CIDR-blokk.');
        }

        if (str_contains($trimmed, '/')) {
            $parts = explode('/', $trimmed, 2);
            $ipPart = trim($parts[0]);
            $prefixPart = trim($parts[1]);
            $packed = @inet_pton($ipPart);
            if ($packed === false || !preg_match('/^\d{1,3}$/D', $prefixPart)) {
                throw new InvalidArgumentException('Ugyldig CIDR-format. Eksempel: 84.215.12.0/24 eller 2001:db8::/48.');
            }
            $maxBits = strlen($packed) * 8;
            $prefix = (int)$prefixPart;
            if ($prefix < 0 || $prefix > $maxBits) {
                throw new InvalidArgumentException("CIDR-prefiks må være mellom 0 og {$maxBits}.");
            }
            $masked = self::applyMask($packed, $prefix);
            $network = @inet_ntop($masked);
            if (!is_string($network)) {
                throw new InvalidArgumentException('Kunne ikke normalisere CIDR-adressen.');
            }
            return ['entry_type' => 'cidr', 'value' => "{$network}/{$prefix}"];
        }

        $packed = @inet_pton($trimmed);
        if ($packed === false) {
            throw new InvalidArgumentException('Ugyldig IP-adresse. Bruk IPv4 (f.eks. 84.215.12.34) eller IPv6.');
        }
        $normalized = @inet_ntop($packed);
        if (!is_string($normalized)) {
            throw new InvalidArgumentException('Kunne ikke normalisere IP-adressen.');
        }
        return ['entry_type' => 'ip', 'value' => $normalized];
    }

    private static function applyMask(string $packedIp, int $prefixBits): string
    {
        $len = strlen($packedIp);
        $fullBytes = intdiv($prefixBits, 8);
        $remBits = $prefixBits % 8;
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            if ($i < $fullBytes) {
                $out .= $packedIp[$i];
            } elseif ($i === $fullBytes && $remBits > 0) {
                $mask = (0xFF << (8 - $remBits)) & 0xFF;
                $out .= chr(ord($packedIp[$i]) & $mask);
            } else {
                $out .= "\0";
            }
        }
        return $out;
    }

    public static function ipMatchesCidr(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) {
            return false;
        }
        [$network, $prefixStr] = explode('/', $cidr, 2);
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($network);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            return false;
        }
        $prefix = (int)$prefixStr;
        $maxBits = strlen($ipBin) * 8;
        if ($prefix < 0 || $prefix > $maxBits) {
            return false;
        }
        return self::applyMask($ipBin, $prefix) === self::applyMask($netBin, $prefix);
    }

    public function isEnabled(): bool
    {
        if (!$this->tablesExist()) {
            return false;
        }
        $stmt = $this->db->query('SELECT enabled FROM saas_login_whitelist_settings WHERE id = 1 LIMIT 1');
        $val = $stmt ? $stmt->fetchColumn() : false;
        return (int)$val === 1;
    }

    /**
     * Checks whether the given IP or device token matches at least one active entry (ignoring $excludeEntryId if given).
     * @return array{matched:bool, matched_entry_id:?string, matched_by:?string}
     */
    public function matchRequest(string $ip, string $deviceToken, ?string $excludeEntryId = null): array
    {
        if (!$this->tablesExist()) {
            return ['matched' => false, 'matched_entry_id' => null, 'matched_by' => null];
        }

        $rows = $this->db->query(
            'SELECT id, entry_type, value FROM saas_login_whitelist_entries WHERE is_active = 1'
        )->fetchAll(PDO::FETCH_ASSOC);

        $tokenHash = $deviceToken !== '' ? hash('sha256', $deviceToken) : '';

        foreach ($rows as $row) {
            $id = (string)$row['id'];
            if ($excludeEntryId !== null && $id === $excludeEntryId) {
                continue;
            }
            $type = (string)$row['entry_type'];
            $val = (string)$row['value'];

            if ($type === 'ip' && $ip !== '' && $ip === $val) {
                return ['matched' => true, 'matched_entry_id' => $id, 'matched_by' => 'ip'];
            }
            if ($type === 'cidr' && $ip !== '' && self::ipMatchesCidr($ip, $val)) {
                return ['matched' => true, 'matched_entry_id' => $id, 'matched_by' => 'cidr'];
            }
            if ($type === 'device' && $tokenHash !== '' && hash_equals($val, $tokenHash)) {
                return ['matched' => true, 'matched_entry_id' => $id, 'matched_by' => 'device'];
            }
        }

        return ['matched' => false, 'matched_entry_id' => null, 'matched_by' => null];
    }

    /**
     * Evaluates login access for a request and updates last_used_at on matched entry.
     * @return array{allowed:bool, enabled:bool, matched_by:?string}
     */
    public function evaluateLoginAccess(string $ip, string $deviceToken): array
    {
        if (!$this->isEnabled()) {
            return ['allowed' => true, 'enabled' => false, 'matched_by' => null];
        }
        $match = $this->matchRequest($ip, $deviceToken);
        if ($match['matched'] && $match['matched_entry_id'] !== null) {
            try {
                $stmt = $this->db->prepare('UPDATE saas_login_whitelist_entries SET last_used_at = ? WHERE id = ?');
                $stmt->execute([gmdate('Y-m-d H:i:s'), $match['matched_entry_id']]);
            } catch (Throwable $e) {
                // Non-fatal: never block a valid login if timestamp update fails.
            }
            return ['allowed' => true, 'enabled' => true, 'matched_by' => $match['matched_by']];
        }
        return ['allowed' => false, 'enabled' => true, 'matched_by' => null];
    }

    /**
     * Convenience gate called at the top of login.php and auth/authenticate.php.
     * Returns cleanly if allowed; sends HTTP 403 and exits if blocked.
     */
    public static function enforceOrDeny(): void
    {
        try {
            require_once __DIR__ . '/../../config/database.php';
            $db = getDBConnection();
            if (!$db instanceof PDO) {
                return;
            }
            $service = new self($db);
            $ip = self::clientIp();
            $token = self::currentDeviceToken();
            $result = $service->evaluateLoginAccess($ip, $token);
            if ($result['allowed']) {
                return;
            }
            http_response_code(403);
            header('X-Robots-Tag: noindex, nofollow, nosnippet');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Content-Type: text/html; charset=utf-8');
            $safeIp = htmlspecialchars($ip !== '' ? $ip : 'ukjent', ENT_QUOTES, 'UTF-8');
            echo '<!DOCTYPE html><html lang="no"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<meta name="robots" content="noindex,nofollow,nosnippet"><title>Tilgang begrenset</title>'
                . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;padding:20px;color:#1f2937}'
                . '.card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:32px;max-width:440px;width:100%;box-shadow:0 10px 30px rgba(0,0,0,.08)}'
                . 'h1{margin:0 0 10px;font-size:20px;color:#991b1b}p{margin:0 0 12px;font-size:14px;line-height:1.5;color:#4b5563}'
                . 'code{background:#f3f4f6;padding:2px 6px;border-radius:5px;font-size:13px;color:#111827}</style></head>'
                . '<body><div class="card"><h1>Tilgang begrenset</h1>'
                . '<p>Innlogging til SaaS Admin-portalen er begrenset til godkjente IP-adresser, nettverksområder og klarerte enheter.</p>'
                . '<p>Din registrerte IP-adresse: <code>' . $safeIp . '</code></p></div></body></html>';
            exit;
        } catch (Throwable $e) {
            // If DB is temporarily down, let login.php display its normal DB error instead of a misleading 403.
            return;
        }
    }

    public function getState(string $currentIp, string $currentDeviceToken): array
    {
        $this->ensureTables();
        $enabled = $this->isEnabled();
        $match = $this->matchRequest($currentIp, $currentDeviceToken);
        $deviceHash = $currentDeviceToken !== '' ? hash('sha256', $currentDeviceToken) : '';

        $rows = $this->db->query(
            'SELECT id, entry_type, value, label, user_agent_hint, is_active, last_used_at, created_at
             FROM saas_login_whitelist_entries
             ORDER BY is_active DESC, created_at DESC'
        )->fetchAll(PDO::FETCH_ASSOC);

        $entries = [];
        $currentDeviceTrusted = false;
        $currentIpAllowed = false;

        foreach ($rows as $row) {
            $type = (string)$row['entry_type'];
            $val = (string)$row['value'];
            $active = (int)$row['is_active'] === 1;
            $isCurrentDevice = $type === 'device' && $deviceHash !== '' && hash_equals($val, $deviceHash);
            $matchesCurrentIp = ($type === 'ip' && $currentIp !== '' && $currentIp === $val)
                || ($type === 'cidr' && $currentIp !== '' && self::ipMatchesCidr($currentIp, $val));

            if ($active && $isCurrentDevice) {
                $currentDeviceTrusted = true;
            }
            if ($active && $matchesCurrentIp) {
                $currentIpAllowed = true;
            }

            $entries[] = [
                'id' => (string)$row['id'],
                'entry_type' => $type,
                'display_value' => $type === 'device'
                    ? ((string)$row['user_agent_hint'] !== '' ? (string)$row['user_agent_hint'] : 'Klarert enhet') . ' (' . substr($val, 0, 8) . '…)'
                    : $val,
                'label' => (string)$row['label'],
                'is_active' => $active,
                'is_current_device' => $isCurrentDevice,
                'matches_current_ip' => $matchesCurrentIp,
                'last_used_at' => $row['last_used_at'],
                'created_at' => (string)$row['created_at'],
            ];
        }

        return [
            'enabled' => $enabled,
            'current_ip' => $currentIp,
            'current_ip_allowed' => $currentIpAllowed,
            'current_device_trusted' => $currentDeviceTrusted,
            'current_session_allowed' => $match['matched'],
            'entries' => $entries,
        ];
    }

    public function setEnabled(bool $enabled, string $currentIp, string $currentDeviceToken, ?string $actorId = null): array
    {
        $this->ensureTables();
        if ($enabled) {
            $match = $this->matchRequest($currentIp, $currentDeviceToken);
            if (!$match['matched']) {
                throw new InvalidArgumentException(
                    'Legg til din nåværende IP-adresse eller klarer denne enheten før du aktiverer whitelisting, ellers låser du deg selv ute.'
                );
            }
        }
        $now = gmdate('Y-m-d H:i:s');
        $exists = $this->db->query('SELECT id FROM saas_login_whitelist_settings WHERE id = 1 LIMIT 1')->fetchColumn();
        if ($exists) {
            $stmt = $this->db->prepare('UPDATE saas_login_whitelist_settings SET enabled = ?, updated_at = ?, updated_by = ? WHERE id = 1');
            $stmt->execute([$enabled ? 1 : 0, $now, $actorId]);
        } else {
            $stmt = $this->db->prepare('INSERT INTO saas_login_whitelist_settings (id, enabled, updated_at, updated_by) VALUES (1, ?, ?, ?)');
            $stmt->execute([$enabled ? 1 : 0, $now, $actorId]);
        }
        return $this->getState($currentIp, $currentDeviceToken);
    }

    public function addIpOrCidr(string $rawValue, string $label, string $currentIp, string $currentDeviceToken, ?string $actorId = null): array
    {
        $this->ensureTables();
        $parsed = self::parseIpOrCidr($rawValue);
        $cleanLabel = trim(mb_substr($label, 0, 120, 'UTF-8'));

        $stmt = $this->db->prepare('SELECT id FROM saas_login_whitelist_entries WHERE entry_type = ? AND value = ? LIMIT 1');
        $stmt->execute([$parsed['entry_type'], $parsed['value']]);
        if ($stmt->fetchColumn()) {
            throw new InvalidArgumentException('Denne IP-adressen eller CIDR-blokken finnes allerede i listen.');
        }

        $insert = $this->db->prepare(
            'INSERT INTO saas_login_whitelist_entries (id, entry_type, value, label, user_agent_hint, is_active, created_by, created_at)
             VALUES (?, ?, ?, ?, "", 1, ?, ?)'
        );
        $insert->execute([
            self::uuidV4(),
            $parsed['entry_type'],
            $parsed['value'],
            $cleanLabel,
            $actorId,
            gmdate('Y-m-d H:i:s'),
        ]);

        return $this->getState($currentIp, $currentDeviceToken);
    }

    /**
     * Generates a fresh 256-bit device token, stores only its SHA-256 hash in the DB, and returns [state, rawToken].
     * @return array{state:array, token:string}
     */
    public function trustDevice(string $label, string $userAgentHint, string $currentIp, ?string $actorId = null): array
    {
        $this->ensureTables();
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $cleanLabel = trim(mb_substr($label, 0, 120, 'UTF-8'));
        if ($cleanLabel === '') {
            $cleanLabel = $userAgentHint !== '' ? $userAgentHint : 'Klarert enhet';
        }
        $cleanHint = trim(mb_substr($userAgentHint, 0, 191, 'UTF-8'));

        $insert = $this->db->prepare(
            'INSERT INTO saas_login_whitelist_entries (id, entry_type, value, label, user_agent_hint, is_active, last_used_at, created_by, created_at)
             VALUES (?, "device", ?, ?, ?, 1, ?, ?, ?)'
        );
        $now = gmdate('Y-m-d H:i:s');
        $insert->execute([
            self::uuidV4(),
            $hash,
            $cleanLabel,
            $cleanHint,
            $now,
            $actorId,
            $now,
        ]);

        return [
            'state' => $this->getState($currentIp, $token),
            'token' => $token,
        ];
    }

    public function setEntryActive(string $entryId, bool $active, string $currentIp, string $currentDeviceToken): array
    {
        $this->ensureTables();
        if (!$active && $this->isEnabled()) {
            $remaining = $this->matchRequest($currentIp, $currentDeviceToken, $entryId);
            if (!$remaining['matched']) {
                throw new InvalidArgumentException(
                    'Du kan ikke deaktivere den eneste regelen som gir din nåværende økt tilgang mens whitelisting er aktiv.'
                );
            }
        }
        $stmt = $this->db->prepare('UPDATE saas_login_whitelist_entries SET is_active = ? WHERE id = ?');
        $stmt->execute([$active ? 1 : 0, $entryId]);
        if ($stmt->rowCount() === 0) {
            throw new InvalidArgumentException('Regelen ble ikke funnet.');
        }
        return $this->getState($currentIp, $currentDeviceToken);
    }

    public function deleteEntry(string $entryId, string $currentIp, string $currentDeviceToken): array
    {
        $this->ensureTables();
        if ($this->isEnabled()) {
            $remaining = $this->matchRequest($currentIp, $currentDeviceToken, $entryId);
            if (!$remaining['matched']) {
                throw new InvalidArgumentException(
                    'Du kan ikke slette den eneste regelen som gir din nåværende økt tilgang mens whitelisting er aktiv.'
                );
            }
        }
        $stmt = $this->db->prepare('DELETE FROM saas_login_whitelist_entries WHERE id = ?');
        $stmt->execute([$entryId]);
        if ($stmt->rowCount() === 0) {
            throw new InvalidArgumentException('Regelen ble ikke funnet.');
        }
        return $this->getState($currentIp, $currentDeviceToken);
    }

    public static function setDeviceCookie(string $token): void
    {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

        setcookie(self::DEVICE_COOKIE_NAME, $token, [
            'expires' => time() + self::DEVICE_COOKIE_TTL,
            'path' => '/saas_portal/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
