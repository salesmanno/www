<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/TenantPasswordChanger.php';

function passwordChangeExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "SKIP: PDO SQLite is unavailable.\n");
    exit(0);
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE tenant_admins (id TEXT PRIMARY KEY, company_id TEXT, password_hash TEXT, is_active INTEGER)');
$db->exec('CREATE TABLE tenant_admin_sessions (tenant_admin_id TEXT, session_id TEXT, is_active INTEGER, logout_at TEXT)');
$oldHash = password_hash('current-password-123', PASSWORD_DEFAULT);
$insert = $db->prepare('INSERT INTO tenant_admins VALUES (?, ?, ?, ?)');
$insert->execute(['admin-a', 'company-a', $oldHash, 1]);
$insert->execute(['admin-b', 'company-b', $oldHash, 1]);
$sessions = $db->prepare('INSERT INTO tenant_admin_sessions VALUES (?, ?, ?, NULL)');
$sessions->execute(['admin-a', 'current-session', 1]);
$sessions->execute(['admin-a', 'other-session', 1]);
$sessions->execute(['admin-b', 'other-company-session', 1]);

$changer = new TenantPasswordChanger();
$changer->change($db, 'admin-a', 'company-a', 'current-password-123', 'brand-new-password-456', 'current-session');

$newHash = $db->query("SELECT password_hash FROM tenant_admins WHERE id='admin-a'")->fetchColumn();
passwordChangeExpect(password_verify('brand-new-password-456', $newHash), 'New password was not saved.');
passwordChangeExpect(!password_verify('current-password-123', $newHash), 'Old password still works.');
passwordChangeExpect((int)$db->query("SELECT is_active FROM tenant_admin_sessions WHERE session_id='current-session'")->fetchColumn() === 1, 'Current session was revoked.');
passwordChangeExpect((int)$db->query("SELECT is_active FROM tenant_admin_sessions WHERE session_id='other-session'")->fetchColumn() === 0, 'Other account sessions were not revoked.');
passwordChangeExpect((int)$db->query("SELECT is_active FROM tenant_admin_sessions WHERE session_id='other-company-session'")->fetchColumn() === 1, 'Another account session was modified.');

$expectFailure = static function (callable $call, string $expectedMessage): void {
    try {
        $call();
    } catch (Throwable $error) {
        passwordChangeExpect($error->getMessage() === $expectedMessage, 'Unexpected failure: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected failure was not raised: ' . $expectedMessage);
};
$expectFailure(
    fn() => $changer->change($db, 'admin-a', 'company-a', 'wrong-password', 'another-new-password-789', 'current-session'),
    'Nåværende passord er feil.'
);
$expectFailure(
    fn() => $changer->change($db, 'admin-a', 'company-a', 'brand-new-password-456', 'short', 'current-session'),
    'Det nye passordet må være minst 12 tegn og maksimalt 72 byte.'
);
$expectFailure(
    fn() => $changer->change($db, 'admin-a', 'company-b', 'brand-new-password-456', 'another-new-password-789', 'current-session'),
    'Nåværende passord er feil.'
);

echo "PASS: self-service password change, old-password check, password rules, tenant isolation and other-session revocation.\n";
