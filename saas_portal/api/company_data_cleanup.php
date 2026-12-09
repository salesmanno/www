<?php
declare(strict_types=1);

require_once __DIR__ . '/portal_request.php';
require_once __DIR__ . '/../services/PortalDatabase.php';
require_once __DIR__ . '/../services/PortalSaasIdentity.php';
require_once __DIR__ . '/../services/PortalCompanyDataCleanup.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    portalReply(405, ['success' => false, 'message' => 'Handlingen krever GET eller POST.']);
}

$data = $method === 'GET' ? $_GET : portalPostData();

try {
    $companyId = $data['company_id'] ?? '';
    if (!is_string($companyId) || trim($companyId) === '' || strlen($companyId) > 64) {
        throw new InvalidArgumentException('Gyldig bedrifts-ID mangler.');
    }

    $db = PortalDatabase::connect();
    $actor = (string)$_SESSION['saas_admin_id'];
    $identity = PortalSaasIdentity::active($db, $actor);
    if (!empty($identity['view_only'])) {
        throw new PortalSaasAuthorizationException('Denne kontoen har bare tilgang til interessenter, notater og interesse.');
    }

    $service = new PortalCompanyDataCleanup($db);

    if ($method === 'GET') {
        portalReply(200, ['success' => true] + $service->overview($companyId));
    }

    if (($data['confirmed'] ?? false) !== true) {
        throw new InvalidArgumentException('Sletting må bekreftes uttrykkelig før data fjernes.');
    }

    $category = is_string($data['category'] ?? null) ? $data['category'] : '';
    $mode = is_string($data['mode'] ?? null) ? $data['mode'] : '';
    $ids = is_array($data['ids'] ?? null) ? $data['ids'] : [];

    $result = $service->delete($companyId, $category, $mode, $ids);

    // Log deletion in existing audit log if available; never fail a committed deletion.
    try {
        if ($db->query("SHOW TABLES LIKE 'audit_logs'")->fetchColumn()) {
            require_once __DIR__ . '/../services/ActivityLogger.php';
            $labels = [
                'services' => 'tjenester',
                'products' => 'produkter',
                'memberships' => 'medlemskap',
                'rentals' => 'utleieobjekter',
                'orders' => 'ordrer',
                'ledger_cash' => 'kontanttransaksjoner i unified_ledger',
                'all_catalog' => 'alle tjenester, produkter, medlemskap og utleie',
            ];
            $label = $labels[$category] ?? $category;
            $desc = $mode === 'all'
                ? "slettet {$result['deleted']} {$label}"
                : "slettet {$result['deleted']} valgte {$label}";
            (new ActivityLogger($db))->log(
                $companyId,
                $actor,
                'SaaS-administrator',
                'company_data_cleanup',
                $desc,
                null,
                [
                    'category' => $category,
                    'mode' => $mode,
                    'deleted' => $result['deleted'],
                    'related_deleted' => $result['related_deleted'],
                ],
                30
            );
        }
    } catch (Throwable $logError) {
        error_log('Company data cleanup committed; audit logging failed: ' . $logError->getMessage());
    }

    $overview = $service->overview($companyId);
    $message = $result['deleted'] === 0
        ? 'Ingen oppføringer å slette.'
        : ($result['related_deleted'] > 0
            ? "Slettet {$result['deleted']} oppføring(er) og {$result['related_deleted']} tilknyttede rader."
            : "Slettet {$result['deleted']} oppføring(er).");

    portalReply(200, [
        'success' => true,
        'message' => $message,
        'result' => $result,
        'categories' => $overview['categories'],
    ]);
} catch (PortalSaasAuthorizationException $e) {
    portalReply(403, ['success' => false, 'message' => $e->getMessage()]);
} catch (InvalidArgumentException $e) {
    portalReply(400, ['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    [$status, $body] = PortalDatabase::failure(
        $e,
        'company_data_cleanup',
        'Kunne ikke hente eller slette bedriftsdata. Ingen endringer ble lagret.',
        'cleanup_unavailable'
    );
    portalReply($status, $body);
}
