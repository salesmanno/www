<?php
session_start();

if (!isset($_SESSION['saas_admin_id'])) {
    header('Location: /saas_portal/login.php?error=not_authorized');
    exit;
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../auth/require_active.php';

if (empty($_SESSION['portal_csrf'])) {
    $_SESSION['portal_csrf'] = bin2hex(random_bytes(32));
}

$admin_name = $_SESSION['saas_admin_name'] ?? 'Admin';
$portal_csrf = $_SESSION['portal_csrf'];
session_write_close();
?>
<!DOCTYPE html>
<html lang="no">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, nosnippet">
    <title>Innloggingstilgang (Whitelist) - SaaS Admin Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/saas_portal/assets/portal-workspace.css?v=<?= @filemtime(__DIR__ . '/../assets/portal-workspace.css') ?: 1 ?>" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="/saas_portal/pages/dashboard.php">
                <i class="bi bi-building-gear me-2"></i>SaaS Admin Portal
            </a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="/saas_portal/pages/dashboard.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-arrow-left me-1"></i>Tilbake til oversikt
                </a>
                <span class="text-white small d-none d-md-inline">
                    <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($admin_name) ?>
                </span>
                <a href="/saas_portal/auth/logout.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-box-arrow-right"></i> Logg ut
                </a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <div class="workspace-heading">
            <div>
                <div class="workspace-eyebrow">Sikkerhet / SaaS-innlogging</div>
                <h2>Innloggingstilgang (Whitelist)</h2>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span id="whitelistStatusBadge" class="badge text-bg-secondary">Laster…</span>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="whitelistEnabledToggle" disabled>
                    <label class="form-check-label small fw-semibold" for="whitelistEnabledToggle">Aktiver whitelisting</label>
                </div>
            </div>
        </div>

        <div id="whitelistAlert" role="status" aria-live="polite"></div>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <section class="portal-panel h-100">
                    <div class="portal-panel-title mb-2">
                        <h3 class="h6 mb-0"><i class="bi bi-router me-2"></i>Din nåværende IP-adresse</h3>
                        <span id="currentIpBadge" class="badge text-bg-light border">–</span>
                    </div>
                    <p class="small text-muted mb-2">Registrert IP for denne økten: <code id="currentIpText">–</code></p>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="addCurrentIpBtn" disabled>
                        <i class="bi bi-plus-circle me-1"></i>Legg til min nåværende IP
                    </button>
                </section>
            </div>
            <div class="col-md-6">
                <section class="portal-panel h-100">
                    <div class="portal-panel-title mb-2">
                        <h3 class="h6 mb-0"><i class="bi bi-phone me-2"></i>Klarert enhet (anbefalt for mobil / dynamisk IP)</h3>
                        <span id="currentDeviceBadge" class="badge text-bg-light border">–</span>
                    </div>
                    <p class="small text-muted mb-2">Lagrer en kryptografisk HttpOnly-cookie på denne nettleseren/enheten slik at innlogging fungerer selv når IP-adressen endres.</p>
                    <form id="trustDeviceForm" class="d-flex gap-2">
                        <input type="text" class="form-control form-control-sm" id="deviceLabelInput" placeholder="Navn på enhet, f.eks. Magnes iPhone" maxlength="120">
                        <button type="submit" class="btn btn-primary-custom btn-sm text-nowrap" id="trustDeviceBtn" disabled>
                            <i class="bi bi-shield-check me-1"></i>Klarer denne enheten
                        </button>
                    </form>
                </section>
            </div>
        </div>

        <section class="portal-panel mb-4">
            <div class="portal-panel-title mb-2">
                <h3 class="h6 mb-0"><i class="bi bi-plus-square me-2"></i>Legg til IP-adresse eller CIDR-område</h3>
            </div>
            <form id="addIpForm" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label for="ipValueInput" class="form-label small fw-semibold mb-1">IPv4, IPv6 eller CIDR</label>
                    <input type="text" class="form-control form-control-sm font-monospace" id="ipValueInput" placeholder="84.215.12.34 eller 84.215.12.0/24" required>
                </div>
                <div class="col-md-5">
                    <label for="ipLabelInput" class="form-label small fw-semibold mb-1">Beskrivelse (valgfritt)</label>
                    <input type="text" class="form-control form-control-sm" id="ipLabelInput" placeholder="F.eks. Kontor-VPN eller Hjemmenett" maxlength="120">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary-custom btn-sm w-100" id="addIpBtn" disabled>Legg til</button>
                </div>
            </form>
        </section>

        <section class="portal-panel">
            <div class="portal-panel-title mb-2">
                <h3 class="h6 mb-0"><i class="bi bi-list-check me-2"></i>Godkjente regler</h3>
                <span class="small text-muted" id="whitelistCount">0 regler</span>
            </div>
            <p class="small text-muted mb-3">Når whitelisting er aktiv, må besøkende på <code>/saas_portal/login.php</code> enten matche en aktiv IP/CIDR-regel eller ha en aktiv klarert enhet. Du kan ikke aktivere whitelisting eller slette siste regel som dekker din egen økt.</p>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Verdi / Enhet</th>
                            <th>Beskrivelse</th>
                            <th>Sist brukt</th>
                            <th>Status</th>
                            <th class="text-end">Handling</th>
                        </tr>
                    </thead>
                    <tbody id="whitelistTableBody">
                        <tr><td colspan="6" class="text-muted small py-3 text-center">Laster regler…</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <script>
        const portalCsrf = <?= json_encode($portal_csrf, JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="/saas_portal/assets/login-whitelist.js?v=<?= @filemtime(__DIR__ . '/../assets/login-whitelist.js') ?: 1 ?>"></script>
</body>
</html>
