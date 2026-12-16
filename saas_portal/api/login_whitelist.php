<?php
declare(strict_types=1);

require_once __DIR__ . '/portal_request.php';
require_once __DIR__ . '/../services/PortalDatabase.php';
require_once __DIR__ . '/../services/PortalSaasIdentity.php';
require_once __DIR__ . '/../services/PortalLoginWhitelistService.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    portalReply(405, ['success' => false, 'message' => 'Handlingen krever GET eller POST.']);
}

$data = $method === 'GET' ? $_GET : portalPostData();

try {
    $db = PortalDatabase::connect();
    $actor = (string)$_SESSION['saas_admin_id'];
    $identity = PortalSaasIdentity::active($db, $actor);
    if (!empty($identity['view_only'])) {
        throw new PortalSaasAuthorizationException('Denne kontoen har bare tilgang til interessenter, notater og interesse.');
    }

    $service = new PortalLoginWhitelistService($db);
    $ip = PortalLoginWhitelistService::clientIp();
    $deviceToken = PortalLoginWhitelistService::currentDeviceToken();

    if ($method === 'GET') {
        portalReply(200, ['success' => true] + $service->getState($ip, $deviceToken));
    }

    $action = is_string($data['action'] ?? null) ? trim($data['action']) : '';

    if ($action === 'toggle_enabled') {
        $enabled = filter_var($data['enabled'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($enabled === null) {
            throw new InvalidArgumentException('Ugyldig av/på-verdi for whitelisting.');
        }
        $state = $service->setEnabled($enabled, $ip, $deviceToken, $actor);
        portalReply(200, [
            'success' => true,
            'message' => $enabled ? 'Whitelisting på innloggingssiden er aktivert.' : 'Whitelisting på innloggingssiden er slått av.',
        ] + $state);
    }

    if ($action === 'add_ip') {
        $value = is_string($data['value'] ?? null) ? $data['value'] : '';
        $label = is_string($data['label'] ?? null) ? $data['label'] : '';
        $state = $service->addIpOrCidr($value, $label, $ip, $deviceToken, $actor);
        portalReply(200, ['success' => true, 'message' => 'IP / CIDR er lagt til i whitelisten.'] + $state);
    }

    if ($action === 'trust_current_device') {
        $label = is_string($data['label'] ?? null) ? $data['label'] : '';
        $hint = PortalLoginWhitelistService::userAgentHint();
        $result = $service->trustDevice($label, $hint, $ip, $actor);
        PortalLoginWhitelistService::setDeviceCookie($result['token']);
        portalReply(200, ['success' => true, 'message' => 'Denne enheten er nå klarert for innlogging.'] + $result['state']);
    }

    if ($action === 'toggle_entry') {
        $entryId = is_string($data['id'] ?? null) ? trim($data['id']) : '';
        $active = filter_var($data['is_active'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($entryId === '' || $active === null) {
            throw new InvalidArgumentException('Ugyldig regel-ID eller status.');
        }
        $state = $service->setEntryActive($entryId, $active, $ip, $deviceToken);
        portalReply(200, ['success' => true, 'message' => $active ? 'Regelen er aktivert.' : 'Regelen er deaktivert.'] + $state);
    }

    if ($action === 'delete_entry') {
        $entryId = is_string($data['id'] ?? null) ? trim($data['id']) : '';
        if ($entryId === '') {
            throw new InvalidArgumentException('Ugyldig regel-ID.');
        }
        $state = $service->deleteEntry($entryId, $ip, $deviceToken);
        portalReply(200, ['success' => true, 'message' => 'Regelen er slettet fra whitelisten.'] + $state);
    }

    throw new InvalidArgumentException('Ukjent handling.');
} catch (PortalSaasAuthorizationException $e) {
    portalReply(403, ['success' => false, 'message' => $e->getMessage()]);
} catch (InvalidArgumentException $e) {
    portalReply(400, ['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    [$status, $body] = PortalDatabase::failure(
        $e,
        'login_whitelist',
        'Kunne ikke oppdatere innloggings-whitelisten. Prøv igjen.',
        'login_whitelist_unavailable'
    );
    portalReply($status, $body);
}
