<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/PortalLoginWhitelistService.php';

function assertSame(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL [{$label}]: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n");
        exit(1);
    }
}

function assertThrows(callable $fn, string $expectedClass, string $label): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $expectedClass) {
            return;
        }
        fwrite(STDERR, "FAIL [{$label}]: expected {$expectedClass}, got " . get_class($e) . " ({$e->getMessage()})\n");
        exit(1);
    }
    fwrite(STDERR, "FAIL [{$label}]: expected {$expectedClass}, but no exception was thrown\n");
    exit(1);
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$service = new PortalLoginWhitelistService($db);

// 1. Fresh DB: disabled by default, allows login
$fresh = $service->evaluateLoginAccess('203.0.113.10', '');
assertSame(true, $fresh['allowed'], 'disabled allows access');
assertSame(false, $fresh['enabled'], 'disabled by default');

// 2. Lockout guard: cannot enable without matching current IP or device
assertThrows(
    fn() => $service->setEnabled(true, '203.0.113.10', '', 'admin-1'),
    InvalidArgumentException::class,
    'refuse enable without current IP or device'
);

// 3. Parse IPv4, IPv4 CIDR, IPv6, IPv6 CIDR
assertSame(['entry_type' => 'ip', 'value' => '84.215.12.34'], PortalLoginWhitelistService::parseIpOrCidr(' 84.215.12.34 '), 'parse IPv4');
assertSame(['entry_type' => 'cidr', 'value' => '84.215.12.0/24'], PortalLoginWhitelistService::parseIpOrCidr('84.215.12.99/24'), 'normalize IPv4 CIDR');
assertSame(['entry_type' => 'ip', 'value' => '2001:db8::1'], PortalLoginWhitelistService::parseIpOrCidr('2001:0db8:0000:0000:0000:0000:0000:0001'), 'normalize IPv6');
assertSame(['entry_type' => 'cidr', 'value' => '2001:db8::/48'], PortalLoginWhitelistService::parseIpOrCidr('2001:db8:0:abcd::5/48'), 'normalize IPv6 CIDR');

assertThrows(fn() => PortalLoginWhitelistService::parseIpOrCidr('999.1.1.1'), InvalidArgumentException::class, 'reject bad IPv4');
assertThrows(fn() => PortalLoginWhitelistService::parseIpOrCidr('84.215.12.0/33'), InvalidArgumentException::class, 'reject IPv4 prefix > 32');
assertThrows(fn() => PortalLoginWhitelistService::parseIpOrCidr('2001:db8::/129'), InvalidArgumentException::class, 'reject IPv6 prefix > 128');

// 4. Add IPv4 CIDR + IPv6 CIDR and enable
$state = $service->addIpOrCidr('84.215.12.0/24', 'Kontor', '84.215.12.55', '', 'admin-1');
assertSame(true, $state['current_ip_allowed'], 'current IP matched by CIDR');
$service->addIpOrCidr('2001:db8::/48', 'IPv6 nett', '84.215.12.55', '', 'admin-1');

$enabled = $service->setEnabled(true, '84.215.12.55', '', 'admin-1');
assertSame(true, $enabled['enabled'], 'enabled after current IP added');

// 5. Evaluate access for allowed & blocked IPs
assertSame(true, $service->evaluateLoginAccess('84.215.12.200', '')['allowed'], 'IP inside IPv4 CIDR allowed');
assertSame(true, $service->evaluateLoginAccess('2001:db8::dead:beef', '')['allowed'], 'IP inside IPv6 CIDR allowed');
assertSame(false, $service->evaluateLoginAccess('198.51.100.7', '')['allowed'], 'unknown IP blocked');

// 6. Lockout guard: cannot delete or disable the only rule covering current session
$officeId = $enabled['entries'][1]['id'];
foreach ($enabled['entries'] as $e) {
    if ($e['display_value'] === '84.215.12.0/24') {
        $officeId = $e['id'];
    }
}
assertThrows(
    fn() => $service->deleteEntry($officeId, '84.215.12.55', ''),
    InvalidArgumentException::class,
    'cannot delete only rule matching current IP'
);
assertThrows(
    fn() => $service->setEntryActive($officeId, false, '84.215.12.55', ''),
    InvalidArgumentException::class,
    'cannot disable only rule matching current IP'
);

// 7. Trust current device -> allows access even from a completely different IP (e.g. mobile 5G)
$trusted = $service->trustDevice('Magnes iPhone', 'iPhone · Safari', '84.215.12.55', 'admin-1');
$rawToken = $trusted['token'];
assertSame(64, strlen($rawToken), '256-bit hex device token');
$storedVal = $db->query("SELECT value FROM saas_login_whitelist_entries WHERE entry_type = 'device' LIMIT 1")->fetchColumn();
assertSame(hash('sha256', $rawToken), $storedVal, 'only SHA-256 hash stored in DB');
assertSame(true, $service->evaluateLoginAccess('198.51.100.7', $rawToken)['allowed'], 'trusted device allowed from any IP');
assertSame('device', $service->evaluateLoginAccess('198.51.100.7', $rawToken)['matched_by'], 'matched by device');
assertSame(false, $service->evaluateLoginAccess('198.51.100.7', str_repeat('a', 64))['allowed'], 'forged device token rejected');

// 8. Now that current device is trusted, deleting the office CIDR succeeds cleanly
$afterDel = $service->deleteEntry($officeId, '84.215.12.55', $rawToken);
assertSame(true, $afterDel['current_device_trusted'], 'device still trusted after CIDR deleted');

// 9. Turn off whitelisting -> unknown IP allowed again
$service->setEnabled(false, '84.215.12.55', $rawToken, 'admin-1');
assertSame(true, $service->evaluateLoginAccess('198.51.100.7', '')['allowed'], 'disabled allows all again');

echo "PASS: all PortalLoginWhitelistService checks passed.\n";
