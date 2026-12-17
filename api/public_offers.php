<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=120');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'message' => 'Kun GET støttes.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    require_once __DIR__ . '/../config/database.php';
    require_once __DIR__ . '/../includes/PublicSubdomainOffers.php';

    $service = new PublicSubdomainOffers(getDBConnection());
    $payload = $service->listPublicOffers();

    echo json_encode([
        'success' => true,
        'offers' => $payload['offers'],
        'companies' => $payload['companies'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('Public offers endpoint unavailable: ' . get_class($e));
    http_response_code(503);
    header('Cache-Control: no-store');
    echo json_encode([
        'success' => false,
        'offers' => [],
        'companies' => [],
    ], JSON_UNESCAPED_UNICODE);
}
