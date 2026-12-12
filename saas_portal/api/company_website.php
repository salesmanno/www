<?php
declare(strict_types=1);

require_once __DIR__ . '/portal_request.php';
require_once __DIR__ . '/../services/PortalDatabase.php';
require_once __DIR__ . '/../services/PortalSaasIdentity.php';
require_once __DIR__ . '/../services/PortalCompanyWebsiteService.php';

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

    $service = new PortalCompanyWebsiteService($db);

    if ($method === 'GET') {
        portalReply(200, ['success' => true] + $service->get($companyId));
    }

    $saved = $service->save($companyId, $data);

    try {
        require_once __DIR__ . '/../services/ActivityLogger.php';
        (new ActivityLogger($db))->log(
            $companyId,
            $actor,
            'System',
            'company_website_updated',
            'oppdaterte website-utseende (alpha og navigasjonsstil)',
            null,
            null,
            30
        );
    } catch (Throwable $e) {
        error_log('Website settings update: activity logging failed.');
    }

    portalReply(200, ['success' => true, 'message' => 'Website-innstillingene er lagret.'] + $saved);
} catch (PortalSaasAuthorizationException $e) {
    portalReply(403, ['success' => false, 'message' => $e->getMessage()]);
} catch (InvalidArgumentException $e) {
    portalReply(400, ['success' => false, 'message' => $e->getMessage()]);
} catch (PortalWebsiteSchemaException $e) {
    portalReply(503, ['success' => false, 'error_code' => 'website_schema_missing', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    [$status, $body] = PortalDatabase::failure(
        $e,
        'company_website',
        'Kunne ikke hente eller lagre website-innstillingene. Prøv igjen.',
        'website_unavailable'
    );
    portalReply($status, $body);
}
