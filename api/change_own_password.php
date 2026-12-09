<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function passwordChangeReply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    passwordChangeReply(405, ['success' => false, 'message' => 'Bruk POST for å endre passord.']);
}

if (empty($_SESSION['tenant_admin_id']) || empty($_SESSION['company_id'])) {
    passwordChangeReply(401, ['success' => false, 'message' => 'Logg inn på nytt før du endrer passord.']);
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || strlen($rawBody) > 8192) {
    passwordChangeReply(413, ['success' => false, 'message' => 'Forespørselen er for stor.']);
}
$data = json_decode($rawBody, true);
if (!is_array($data)) {
    passwordChangeReply(400, ['success' => false, 'message' => 'Forespørselen kunne ikke leses.']);
}

$csrf = $data['csrf_token'] ?? null;
if (!is_string($csrf) || empty($_SESSION['account_password_csrf']) ||
    !hash_equals($_SESSION['account_password_csrf'], $csrf)) {
    passwordChangeReply(403, ['success' => false, 'message' => 'Økten er utløpt. Last siden på nytt og prøv igjen.']);
}

$currentPassword = $data['current_password'] ?? null;
$newPassword = $data['new_password'] ?? null;
if (!is_string($currentPassword) || !is_string($newPassword)) {
    passwordChangeReply(400, ['success' => false, 'message' => 'Fyll ut passordfeltene.']);
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/TenantSessionGuard.php';
require_once __DIR__ . '/../saas_portal/services/TenantPasswordChanger.php';

try {
    $db = getDBConnection();
    if (!$db) {
        throw new RuntimeException('Databasen er ikke tilgjengelig.');
    }
    if (!tenantSessionIsActive(
        $db,
        (string)($_SESSION['session_id'] ?? session_id()),
        (string)$_SESSION['tenant_admin_id']
    )) {
        passwordChangeReply(401, ['success' => false, 'message' => 'Økten er utløpt. Logg inn på nytt.']);
    }

    $changer = new TenantPasswordChanger();
    $changer->change(
        $db,
        (string)$_SESSION['tenant_admin_id'],
        (string)$_SESSION['company_id'],
        $currentPassword,
        $newPassword,
        (string)($_SESSION['session_id'] ?? session_id())
    );

    passwordChangeReply(200, ['success' => true, 'message' => 'Passordet er endret. Andre aktive innlogginger er logget ut.']);
} catch (InvalidArgumentException $error) {
    passwordChangeReply(400, ['success' => false, 'message' => $error->getMessage()]);
} catch (DomainException $error) {
    passwordChangeReply(400, ['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Own password change failed: ' . $error->getMessage());
    passwordChangeReply(500, ['success' => false, 'message' => 'Passordet kunne ikke endres nå. Prøv igjen senere.']);
}
