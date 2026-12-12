<?php
session_start();

if (!isset($_SESSION['saas_admin_id'])) {
    header('Location: /saas_portal/login.php?error=not_authorized');
    exit;
}

if (empty($_SESSION['brreg_staff_csrf'])) {
    $_SESSION['brreg_staff_csrf'] = bin2hex(random_bytes(32));
}
if (empty($_SESSION['portal_csrf'])) {
    $_SESSION['portal_csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__.'/../auth/require_active.php';

$company_id = $_GET['id'] ?? '';

if (empty($company_id)) {
    header('Location: /saas_portal/pages/dashboard.php');
    exit;
}

$company_load_error = null;
try {
    $db = getDBConnection();
    if (!$db) throw new RuntimeException('Database unavailable');
    $stmt = $db->prepare("SELECT * FROM tenant_companies WHERE id = ?");
    $stmt->execute([$company_id]);
    $company = $stmt->fetch();
    $globalModules=($_SESSION['saas_admin_role'] ?? '')==='global_admin'
        ? PortalSaasIdentity::companyModules($db,(string)$_SESSION['saas_admin_id'],(string)$company_id) : [];
} catch (Throwable $error) {
    error_log('Company detail load failed: ' . $error->getMessage());
    $company_load_error = 'Kunne ikke laste bedriften. Databasen er utilgjengelig. Prøv igjen senere.';
    $company = ['name' => 'Bedrift utilgjengelig', 'subdomain' => ''];
}

if (!$company) {
    header('Location: /saas_portal/pages/dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="no">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($company['name']) ?> - Administrasjon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --primary-red: #dc2626;
            --dark-red: #991b1b;
        }
        
        body {
            background: #f3f4f6;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        
        .navbar {
            background: linear-gradient(135deg, var(--primary-red) 0%, var(--dark-red) 100%);
            padding: 1rem 0;
        }
        
        .navbar-brand {
            color: white !important;
            font-weight: 700;
        }
        
        .content-section {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .section-title {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 1rem;
            color: #1f2937;
        }
        
        .data-table {
            width: 100%;
        }
        
        .data-table th {
            background: #f9fafb;
            padding: 0.75rem;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .data-table td {
            padding: 0.75rem;
            border-top: 1px solid #e5e7eb;
        }
        
        .btn-primary-custom {
            background: linear-gradient(135deg, var(--primary-red), var(--dark-red));
            border: none;
            color: white;
        }
        
        .modal-header {
            background: linear-gradient(135deg, var(--primary-red), var(--dark-red));
            color: white;
        }
        
        .module-checkbox {
            margin: 0.5rem 0;
        }
    </style>
    <link href="/saas_portal/assets/portal-workspace.css?v=<?= @filemtime(__DIR__ . '/../assets/portal-workspace.css') ?: 1 ?>" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="/saas_portal/pages/dashboard.php">
                <i class="bi bi-arrow-left me-2"></i>Tilbake til oversikt
            </a>
        </div>
    </nav>
    
    <div class="container mt-4">
        <?php if ($company_load_error): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($company_load_error) ?> <a href="<?= htmlspecialchars('/saas_portal/pages/company_details.php?id=' . rawurlencode((string)$company_id)) ?>" class="btn btn-sm btn-outline-danger">Prøv igjen</a></div>
        </div></body></html>
        <?php exit; ?>
        <?php endif; ?>
        <div class="workspace-heading"><div><div class="workspace-eyebrow">Administrasjon / bedrift</div><h2><?= htmlspecialchars($company['name']) ?></h2><p class="text-muted mb-0 mt-1"><?= htmlspecialchars($company['subdomain']) ?>.salesman.no</p></div></div>
        <?php if (($_SESSION['saas_admin_role'] ?? '')==='global_admin'): ?>
        <section class="portal-panel mb-3" aria-label="Global SaaS-tilgang">
            <h3 class="h6">Global SaaS-tilgang</h3>
            <p class="small text-muted">Denne innloggingen kan administrere alle bedrifter og har tilgang til alle aktive moduler. Bedriftens features begrenser bare firmakontoene.</p>
            <div class="d-flex flex-wrap gap-2"><?php foreach ($globalModules as $module): ?><span class="badge text-bg-light"><?= htmlspecialchars($module['name']) ?></span><?php endforeach; ?></div>
        </section>
        <?php endif; ?>
        <div class="detail-grid">
        <div class="detail-main">
        <section class="portal-panel company-activity-panel">
            <img id="companyActivityWatermark" class="activity-watermark" alt="" aria-hidden="true" hidden>
            <div class="portal-panel-title"><h3><i class="bi bi-clock-history me-2"></i>Siste aktivitet</h3><button type="button" class="btn btn-sm btn-outline-secondary" id="companyActivityRefresh">Oppdater</button></div>
            <div class="activity-filters">
                <div><label for="companyActivityType" class="form-label small">Hendelsestype</label><select id="companyActivityType" class="form-select form-select-sm"><option value="">Alle hendelser</option></select></div>
                <div><label for="companyActivitySearch" class="form-label small">Søk i aktivitet</label><input type="search" id="companyActivitySearch" class="form-control form-control-sm" placeholder="Bruker eller hendelse"></div>
            </div>
            <div id="companyActivityStatus" role="status"></div>
            <div id="companyActivityFeed" class="activity-scroll"><div class="portal-skeleton" aria-label="Laster aktivitet"></div></div>
        </section>
        <h3 class="section-title">Bedriftsinnstillinger</h3>
        <ul class="nav nav-tabs mb-3">
            <li class="nav-item">
                <a class="nav-link active" id="email-tab" data-bs-toggle="tab" href="#email">
                    <i class="bi bi-envelope"></i> Epost
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="payment-tab" data-bs-toggle="tab" href="#payment">
                    <i class="bi bi-credit-card"></i> Betaling
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="data-cleanup-tab" data-bs-toggle="tab" href="#data-cleanup">
                    <i class="bi bi-trash3"></i> Datarydding
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="dns-tab" data-bs-toggle="tab" href="#dns">
                    <i class="bi bi-globe"></i> DNS
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="company-data-tab" data-bs-toggle="tab" href="#company-data">
                    <i class="bi bi-building"></i> Firmadata
                </a>
            </li>
            <li class="nav-item"><a class="nav-link" id="seo-tab" data-bs-toggle="tab" href="#seo">SEO</a></li>
            <li class="nav-item"><a class="nav-link" id="website-tab" data-bs-toggle="tab" href="#website"><i class="bi bi-window me-1"></i>Website</a></li>
            <li class="nav-item"><a class="nav-link" id="subscription-tab" data-bs-toggle="tab" href="#subscription"><i class="bi bi-receipt-cutoff me-1"></i>Abonnement</a></li>
        </ul>
        
        <div class="tab-content">
            <div class="tab-pane fade show active" id="email">
                <div class="content-section">
                    <h3 class="section-title">
                        <i class="bi bi-envelope"></i> Epost-konfigurasjon
                    </h3>
                    <p class="text-muted">Konfigurer SMTP og IMAP innstillinger for <?= htmlspecialchars($company['name']) ?></p>
                    <p><a class="btn btn-outline-secondary btn-sm" href="/saas_portal/pages/email_templates.php?owner=<?= rawurlencode((string)$company_id) ?>"><i class="bi bi-envelope-paper me-1"></i>Åpne firmaets e-postmaler i malverkstedet</a></p>

                    <div class="portal-panel mb-3" id="emailEditPanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <strong id="emailLockLabel">E-postinnstillinger er låst</strong>
                                <div class="small text-muted" id="emailLockHelp">Velg konto og lås opp for en tidsbegrenset endring.</div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span id="emailUnlockCountdown" class="small text-muted" aria-live="polite"></span>
                                <button type="button" class="btn btn-outline-primary btn-sm" id="emailUnlockButton" disabled>Lås opp for redigering</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="emailCancelButton" hidden>Avbryt og lås</button>
                            </div>
                        </div>
                        <div class="row align-items-end mt-3">
                            <div class="col-md-7">
                                <label for="emailAccountPicker" class="form-label">E-postkonto</label>
                                <select id="emailAccountPicker" class="form-select" disabled>
                                    <option value="">Laster kontoer…</option>
                                </select>
                            </div>
                            <div class="col-md-5 small text-muted" id="emailAccountHelp">Velg hvilken konto som skal redigeres.</div>
                        </div>
                    </div>
                    <div id="emailCredentialWarning" class="alert alert-warning mb-3" role="status" aria-live="polite" hidden></div>
                    
                    <form id="emailConfigForm">
                        <input type="hidden" id="emailConfigurationId" name="configuration_id">
                        <div class="portal-panel p-3 mb-4">
                            <label class="form-label" for="email_credential_storage">Lagring for nye passord</label>
                            <select class="form-select" id="email_credential_storage" name="credential_storage" data-email-storage disabled>
                                <option value="existing">Eksisterende lagringsmåte (standard)</option>
                                <option value="plaintext">Rå lagring uten kryptering</option>
                            </select>
                            <div class="form-text">Rå lagring skal bare velges hvis e-postmodulen leser rå passord, ikke hvis den forventer dekoding.</div>
                            <div class="alert alert-warning mt-2 mb-2" data-email-plaintext-warning hidden>Passordene som fylles inn lagres ukryptert, også i kolonner med navn som slutter på _encrypted.</div>
                            <label class="form-check small mt-2" data-email-plaintext-consent-wrap hidden>
                                <input class="form-check-input" type="checkbox" data-email-plaintext-consent disabled>
                                <span class="form-check-label">Jeg forstår at nye passord lagres ukryptert og bekrefter rå lagring.</span>
                            </label>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <h5 class="mb-3">SMTP (Utgående epost)</h5>
                                <div class="mb-3">
                                    <label class="form-label">SMTP Server</label>
                                    <input type="text" class="form-control" id="smtp_host" name="smtp_host" placeholder="smtp.example.com">
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Port</label>
                                        <input type="number" class="form-control" id="smtp_port" name="smtp_port" placeholder="587" value="587">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Kryptering</label>
                                        <select class="form-select" id="smtp_encryption" name="smtp_encryption">
                                            <option value="tls">TLS</option>
                                            <option value="ssl">SSL</option>
                                            <option value="none">Ingen</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Brukernavn</label>
                                    <input type="text" class="form-control" id="smtp_username" name="smtp_username">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Passord</label>
                                    <input type="password" class="form-control" id="smtp_password" name="smtp_password" placeholder="La stå tom for å beholde eksisterende">
                                    <label class="form-check small text-muted mt-2"><input class="form-check-input" type="checkbox" data-email-clear-secret="smtp_password" disabled> <span class="form-check-label">Fjern lagret SMTP-passord ved lagring</span></label>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Fra-adresse</label>
                                    <input type="email" class="form-control" id="smtp_from_email" name="smtp_from_email" placeholder="noreply@example.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Fra-navn</label>
                                    <input type="text" class="form-control" id="smtp_from_name" name="smtp_from_name" placeholder="Min Bedrift AS">
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <h5 class="mb-3">IMAP (Innkommende epost)</h5>
                                <div class="mb-3">
                                    <label class="form-label">IMAP Server</label>
                                    <input type="text" class="form-control" id="imap_host" name="imap_host" placeholder="imap.example.com">
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Port</label>
                                        <input type="number" class="form-control" id="imap_port" name="imap_port" placeholder="993" value="993">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Kryptering</label>
                                        <select class="form-select" id="imap_encryption" name="imap_encryption">
                                            <option value="ssl">SSL</option>
                                            <option value="tls">TLS</option>
                                            <option value="none">Ingen</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Brukernavn</label>
                                    <input type="text" class="form-control" id="imap_username" name="imap_username">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Passord</label>
                                    <input type="password" class="form-control" id="imap_password" name="imap_password" placeholder="La stå tom for å beholde eksisterende">
                                    <label class="form-check small text-muted mt-2"><input class="form-check-input" type="checkbox" data-email-clear-secret="imap_password" disabled> <span class="form-check-label">Fjern lagret IMAP-passord ved lagring</span></label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center mt-4">
                            <div class="small text-muted" id="emailSupportedFieldsNotice"></div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary" id="testEmailBtn" onclick="testEmailConnection()" disabled>
                                    <i class="bi bi-activity"></i> Test nettverkstilkobling
                                </button>
                                <button type="button" class="btn btn-success" id="connectEmailBtn" onclick="connectEmail()" disabled>
                                    <i class="bi bi-link-45deg"></i> Aktiver e-post
                                </button>
                                <button type="button" class="btn btn-primary-custom" id="emailSaveButton" onclick="saveEmailConfig()" disabled>
                                    <i class="bi bi-save"></i> Lagre konfigurasjon
                                </button>
                            </div>
                        </div>
                    </form>
                    
                    <div id="emailConnectionStatus" class="mt-3 alert" style="display: none;"></div>
                    <div id="emailConfigNotice" class="text-muted small mt-3"></div>
                    <div id="emailConfigStatus" class="mt-3"></div>
                </div>
            </div>
            
            <div class="tab-pane fade" id="payment">
                <div class="content-section">
                    <h3 class="section-title">
                        <i class="bi bi-credit-card"></i> Betalingskonfigurasjon
                    </h3>
                    <p class="text-muted">Konfigurer betalingsgatewayer for <?= htmlspecialchars($company['name']) ?></p>

                    <div class="portal-panel mb-4" id="paymentEditPanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <strong id="paymentLockLabel">Betalingsinnstillinger er låst</strong>
                                <div class="small text-muted" id="paymentLockHelp">Lås opp for å gjøre en tidsbegrenset endring. Hemmelige verdier vises aldri.</div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span id="paymentUnlockCountdown" class="small text-muted" aria-live="polite"></span>
                                <button type="button" class="btn btn-outline-primary btn-sm" id="paymentUnlockButton" disabled>Lås opp for redigering</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="paymentCancelButton" hidden>Avbryt og lås</button>
                            </div>
                        </div>
                    </div>
                    <div id="paymentCredentialWarning" class="alert alert-info mb-4" role="status" aria-live="polite">
                        Kontrollerer om sikker lagring av betalingsnøkler er tilgjengelig…
                    </div>
                    
                    <div class="portal-empty mb-3" id="paymentEmptyState" role="status" hidden>
                        <strong>Ingen betalingsleverandør er satt opp ennå.</strong>
                        <div class="small mt-1">Velg en leverandør for å opprette den første konfigurasjonen. Innstillingene er ikke avhengige av aktiv modulbruk.</div>
                        <button type="button" class="btn btn-sm btn-outline-primary mt-3" onclick="document.getElementById('vipps-pill').click()">Start med Vipps</button>
                    </div>
                    <div class="row g-3 mb-4" id="paymentProviderCards" role="tablist" aria-label="Betalingsleverandører">
                        <div class="col-md-4">
                            <button class="nav-link active text-start border rounded w-100 h-100 p-3" id="vipps-pill" data-bs-toggle="pill" data-bs-target="#vipps-config" type="button" role="tab">
                                <span class="d-flex justify-content-between align-items-center"><strong>Vipps</strong><span class="badge text-bg-secondary" data-gateway-status="vipps">Kontrollerer…</span></span>
                                <span class="d-block small text-muted mt-2">Nøkler, miljø og aktivering</span>
                            </button>
                        </div>
                        <div class="col-md-4">
                            <button class="nav-link text-start border rounded w-100 h-100 p-3" id="stripe-pill" data-bs-toggle="pill" data-bs-target="#stripe-config" type="button" role="tab">
                                <span class="d-flex justify-content-between align-items-center"><strong>Stripe</strong><span class="badge text-bg-secondary" data-gateway-status="stripe">Kontrollerer…</span></span>
                                <span class="d-block small text-muted mt-2">Nøkler, miljø og aktivering</span>
                            </button>
                        </div>
                        <div class="col-md-4">
                            <button class="nav-link text-start border rounded w-100 h-100 p-3" id="paypal-pill" data-bs-toggle="pill" data-bs-target="#paypal-config" type="button" role="tab">
                                <span class="d-flex justify-content-between align-items-center"><strong>PayPal</strong><span class="badge text-bg-secondary" data-gateway-status="paypal">Kontrollerer…</span></span>
                                <span class="d-block small text-muted mt-2">Nøkler, miljø og aktivering</span>
                            </button>
                        </div>
                    </div>
                    
                    <div class="tab-content" id="paymentGatewayTabContent">
                        <!-- Vipps Configuration -->
                        <div class="tab-pane fade show active" id="vipps-config" role="tabpanel">
                            <div class="alert alert-warning mb-3" data-gateway-repair="vipps" role="status" hidden>
                                Denne Vipps-raden mangler kobling til betalingskonfigurasjonen. En bevisst lagring reparerer koblingen.
                            </div>
                            <form id="vippsConfigForm">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Visningsnavn</label>
                                        <input type="text" class="form-control" name="display_name" value="Vipps" readonly>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Aktiv</label>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="vipps_is_active" name="is_active">
                                        </div>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Testmodus</label>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="vipps_test_mode" name="test_mode" checked>
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="vipps_credential_environment">Miljø for betalingsnøkler</label>
                                    <select class="form-select" id="vipps_credential_environment" name="credential_environment" data-gateway-environment="vipps" disabled>
                                        <option value="production">Produksjon</option>
                                        <option value="test">Test</option>
                                    </select>
                                    <div class="form-text" data-environment-help="vipps">Testmiljø er utilgjengelig for denne leverandøren.</div>
                                </div>
                                <div class="portal-panel p-3 mb-3" data-storage-panel="vipps">
                                    <label class="form-label" for="vipps_credential_storage">Lagring for nye nøkler</label>
                                    <select class="form-select" id="vipps_credential_storage" name="credential_storage" data-credential-storage="vipps" disabled>
                                        <option value="existing">Eksisterende lagringsmåte (standard)</option>
                                        <option value="plaintext">Rå lagring uten kryptering</option>
                                    </select>
                                    <div class="form-text">Rå lagring skal bare velges hvis betalingsmodulen leser rå verdier, ikke hvis den forventer dekoding.</div>
                                    <div class="alert alert-warning mt-2 mb-2" data-plaintext-warning="vipps" hidden>Valgte betalingsnøkler lagres ukryptert, også i kolonner med navn som slutter på _encrypted.</div>
                                    <label class="form-check small mt-2" data-plaintext-consent-wrap="vipps" hidden>
                                        <input class="form-check-input" type="checkbox" data-plaintext-consent="vipps" disabled>
                                        <span class="form-check-label">Jeg forstår at disse nøklene lagres ukryptert og bekrefter rå lagring.</span>
                                    </label>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Client ID</label>
                                    <input type="text" class="form-control" id="vipps_client_id" name="vipps_client_id">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Client Secret</label>
                                    <input type="password" class="form-control" id="vipps_client_secret" name="vipps_client_secret" placeholder="La stå tom for å beholde eksisterende">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Merchant Serial Number</label>
                                    <input type="text" class="form-control" id="vipps_merchant_serial" name="vipps_merchant_serial_number">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Subscription Key</label>
                                    <input type="text" class="form-control" id="vipps_subscription_key" name="vipps_subscription_key">
                                </div>
                                <button type="button" class="btn btn-primary-custom" onclick="savePaymentGateway('vipps')">
                                    <i class="bi bi-save"></i> Lagre Vipps-konfigurasjon
                                </button>
                            </form>
                        </div>
                        
                        <!-- Stripe Configuration -->
                        <div class="tab-pane fade" id="stripe-config" role="tabpanel">
                            <div class="alert alert-warning mb-3" data-gateway-repair="stripe" role="status" hidden>
                                Denne Stripe-raden mangler kobling til betalingskonfigurasjonen. En bevisst lagring reparerer koblingen.
                            </div>
                            <form id="stripeConfigForm">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Visningsnavn</label>
                                        <input type="text" class="form-control" name="display_name" value="Stripe" readonly>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Aktiv</label>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="stripe_is_active" name="is_active">
                                        </div>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Testmodus</label>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="stripe_test_mode" name="test_mode" checked>
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="stripe_credential_environment">Miljø for betalingsnøkler</label>
                                    <select class="form-select" id="stripe_credential_environment" name="credential_environment" data-gateway-environment="stripe" disabled>
                                        <option value="production">Produksjon</option>
                                        <option value="test">Test</option>
                                    </select>
                                    <div class="form-text" data-environment-help="stripe">Testmiljø er utilgjengelig for denne leverandøren.</div>
                                </div>
                                <div class="portal-panel p-3 mb-3" data-storage-panel="stripe">
                                    <label class="form-label" for="stripe_credential_storage">Lagring for nye nøkler</label>
                                    <select class="form-select" id="stripe_credential_storage" name="credential_storage" data-credential-storage="stripe" disabled>
                                        <option value="existing">Eksisterende lagringsmåte (standard)</option>
                                        <option value="plaintext">Rå lagring uten kryptering</option>
                                    </select>
                                    <div class="form-text">Rå lagring skal bare velges hvis betalingsmodulen leser rå verdier, ikke hvis den forventer dekoding.</div>
                                    <div class="alert alert-warning mt-2 mb-2" data-plaintext-warning="stripe" hidden>Valgte betalingsnøkler lagres ukryptert, også i kolonner med navn som slutter på _encrypted.</div>
                                    <label class="form-check small mt-2" data-plaintext-consent-wrap="stripe" hidden>
                                        <input class="form-check-input" type="checkbox" data-plaintext-consent="stripe" disabled>
                                        <span class="form-check-label">Jeg forstår at disse nøklene lagres ukryptert og bekrefter rå lagring.</span>
                                    </label>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Public Key</label>
                                    <input type="text" class="form-control" id="stripe_public_key" name="stripe_public_key">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Secret Key</label>
                                    <input type="password" class="form-control" id="stripe_secret_key" name="stripe_secret_key" placeholder="La stå tom for å beholde eksisterende">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Webhook Secret</label>
                                    <input type="text" class="form-control" id="stripe_webhook_secret" name="stripe_webhook_secret">
                                </div>
                                <button type="button" class="btn btn-primary-custom" onclick="savePaymentGateway('stripe')">
                                    <i class="bi bi-save"></i> Lagre Stripe-konfigurasjon
                                </button>
                            </form>
                        </div>
                        
                        <!-- PayPal Configuration -->
                        <div class="tab-pane fade" id="paypal-config" role="tabpanel">
                            <div class="alert alert-warning mb-3" data-gateway-repair="paypal" role="status" hidden>
                                Denne PayPal-raden mangler kobling til betalingskonfigurasjonen. En bevisst lagring reparerer koblingen.
                            </div>
                            <form id="paypalConfigForm">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Visningsnavn</label>
                                        <input type="text" class="form-control" name="display_name" value="PayPal" readonly>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Aktiv</label>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="paypal_is_active" name="is_active">
                                        </div>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Testmodus</label>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="paypal_test_mode" name="test_mode" checked>
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="paypal_credential_environment">Miljø for betalingsnøkler</label>
                                    <select class="form-select" id="paypal_credential_environment" name="credential_environment" data-gateway-environment="paypal" disabled>
                                        <option value="production">Produksjon</option>
                                        <option value="test">Test</option>
                                    </select>
                                    <div class="form-text" data-environment-help="paypal">Testmiljø er utilgjengelig for denne leverandøren.</div>
                                </div>
                                <div class="portal-panel p-3 mb-3" data-storage-panel="paypal">
                                    <label class="form-label" for="paypal_credential_storage">Lagring for nye nøkler</label>
                                    <select class="form-select" id="paypal_credential_storage" name="credential_storage" data-credential-storage="paypal" disabled>
                                        <option value="existing">Eksisterende lagringsmåte (standard)</option>
                                        <option value="plaintext">Rå lagring uten kryptering</option>
                                    </select>
                                    <div class="form-text">Rå lagring skal bare velges hvis betalingsmodulen leser rå verdier, ikke hvis den forventer dekoding.</div>
                                    <div class="alert alert-warning mt-2 mb-2" data-plaintext-warning="paypal" hidden>Valgte betalingsnøkler lagres ukryptert, også i kolonner med navn som slutter på _encrypted.</div>
                                    <label class="form-check small mt-2" data-plaintext-consent-wrap="paypal" hidden>
                                        <input class="form-check-input" type="checkbox" data-plaintext-consent="paypal" disabled>
                                        <span class="form-check-label">Jeg forstår at disse nøklene lagres ukryptert og bekrefter rå lagring.</span>
                                    </label>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Client ID</label>
                                    <input type="text" class="form-control" id="paypal_client_id" name="paypal_client_id">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Client Secret</label>
                                    <input type="password" class="form-control" id="paypal_client_secret" name="paypal_client_secret" placeholder="La stå tom for å beholde eksisterende">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Webhook ID</label>
                                    <input type="text" class="form-control" id="paypal_webhook_id" name="paypal_webhook_id">
                                </div>
                                <button type="button" class="btn btn-primary-custom" onclick="savePaymentGateway('paypal')">
                                    <i class="bi bi-save"></i> Lagre PayPal-konfigurasjon
                                </button>
                            </form>
                        </div>
                    </div>
                    
                    <div id="paymentConfigStatus" class="mt-3"></div>
                </div>
            </div>

            <div class="tab-pane fade" id="data-cleanup">
                <div class="content-section">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <h3 class="section-title mb-1">
                                <i class="bi bi-trash3"></i> Datarydding for <?= htmlspecialchars($company['name']) ?>
                            </h3>
                            <p class="text-muted mb-0">Slett spesifikke eller alle tjenester, produkter, medlemskap, utleieobjekter, ordrer og kontanttransaksjoner i unified_ledger for denne bedriften.</p>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="cleanupRefreshBtn">
                                <i class="bi bi-arrow-clockwise"></i> Oppdater
                            </button>
                            <button type="button" class="btn btn-outline-danger btn-sm" id="cleanupDeleteAllCatalogBtn" disabled>
                                <i class="bi bi-trash3"></i> Slett alle tjenester, produkter, medlemskap og utleie
                            </button>
                        </div>
                    </div>

                    <div class="alert alert-warning py-2 small mb-3" role="note">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        Sletting er permanent og gjelder bare denne bedriften. For <strong>unified_ledger</strong> vises og slettes utelukkende transaksjoner med betalingsmåte kontant (<code>cash</code> / <code>kontant</code>). For ordrer kan både utkast, sendte og fullførte ordrer slettes.
                    </div>

                    <div id="cleanupStatus" role="status" aria-live="polite"></div>

                    <div class="d-flex flex-wrap gap-2 mb-3" id="cleanupCategoryPills" role="tablist" aria-label="Datakategorier"></div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div class="flex-grow-1" style="max-width: 340px;">
                            <input type="search" class="form-control form-control-sm" id="cleanupSearchInput" placeholder="Filtrer i valgt kategori…">
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-danger btn-sm" id="cleanupDeleteSelectedBtn" disabled>
                                <i class="bi bi-trash"></i> Slett valgte (0)
                            </button>
                            <button type="button" class="btn btn-outline-danger btn-sm" id="cleanupDeleteCategoryAllBtn" disabled>
                                <i class="bi bi-trash3"></i> Slett alle i kategorien (0)
                            </button>
                        </div>
                    </div>

                    <div id="cleanupTruncatedNotice" class="alert alert-info py-2 small" hidden></div>

                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle data-table mb-0" id="cleanupTable">
                            <thead>
                                <tr>
                                    <th style="width: 38px;"><input type="checkbox" class="form-check-input" id="cleanupSelectAll" aria-label="Velg alle synlige"></th>
                                    <th>Navn / referanse</th>
                                    <th>Status</th>
                                    <th class="text-end">Beløp</th>
                                    <th>Dato</th>
                                    <th class="text-end" style="width: 90px;">Handling</th>
                                </tr>
                            </thead>
                            <tbody id="cleanupTableBody">
                                <tr><td colspan="6" class="text-muted text-center py-4">Åpne fanen for å laste bedriftens data…</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="dns">
                <div class="content-section">
                    <h3 class="section-title">
                        <i class="bi bi-globe"></i> DNS & Subdomain-administrasjon
                    </h3>
                    <p class="text-muted">Administrer DNS-records og subdomener for <?= htmlspecialchars($company['name']) ?></p>
                    
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <div class="alert alert-info">
                                <i class="bi bi-info-circle"></i>
                                <strong>Subdomain:</strong> <?= htmlspecialchars($company['subdomain']) ?>.salesman.no
                                <br>
                                <strong>Status:</strong> <span id="dnsStatus">Laster...</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-body">
                                    <h5 class="card-title">Opprett subdomain</h5>
                                    <p class="card-text text-muted">Opprett DNS A-record for <?= htmlspecialchars($company['subdomain']) ?>.salesman.no</p>
                                    <button class="btn btn-primary-custom" id="createSubdomainBtn" onclick="createSubdomain()">
                                        <i class="bi bi-plus-circle"></i> Opprett subdomain
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-body">
                                    <h5 class="card-title">Slett subdomain</h5>
                                    <p class="card-text text-muted">Fjern DNS-record for dette subdomenet</p>
                                    <button class="btn btn-danger" id="deleteSubdomainBtn" onclick="deleteSubdomain()" disabled>
                                        <i class="bi bi-trash"></i> Slett subdomain
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <h5>DNS-informasjon</h5>
                        <div id="dnsInfo">
                            <p class="text-muted">Laster DNS-informasjon...</p>
                        </div>
                    </div>
                    
                    <div id="dnsMessage" class="mt-3"></div>
                </div>
            </div>
            
            <div class="tab-pane fade" id="company-data">
                <div class="content-section">
                    <h3 class="section-title">
                        <i class="bi bi-building"></i> Firmadata
                    </h3>
                    <p class="text-muted">Administrer firmainformasjon og innstillinger</p>
                    
                    <form id="companyDataForm">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Firmanavn *</label>
                                <input type="text" class="form-control" name="name" value="<?= htmlspecialchars($company['name']) ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Subdomain *</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" name="subdomain" id="subdomainInput" value="<?= htmlspecialchars($company['subdomain']) ?>" required pattern="[a-z0-9-]+" title="Kun små bokstaver, tall og bindestrek">
                                    <span class="input-group-text">.salesman.no</span>
                                </div>
                                <small class="text-muted">Kun små bokstaver, tall og bindestrek. Eksempel: mittkule-firma</small>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Juridisk navn</label>
                                <input type="text" class="form-control" name="legal_name" value="<?= htmlspecialchars($company['legal_name'] ?? '') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Organisasjonsnummer</label>
                                <input type="text" class="form-control" name="org_number" value="<?= htmlspecialchars($company['org_number'] ?? '') ?>">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Bransje</label>
                            <input type="text" class="form-control" name="industry" value="<?= htmlspecialchars($company['industry'] ?? '') ?>" placeholder="F.eks. IT, Reiseliv, Detaljhandel">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Om bedriften</label>
                            <textarea class="form-control" name="about_us" rows="4" placeholder="Beskrivelse av bedriften..."><?= htmlspecialchars($company['about_us'] ?? '') ?></textarea>
                        </div>
                        
                        <hr class="my-4">
                        <h5 class="mb-3">Kontaktinformasjon</h5>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">E-post</label>
                                <input type="email" class="form-control" name="contact_email" value="<?= htmlspecialchars($company['contact_email'] ?? '') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Telefon</label>
                                <input type="text" class="form-control" name="contact_phone" value="<?= htmlspecialchars($company['contact_phone'] ?? '') ?>">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Nettside</label>
                            <input type="text" class="form-control" name="website" value="<?= htmlspecialchars($company['website'] ?? '') ?>" placeholder="https://eksempel.no">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Logo URL</label>
                            <input type="text" class="form-control" name="logo_url" value="<?= htmlspecialchars($company['logo_url'] ?? '') ?>" placeholder="https://eksempel.no/logo.png">
                            <small class="text-muted">Lenke til firmalogo (vises på nettside og i "Ditt Firma"-modulen)</small>
                        </div>
                        
                        <hr class="my-4">
                        <h5 class="mb-3">Adresse</h5>
                        
                        <div class="mb-3">
                            <label class="form-label">Gateadresse</label>
                            <input type="text" class="form-control" name="address_street" value="<?= htmlspecialchars($company['address_street'] ?? '') ?>">
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Postnummer</label>
                                <input type="text" class="form-control" name="address_zip" value="<?= htmlspecialchars($company['address_zip'] ?? '') ?>">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Poststed</label>
                                <input type="text" class="form-control" name="address_city" value="<?= htmlspecialchars($company['address_city'] ?? '') ?>">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Land</label>
                                <input type="text" class="form-control" name="address_country" value="<?= htmlspecialchars($company['address_country'] ?? 'Norway') ?>">
                            </div>
                        </div>
                        
                        <hr class="my-4">
                        <h5 class="mb-3">Ditt Firma-modul passord</h5>
                        <p class="text-muted small">Dette passordet brukes for å låse opp "Ditt Firma"-modulen i hovedsystemet.</p>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nytt passord</label>
                                <input type="password" class="form-control" name="admin_password" id="admin_password" placeholder="La stå tom for å beholde nåværende">
                                <small class="text-muted">Minimum 6 tegn</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Bekreft passord</label>
                                <input type="password" class="form-control" name="admin_password_confirm" id="admin_password_confirm">
                            </div>
                        </div>
                        
                        <?php if (!empty($company['admin_password_hash'])): ?>
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i> Passord er satt. Siste endring: <?= date('d.m.Y H:i', strtotime($company['password_last_changed'])) ?>
                        </div>
                        <?php else: ?>
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle"></i> Ingen passord er satt for "Ditt Firma"-modulen
                        </div>
                        <?php endif; ?>
                        
                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary-custom">
                                <i class="bi bi-save"></i> Lagre firmadata
                            </button>
                        </div>
                    </form>
                    
                    <div id="companyDataMessage" class="mt-3"></div>
                </div>
            </div>
            <div class="tab-pane fade" id="seo">
                <section class="content-section">
                    <h3 class="section-title">Synlighet i søk</h3>
                    <p class="text-muted small">Disse feltene styrer metadata på bedriftens offentlige side. Søkeord er valgfrie og gir ingen garanti for rangering.</p>
                    <form id="companySeoForm" novalidate>
                        <div class="mb-3">
                            <label for="seoTitle" class="form-label">SEO-tittel</label>
                            <input type="text" id="seoTitle" name="seo_title" class="form-control" maxlength="510" aria-describedby="seoTitleHelp" disabled>
                            <div id="seoTitleHelp" class="form-text">Maks 255 tegn.</div>
                        </div>
                        <div class="mb-3">
                            <label for="seoDescription" class="form-label">SEO-beskrivelse</label>
                            <textarea id="seoDescription" name="seo_description" class="form-control" rows="4" maxlength="2000" aria-describedby="seoDescriptionHelp" disabled></textarea>
                            <div id="seoDescriptionHelp" class="form-text">Maks 1 000 tegn.</div>
                        </div>
                        <div class="mb-3">
                            <label for="seoKeywords" class="form-label">Søkeord</label>
                            <input type="text" id="seoKeywords" name="seo_keywords" class="form-control" maxlength="4000" aria-describedby="seoKeywordsHelp" disabled>
                            <div id="seoKeywordsHelp" class="form-text">Skill søkeord med komma. Maks 2 000 tegn. Søkeord garanterer ikke bedre rangering.</div>
                        </div>
                        <div class="mb-3">
                            <label for="seoCanonicalUrl" class="form-label">Kanonisk URL</label>
                            <input type="url" id="seoCanonicalUrl" name="canonical_url" class="form-control" maxlength="1000" aria-describedby="seoCanonicalUrlHelp" disabled>
                            <div id="seoCanonicalUrlHelp" class="form-text">Valgfritt. Bruk en absolutt HTTP- eller HTTPS-adresse. Tøm feltet for å fjerne overstyringen. Maks 500 tegn.</div>
                        </div>
                        <button type="submit" id="seoSaveButton" class="btn btn-primary-custom" disabled>Lagre SEO</button>
                    </form>
                    <div id="companySeoStatus" class="mt-3" role="status" aria-live="polite"></div>
                </section>
            </div>
            <div class="tab-pane fade" id="website">
                <section class="content-section">
                    <form id="companyWebsiteForm" novalidate>
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                            <div>
                                <h3 class="section-title mb-1"><i class="bi bi-window me-2"></i>Website</h3>
                                <p class="text-muted small mb-0">Oppsett av kundesiden (<code>tenant_website_general</code>) for <?= htmlspecialchars($company['name']) ?>. SEO-feltene styres i egen SEO-fane.</p>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span id="websiteDirtyCount" class="badge bg-warning-subtle text-dark border" hidden></span>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="websiteResetBtn" disabled>Tilbakestill</button>
                                <button type="submit" class="btn btn-primary-custom btn-sm" id="websiteSaveBtn" disabled><i class="bi bi-save me-1"></i>Lagre</button>
                            </div>
                        </div>

                        <div id="websiteEditorStatus" role="status" aria-live="polite"></div>
                        <div id="websiteSchemaWarning" class="alert alert-warning py-2 small" role="alert" hidden></div>

                        <!-- Sub-sections matching the documented presentation structure -->
                        <div class="ws-subnav mb-3" role="tablist" aria-label="Website-seksjoner">
                            <button type="button" class="ws-subnav-btn is-active" role="tab" aria-selected="true" data-ws-section="chrome">
                                <i class="bi bi-layout-navbar me-1"></i>Toppfelt, Nav &amp; Bunnfelt
                            </button>
                            <button type="button" class="ws-subnav-btn" role="tab" aria-selected="false" data-ws-section="identity">
                                <i class="bi bi-badge-tm me-1"></i>Identitet &amp; Merkevare
                            </button>
                            <button type="button" class="ws-subnav-btn" role="tab" aria-selected="false" data-ws-section="colors">
                                <i class="bi bi-palette me-1"></i>Farger &amp; Dimensjoner
                            </button>
                            <button type="button" class="ws-subnav-btn" role="tab" aria-selected="false" data-ws-section="content">
                                <i class="bi bi-card-text me-1"></i>Startinnhold &amp; Kontakt
                            </button>
                            <button type="button" class="ws-subnav-btn" role="tab" aria-selected="false" data-ws-section="ops">
                                <i class="bi bi-sliders me-1"></i>Startside &amp; Drift
                            </button>
                        </div>

                        <!-- 1. Toppfelt, navigasjon og bunnfelt -->
                        <div class="ws-section" data-ws-panel="chrome">
                            <div class="ws-preview-canvas mb-3" id="websitePreviewCanvas" aria-label="Forhåndsvisning av toppfelt og navigasjon">
                                <div class="ws-preview-shell" id="websitePreviewShell" data-placement="top" data-nav-style="line" data-nav-position="center">
                                    <div class="ws-preview-header" id="websitePreviewHeader">
                                        <span class="ws-preview-identity">
                                            <span class="ws-preview-logo-dot"><i class="bi bi-building"></i></span>
                                            <span id="websitePreviewBrand"><?= htmlspecialchars($company['name']) ?></span>
                                        </span>
                                        <span class="ws-preview-socials" id="websitePreviewSocialsHeader" aria-hidden="true" hidden>
                                            <i class="bi bi-instagram"></i>
                                            <i class="bi bi-facebook"></i>
                                            <i class="bi bi-envelope"></i>
                                        </span>
                                    </div>
                                    <div class="ws-preview-nav" id="websitePreviewNav" aria-hidden="true">
                                        <span class="ws-preview-tab">Hjem</span>
                                        <span class="ws-preview-tab is-active">Tjenester</span>
                                        <span class="ws-preview-tab">Om oss</span>
                                        <span class="ws-preview-socials ms-2" id="websitePreviewSocialsNav" hidden>
                                            <i class="bi bi-instagram"></i>
                                            <i class="bi bi-facebook"></i>
                                        </span>
                                    </div>
                                    <div class="ws-preview-body-stub">
                                        <span>Alpha endrer kun bakgrunnsflaten (ingen blur) — logo, tekst, lenker og ikoner har full synlighet</span>
                                        <span class="badge bg-light text-dark border" id="websiteEffectiveAlphaBadge" hidden></span>
                                    </div>
                                </div>
                            </div>
                            <div id="websitePreviewBackdropNote" class="small text-muted mb-3" hidden>
                                <i class="bi bi-image me-1"></i><code>backdrop_image_url</code> er konfigurert og vises på header-/bunnkrom med jevnt headerfarget overlay.
                            </div>

                            <div class="ws-controls-row mb-3">
                                <div class="ws-control-card">
                                    <div class="ws-control-head">
                                        <label>Struktur (<code>navigation_style</code>)</label>
                                    </div>
                                    <div class="btn-group btn-group-sm w-100" role="group" aria-label="Navigasjonsstruktur">
                                        <input type="radio" class="btn-check" name="website_navigation_style" id="wsPlacementTop" value="top" checked>
                                        <label class="btn btn-outline-secondary" for="wsPlacementTop">Topp</label>
                                        <input type="radio" class="btn-check" name="website_navigation_style" id="wsPlacementHeader" value="header">
                                        <label class="btn btn-outline-secondary" for="wsPlacementHeader">I header</label>
                                        <input type="radio" class="btn-check" name="website_navigation_style" id="wsPlacementSide" value="side">
                                        <label class="btn btn-outline-secondary" for="wsPlacementSide">Side</label>
                                    </div>
                                    <div id="websitePlacementNote" class="small text-muted mt-2" hidden>
                                        Ved <code>header</code> samles logo, meny og sosiale lenker i én bar med <code>min(header_bg_alpha, nav_bg_alpha)</code>.
                                    </div>
                                </div>

                                <div class="ws-control-card">
                                    <div class="ws-control-head">
                                        <label for="websiteHeaderAlphaSlider">Header-bakgrunn (<code>header_bg_alpha</code>)</label>
                                        <span class="ws-alpha-pct" id="websiteHeaderAlphaPct">100%</span>
                                    </div>
                                    <div class="ws-alpha-inputs">
                                        <input type="range" id="websiteHeaderAlphaSlider" min="0" max="1" step="0.05" value="1">
                                        <input type="number" class="form-control form-control-sm" id="websiteHeaderAlphaNumber" min="0" max="1" step="0.05" value="1.00" aria-label="header_bg_alpha verdi">
                                    </div>
                                    <div class="ws-alpha-presets">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-alpha-target="header" data-alpha-preset="0">0</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-alpha-target="header" data-alpha-preset="0.5">0.5</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-alpha-target="header" data-alpha-preset="1">1</button>
                                    </div>
                                </div>

                                <div class="ws-control-card">
                                    <div class="ws-control-head">
                                        <label for="websiteNavAlphaSlider">Nav-bakgrunn (<code>nav_bg_alpha</code>)</label>
                                        <span class="ws-alpha-pct" id="websiteNavAlphaPct">100%</span>
                                    </div>
                                    <div class="ws-alpha-inputs">
                                        <input type="range" id="websiteNavAlphaSlider" min="0" max="1" step="0.05" value="1">
                                        <input type="number" class="form-control form-control-sm" id="websiteNavAlphaNumber" min="0" max="1" step="0.05" value="1.00" aria-label="nav_bg_alpha verdi">
                                    </div>
                                    <div class="ws-alpha-presets">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-alpha-target="nav" data-alpha-preset="0">0</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-alpha-target="nav" data-alpha-preset="0.5">0.5</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-alpha-target="nav" data-alpha-preset="1">1</button>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-2">
                                <div class="col-sm-6 col-md-4">
                                    <label class="form-label small fw-semibold mb-1" for="ws_nav_style">Navigasjonsstil (<code>nav_style</code>)</label>
                                    <select class="form-select form-select-sm" id="ws_nav_style" aria-describedby="websiteNavStyleDesc"></select>
                                    <div class="form-text small mt-1" id="websiteNavStyleDesc"></div>
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="nav_position">
                                    <label class="form-label small fw-semibold mb-1" for="ws_nav_position">Menyplassering (<code>nav_position</code>)</label>
                                    <select class="form-select form-select-sm" id="ws_nav_position" data-ws-field="nav_position">
                                        <option value="left">Venstre (left)</option>
                                        <option value="center">Midtstilt (center)</option>
                                        <option value="right">Høyre (right)</option>
                                        <option value="header left">I toppfelt venstre (header left)</option>
                                        <option value="header center">I toppfelt midtstilt (header center)</option>
                                        <option value="header right">I toppfelt høyre (header right)</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="socials_position">
                                    <label class="form-label small fw-semibold mb-1" for="ws_socials_position">Sosiale ikoner (<code>socials_position</code>)</label>
                                    <select class="form-select form-select-sm" id="ws_socials_position" data-ws-field="socials_position">
                                        <option value="footer">Bunnfelt (footer)</option>
                                        <option value="left">Venstre (left)</option>
                                        <option value="center">Midtstilt (center)</option>
                                        <option value="right">Høyre (right)</option>
                                        <option value="nav left">Nav venstre (nav left)</option>
                                        <option value="nav center">Nav midtstilt (nav center)</option>
                                        <option value="nav right">Nav høyre (nav right)</option>
                                        <option value="header left">Header venstre (header left)</option>
                                        <option value="header center">Header midtstilt (header center)</option>
                                        <option value="header right">Header høyre (header right)</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 col-md-3" data-ws-field-wrap="header_height">
                                    <label class="form-label small fw-semibold mb-1" for="ws_header_height">Header-høyde (<code>header_height</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_header_height" data-ws-field="header_height" placeholder="f.eks. 80px eller 0px" maxlength="32">
                                    <div class="form-text small">0px skjuler separat toppfelt.</div>
                                </div>
                                <div class="col-sm-6 col-md-3" data-ws-field-wrap="header_mode">
                                    <label class="form-label small fw-semibold mb-1" for="ws_header_mode">Header-rulling (<code>header_mode</code>)</label>
                                    <select class="form-select form-select-sm" id="ws_header_mode" data-ws-field="header_mode">
                                        <option value="dynamic">Følger dokumentet (dynamic)</option>
                                        <option value="static">Skjermfestet (static)</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 col-md-3" data-ws-field-wrap="footer_mode">
                                    <label class="form-label small fw-semibold mb-1" for="ws_footer_mode">Footer-rulling (<code>footer_mode</code>)</label>
                                    <select class="form-select form-select-sm" id="ws_footer_mode" data-ws-field="footer_mode">
                                        <option value="dynamic">Følger dokumentet (dynamic)</option>
                                        <option value="static">Skjermfestet (static)</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 col-md-3" data-ws-field-wrap="footer_layout">
                                    <label class="form-label small fw-semibold mb-1" for="ws_footer_layout">Footer-layout (<code>footer_layout</code>)</label>
                                    <select class="form-select form-select-sm" id="ws_footer_layout" data-ws-field="footer_layout">
                                        <option value="standard">Standard</option>
                                        <option value="centered">Sentrert (centered)</option>
                                        <option value="minimal">Minimal</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- 2. Identitet og merkevare -->
                        <div class="ws-section" data-ws-panel="identity" hidden>
                            <div class="row g-3">
                                <div class="col-md-6" data-ws-field-wrap="site_title">
                                    <label class="form-label small fw-semibold mb-1" for="ws_site_title">Nettstedstittel (<code>site_title</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_site_title" data-ws-field="site_title" maxlength="255">
                                    <div class="form-text small">Fallback når <code>seo_title</code> ikke er satt.</div>
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="font_family">
                                    <label class="form-label small fw-semibold mb-1" for="ws_font_family">Skrifttype (<code>font_family</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_font_family" data-ws-field="font_family" placeholder="Inter, system-ui, sans-serif" maxlength="150">
                                </div>
                                <div class="col-12" data-ws-field-wrap="site_description">
                                    <label class="form-label small fw-semibold mb-1" for="ws_site_description">Beskrivelse (<code>site_description</code>)</label>
                                    <textarea class="form-control form-control-sm" id="ws_site_description" data-ws-field="site_description" rows="2"></textarea>
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="logo_url">
                                    <label class="form-label small fw-semibold mb-1" for="ws_logo_url">Logo-URL (<code>logo_url</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_logo_url" data-ws-field="logo_url" placeholder="Tom bruker firmaets logo" maxlength="500">
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="favicon_url">
                                    <label class="form-label small fw-semibold mb-1" for="ws_favicon_url">Favicon-URL (<code>favicon_url</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_favicon_url" data-ws-field="favicon_url" placeholder="/favicon.ico eller https://…" maxlength="500">
                                </div>
                                <div class="col-sm-6 col-md-3" data-ws-field-wrap="header_layout">
                                    <label class="form-label small fw-semibold mb-1" for="ws_header_layout">Header-layout (<code>header_layout</code>)</label>
                                    <select class="form-select form-select-sm" id="ws_header_layout" data-ws-field="header_layout">
                                        <option value="standard">Standard</option>
                                        <option value="centered">Sentrert (låser logo i midten)</option>
                                        <option value="minimal">Minimal (venstre som standard)</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 col-md-3" data-ws-field-wrap="logo_position">
                                    <label class="form-label small fw-semibold mb-1" for="ws_logo_position">Logoplassering (<code>logo_position</code>)</label>
                                    <select class="form-select form-select-sm" id="ws_logo_position" data-ws-field="logo_position">
                                        <option value="left">Venstre (left)</option>
                                        <option value="center">Midtstilt (center)</option>
                                        <option value="right">Høyre (right)</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 col-md-3" data-ws-field-wrap="logo_height">
                                    <label class="form-label small fw-semibold mb-1" for="ws_logo_height">Logohøyde (<code>logo_height</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_logo_height" data-ws-field="logo_height" placeholder="f.eks. 40px" maxlength="32">
                                </div>
                                <div class="col-sm-6 col-md-3" data-ws-field-wrap="company_header_font_size">
                                    <label class="form-label small fw-semibold mb-1" for="ws_company_header_font_size">Firmanavn-størrelse</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_company_header_font_size" data-ws-field="company_header_font_size" placeholder="f.eks. 20px eller 0px" maxlength="32">
                                    <div class="form-text small">0px skjuler firmanavn, ikke logo.</div>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Farger og dimensjoner -->
                        <div class="ws-section" data-ws-panel="colors" hidden>
                            <div class="row g-3">
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="header_bg_color">
                                    <label class="form-label small fw-semibold mb-1" for="ws_header_bg_color">Header-bakgrunn (<code>header_bg_color</code>)</label>
                                    <div class="ws-color-input">
                                        <input type="color" class="form-control form-control-color form-control-sm" data-ws-color-picker="header_bg_color" value="#FFFFFF">
                                        <input type="text" class="form-control form-control-sm" id="ws_header_bg_color" data-ws-field="header_bg_color" maxlength="7">
                                    </div>
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="body_bg_color">
                                    <label class="form-label small fw-semibold mb-1" for="ws_body_bg_color">Sidebakgrunn (<code>body_bg_color</code>)</label>
                                    <div class="ws-color-input">
                                        <input type="color" class="form-control form-control-color form-control-sm" data-ws-color-picker="body_bg_color" value="#FFFFFF">
                                        <input type="text" class="form-control form-control-sm" id="ws_body_bg_color" data-ws-field="body_bg_color" maxlength="7">
                                    </div>
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="primary_color">
                                    <label class="form-label small fw-semibold mb-1" for="ws_primary_color">Primærfarge (<code>primary_color</code>)</label>
                                    <div class="ws-color-input">
                                        <input type="color" class="form-control form-control-color form-control-sm" data-ws-color-picker="primary_color" value="#3366CC">
                                        <input type="text" class="form-control form-control-sm" id="ws_primary_color" data-ws-field="primary_color" maxlength="7">
                                    </div>
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="secondary_color">
                                    <label class="form-label small fw-semibold mb-1" for="ws_secondary_color">Sekundærfarge (<code>secondary_color</code>)</label>
                                    <div class="ws-color-input">
                                        <input type="color" class="form-control form-control-color form-control-sm" data-ws-color-picker="secondary_color" value="#666666">
                                        <input type="text" class="form-control form-control-sm" id="ws_secondary_color" data-ws-field="secondary_color" maxlength="7">
                                    </div>
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="header_text_color">
                                    <label class="form-label small fw-semibold mb-1" for="ws_header_text_color">Header-tekst (<code>header_text_color</code>)</label>
                                    <div class="ws-color-input">
                                        <input type="color" class="form-control form-control-color form-control-sm" data-ws-color-picker="header_text_color" value="#111827">
                                        <input type="text" class="form-control form-control-sm" id="ws_header_text_color" data-ws-field="header_text_color" maxlength="7">
                                    </div>
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="hero_text_color">
                                    <label class="form-label small fw-semibold mb-1" for="ws_hero_text_color">Hero-tekst (<code>hero_text_color</code>)</label>
                                    <div class="ws-color-input">
                                        <input type="color" class="form-control form-control-color form-control-sm" data-ws-color-picker="hero_text_color" value="#111827">
                                        <input type="text" class="form-control form-control-sm" id="ws_hero_text_color" data-ws-field="hero_text_color" maxlength="7">
                                    </div>
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="reservation_form_bg_color">
                                    <label class="form-label small fw-semibold mb-1" for="ws_reservation_form_bg_color">Skjemabakgrunn (<code>reservation_form_bg_color</code>)</label>
                                    <div class="ws-color-input">
                                        <input type="color" class="form-control form-control-color form-control-sm" data-ws-color-picker="reservation_form_bg_color" value="#FFFFFF">
                                        <input type="text" class="form-control form-control-sm" id="ws_reservation_form_bg_color" data-ws-field="reservation_form_bg_color" maxlength="7">
                                    </div>
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="border_radius">
                                    <label class="form-label small fw-semibold mb-1" for="ws_border_radius">Hjørneradius (<code>border_radius</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_border_radius" data-ws-field="border_radius" placeholder="f.eks. 8px" maxlength="32">
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="spacing_unit">
                                    <label class="form-label small fw-semibold mb-1" for="ws_spacing_unit">Avstandsenhet (<code>spacing_unit</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_spacing_unit" data-ws-field="spacing_unit" placeholder="f.eks. 16px eller 1rem" maxlength="32">
                                </div>
                                <div class="col-sm-6 col-md-4" data-ws-field-wrap="button_style">
                                    <label class="form-label small fw-semibold mb-1" for="ws_button_style">Knappeform (<code>button_style</code>)</label>
                                    <select class="form-select form-select-sm" id="ws_button_style" data-ws-field="button_style">
                                        <option value="rounded">Avrundet (rounded)</option>
                                        <option value="square">Firkantet (square)</option>
                                        <option value="pill">Pille (pill)</option>
                                    </select>
                                </div>
                                <div class="col-md-8" data-ws-field-wrap="backdrop_image_url">
                                    <label class="form-label small fw-semibold mb-1" for="ws_backdrop_image_url">Krom-bakgrunnsbilde (<code>backdrop_image_url</code>)</label>
                                    <input type="url" class="form-control form-control-sm" id="ws_backdrop_image_url" data-ws-field="backdrop_image_url" placeholder="https://…" maxlength="500">
                                    <div class="form-text small">Kun gyldig HTTPS-URL. Brukes med headerfarget overlay på header-/bunnkrom.</div>
                                </div>
                            </div>
                        </div>

                        <!-- 4. Startinnhold og kontakt -->
                        <div class="ws-section" data-ws-panel="content" hidden>
                            <div class="row g-3">
                                <div class="col-12" data-ws-field-wrap="hero_enabled">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="ws_hero_enabled" data-ws-field="hero_enabled">
                                        <label class="form-check-label small fw-semibold" for="ws_hero_enabled">Aktiver hero-/introseksjon (<code>hero_enabled</code>)</label>
                                    </div>
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="hero_title">
                                    <label class="form-label small fw-semibold mb-1" for="ws_hero_title">Hero-tittel (<code>hero_title</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_hero_title" data-ws-field="hero_title" maxlength="255">
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="hero_image_url">
                                    <label class="form-label small fw-semibold mb-1" for="ws_hero_image_url">Hero-bilde (<code>hero_image_url</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_hero_image_url" data-ws-field="hero_image_url" placeholder="https://… eller /uploads/…" maxlength="500">
                                </div>
                                <div class="col-12" data-ws-field-wrap="hero_description">
                                    <label class="form-label small fw-semibold mb-1" for="ws_hero_description">Hero-beskrivelse (<code>hero_description</code>)</label>
                                    <textarea class="form-control form-control-sm" id="ws_hero_description" data-ws-field="hero_description" rows="2"></textarea>
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="hero_button_text">
                                    <label class="form-label small fw-semibold mb-1" for="ws_hero_button_text">Knappetekst (<code>hero_button_text</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_hero_button_text" data-ws-field="hero_button_text" maxlength="100">
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="hero_button_url">
                                    <label class="form-label small fw-semibold mb-1" for="ws_hero_button_url">Knappelenke (<code>hero_button_url</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_hero_button_url" data-ws-field="hero_button_url" placeholder="https://…, /sti eller #seksjon" maxlength="500">
                                </div>
                                <div class="col-md-4" data-ws-field-wrap="contact_email">
                                    <label class="form-label small fw-semibold mb-1" for="ws_contact_email">Kontakt-e-post (<code>contact_email</code>)</label>
                                    <input type="email" class="form-control form-control-sm" id="ws_contact_email" data-ws-field="contact_email" maxlength="255">
                                </div>
                                <div class="col-md-4" data-ws-field-wrap="contact_phone">
                                    <label class="form-label small fw-semibold mb-1" for="ws_contact_phone">Telefon (<code>contact_phone</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_contact_phone" data-ws-field="contact_phone" maxlength="50">
                                </div>
                                <div class="col-md-4" data-ws-field-wrap="contact_address">
                                    <label class="form-label small fw-semibold mb-1" for="ws_contact_address">Adresse (<code>contact_address</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_contact_address" data-ws-field="contact_address" maxlength="2000">
                                </div>
                                <div class="col-12" data-ws-field-wrap="social_media_links">
                                    <label class="form-label small fw-semibold mb-1" for="ws_social_media_links">Sosiale medier (<code>social_media_links</code>)</label>
                                    <input type="text" class="form-control form-control-sm font-monospace" id="ws_social_media_links" data-ws-field="social_media_links" placeholder="https://instagram.com/…, https://facebook.com/…">
                                    <div class="form-text small">Kommadelt liste med gyldige HTTP(S)-lenker.</div>
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="footer_text">
                                    <label class="form-label small fw-semibold mb-1" for="ws_footer_text">Bunntekst (<code>footer_text</code>)</label>
                                    <textarea class="form-control form-control-sm" id="ws_footer_text" data-ws-field="footer_text" rows="2"></textarea>
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="footer_links">
                                    <label class="form-label small fw-semibold mb-1" for="ws_footer_links">Bunnlenker (<code>footer_links</code>)</label>
                                    <textarea class="form-control form-control-sm font-monospace" id="ws_footer_links" data-ws-field="footer_links" rows="2"></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- 5. Startside, drift og analyse -->
                        <div class="ws-section" data-ws-panel="ops" hidden>
                            <div class="row g-3">
                                <div class="col-12 d-flex flex-wrap gap-4">
                                    <div class="form-check form-switch" data-ws-field-wrap="is_active">
                                        <input class="form-check-input" type="checkbox" id="ws_is_active" data-ws-field="is_active">
                                        <label class="form-check-label small fw-semibold" for="ws_is_active">Nettsted aktivt (<code>is_active</code>)</label>
                                    </div>
                                    <div class="form-check form-switch" data-ws-field-wrap="maintenance_mode">
                                        <input class="form-check-input" type="checkbox" id="ws_maintenance_mode" data-ws-field="maintenance_mode">
                                        <label class="form-check-label small fw-semibold" for="ws_maintenance_mode">Vedlikeholdsmodus (<code>maintenance_mode</code>)</label>
                                    </div>
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="homepage_module">
                                    <label class="form-label small fw-semibold mb-1" for="ws_homepage_module">Startsidemodul (<code>homepage_module</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_homepage_module" data-ws-field="homepage_module" placeholder="Tom = Hjem; hendelser/utleie/reservasjon/medlemskap → Tjenester" maxlength="100">
                                </div>
                                <div class="col-md-6" data-ws-field-wrap="google_analytics_id">
                                    <label class="form-label small fw-semibold mb-1" for="ws_google_analytics_id">Google Analytics-ID (<code>google_analytics_id</code>)</label>
                                    <input type="text" class="form-control form-control-sm" id="ws_google_analytics_id" data-ws-field="google_analytics_id" placeholder="G-XXXXXXXXXX" maxlength="100">
                                </div>
                                <div class="col-12" data-ws-field-wrap="maintenance_message">
                                    <label class="form-label small fw-semibold mb-1" for="ws_maintenance_message">Vedlikeholdsmelding (<code>maintenance_message</code>)</label>
                                    <textarea class="form-control form-control-sm" id="ws_maintenance_message" data-ws-field="maintenance_message" rows="2"></textarea>
                                </div>
                            </div>
                            <div id="websiteExtraFieldsWrap" class="mt-3 pt-3 border-top" hidden>
                                <h4 class="h6 mb-2">Øvrige kolonner i <code>tenant_website_general</code></h4>
                                <div class="row g-2" id="websiteExtraFieldsGrid"></div>
                            </div>
                        </div>
                    </form>
                </section>
            </div>
            <div class="tab-pane fade" id="subscription">
                <section class="content-section">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                        <div>
                            <h3 class="section-title mb-1"><i class="bi bi-receipt-cutoff me-2"></i>Abonnementsvilkår</h3>
                            <p class="text-muted small mb-0">Avtalte kostnader og neste forfallsdato. Denne visningen informerer – den utløser ikke betaling.</p>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span id="subscriptionEditCountdown" class="small text-muted" aria-live="polite"></span>
                            <button type="button" class="btn btn-outline-primary btn-sm" id="subscriptionDueUnlock" disabled>Endre forfallsdato</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="subscriptionDueCancel" hidden>Avbryt</button>
                        </div>
                    </div>
                    <div id="subscriptionStatus" role="status" aria-live="polite"><div class="portal-skeleton" aria-label="Laster abonnement"></div></div>
                    <div id="subscriptionDetails" hidden>
                        <div class="row g-3 mb-4">
                            <div class="col-sm-6 col-lg-3"><div class="portal-panel h-100"><div class="small text-muted">Historisk avtalegrunnlag, brutto</div><div class="fs-5 fw-semibold mt-1" id="subscriptionGross">—</div></div></div>
                            <div class="col-sm-6 col-lg-3"><div class="portal-panel h-100"><div class="small text-muted">Rabatt</div><div class="fs-5 fw-semibold mt-1" id="subscriptionDiscount">—</div><div class="small text-muted" id="subscriptionDiscountAmount"></div></div></div>
                            <div class="col-sm-6 col-lg-3"><div class="portal-panel h-100"><div class="small text-muted">Avtalt månedspris, netto</div><div class="fs-5 fw-semibold mt-1" id="subscriptionNet">—</div></div></div>
                            <div class="col-sm-6 col-lg-3"><div class="portal-panel h-100"><div class="small text-muted">Betalingssyklus</div><div class="fs-5 fw-semibold mt-1" id="subscriptionCycle">—</div></div></div>
                        </div>
                        <section class="portal-panel mb-4" aria-labelledby="subscriptionCatalogTitle">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <h4 class="h6" id="subscriptionCatalogTitle">Valgte moduler og gjeldende katalogpriser</h4>
                                <span class="small">Maks. SuperUsers: <strong id="subscriptionMaxUsers">—</strong></span>
                            </div>
                            <p class="small text-muted">Prisene under er dagens katalogpriser. De endrer ikke avtalt månedspris før et nytt oppsett bekreftes og lagres.</p>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <caption class="visually-hidden">Modulene i bedriftens features og deres gjeldende måneds- og etableringspriser.</caption>
                                    <thead><tr><th scope="col">Modul</th><th scope="col">Per måned</th><th scope="col">Etablering</th></tr></thead>
                                    <tbody id="subscriptionModules"></tbody>
                                </table>
                            </div>
                            <div id="subscriptionCatalogWarnings" role="status"></div>
                            <dl class="row small mb-0">
                                <dt class="col-sm-7">Katalogestimat per måned, brutto</dt><dd class="col-sm-5" id="subscriptionCatalogGross">—</dd>
                                <dt class="col-sm-7">Månedsrabatt på katalogestimat</dt><dd class="col-sm-5" id="subscriptionCatalogDiscount">—</dd>
                                <dt class="col-sm-7">Katalogestimat per måned, netto</dt><dd class="col-sm-5 fw-semibold" id="subscriptionCatalogNet">—</dd>
                                <dt class="col-sm-7">Etableringsverdi for hele utvalget, brutto</dt><dd class="col-sm-5" id="subscriptionCatalogSetup">—</dd>
                                <dt class="col-sm-7">Etableringsrabatt på katalogestimat</dt><dd class="col-sm-5" id="subscriptionCatalogSetupDiscount">—</dd>
                                <dt class="col-sm-7">Etableringsverdi for hele utvalget, netto</dt><dd class="col-sm-5" id="subscriptionCatalogSetupNet">—</dd>
                            </dl>
                            <p class="small text-muted mb-0">Etableringsverdien er ikke et nytt betalingskrav. Ved endring beregnes ny etablering bare for moduler som legges til.</p>
                        </section>
                        <div class="portal-panel">
                            <h4 class="h6 mb-3">Avtaledatoer</h4>
                            <dl class="row mb-0">
                                <dt class="col-sm-4">Abonnementsstart</dt><dd class="col-sm-8" id="subscriptionStart">Ikke oppgitt</dd>
                                <dt class="col-sm-4">Neste forfall</dt><dd class="col-sm-8 mb-0">
                                    <span id="subscriptionDueDisplay">Ikke oppgitt</span>
                                    <span id="subscriptionDueCountdown" class="ms-2 small text-muted"></span>
                                    <form id="subscriptionDueForm" class="d-flex flex-wrap gap-2 mt-3" hidden>
                                        <label for="subscriptionDueDate" class="visually-hidden">Ny forfallsdato</label>
                                        <input type="date" id="subscriptionDueDate" class="form-control form-control-sm" style="max-width: 220px" disabled>
                                        <button type="submit" class="btn btn-primary-custom btn-sm" id="subscriptionDueSave" disabled>Lagre forfallsdato</button>
                                    </form>
                                </dd>
                            </dl>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        </div>
        <aside class="portal-panel staff-panel">
            <div class="portal-panel-title"><h3>Ansatte og brukerkontoer</h3><button type="button" class="btn btn-primary-custom btn-sm" onclick="showCreateStaff()">Ny ansatt</button></div>
            <button class="btn btn-outline-primary btn-sm mb-3" type="button" id="importBrregStaffButton"><i class="bi bi-cloud-download me-1" aria-hidden="true"></i> Importer fra Brønnøysund</button>
            <div id="staffLoadStatus" role="status"></div>
            <div id="staffList"><div class="portal-skeleton" aria-label="Laster ansatte"></div></div>
            <div class="legacy-accounts">
                <h4>Administratorer uten koblet ansatt</h4>
                <p class="small text-muted">Eldre og foreldreløse kontoer. Sletting her fjerner bare brukerkontoen.</p>
                <div id="adminLoadStatus" role="status"></div>
                <div id="adminsList"><div class="portal-skeleton" aria-label="Laster kontoer"></div></div>
            </div>
        </aside>
        </div>
    </div>

    <!-- Create Admin Modal -->
    <div class="modal fade" id="createAdminModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Opprett SuperUser for ansatt</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="createAdminForm">
                        <div class="mb-3">
                            <label class="form-label">Brukernavn *</label>
                            <input type="text" class="form-control" name="username" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Passord *</label>
                            <input type="password" class="form-control" name="password" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Koblet ansatt *</label>
                            <select class="form-select" name="tenant_staff_id" id="admin_staff_select" required disabled>
                                <option value="">Velg en ansatt fra listen</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">E-post *</label>
                            <input type="email" class="form-control" name="email" id="admin_email" required>
                            <div class="form-text" id="admin_email_help">Skriv inn e-post for innloggingskontoen.</div>
                        </div>
                    </form>
                    <div id="createAccountStatus" role="status" class="mt-3"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                    <button type="button" class="btn btn-primary-custom" id="createAccountButton" onclick="createAdmin()">Opprett</button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Create Staff Modal -->
    <div class="modal fade" id="createStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="staffModalTitle">Opprett ansatt</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="createStaffForm">
                        <input type="hidden" name="staff_id" id="staffId">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Fornavn *</label>
                                <input type="text" class="form-control" name="first_name" maxlength="255" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Etternavn *</label>
                                <input type="text" class="form-control" name="last_name" maxlength="255" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">E-post</label>
                            <input type="email" class="form-control" name="email" id="staffEmail" maxlength="255">
                            <div class="form-text d-none" id="staffEmailAccountNote">E-post kan ikke endres her fordi den også brukes av ansattens admin-konto. Admin-kontoen endres ikke når du redigerer ansatte.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Telefon</label>
                            <input type="text" class="form-control" name="phone" maxlength="50">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Stilling</label>
                            <input type="text" class="form-control" name="job_title" maxlength="100">
                        </div>
                    </form>
                    <div id="staffFormStatus" class="alert d-none mt-3 mb-0" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                    <button type="button" class="btn btn-primary-custom" id="saveStaffButton" onclick="saveStaff()">Opprett</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Brønnøysund staff import review -->
    <div class="modal fade" id="brregStaffImportModal" tabindex="-1" aria-labelledby="brregStaffImportTitle" aria-describedby="brregStaffImportIntro" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="brregStaffImportTitle">Importer rolleinnehavere</h5>
                        <p class="mb-0 small text-white-50" id="brregStaffImportOrgNumber"></p>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Lukk"></button>
                </div>
                <div class="modal-body">
                    <p id="brregStaffImportIntro" class="text-muted">
                        Dette er registrerte rolleinnehavere fra Brønnøysundregistrene, ikke en fullstendig ansattliste.
                        Import oppretter kun ansattoppføringer – ingen kontoer. Personlige kontaktopplysninger som ikke er tilgjengelige, vises tomme.
                    </p>
                    <div id="brregStaffImportStatus" class="mb-3" role="status" aria-live="polite"></div>
                    <div id="brregStaffImportCandidates" aria-label="Gjennomgang av rolleinnehavere"></div>
                    <div id="brregStaffImportResult" class="mt-3" role="status" aria-live="polite"></div>
                </div>
                <div class="modal-footer flex-wrap justify-content-between">
                    <button type="button" class="btn btn-outline-secondary me-auto" id="brregStaffRetryButton">
                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Hent forhåndsvisning på nytt
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Lukk</button>
                    <button type="button" class="btn btn-primary-custom" id="brregStaffConfirmButton" disabled>
                        <span class="brreg-confirm-label">Importer valgte</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Admin Modules Modal -->
    <div class="modal fade" id="adminModulesModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tildel moduler</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="selected_admin_id">
                    <div id="adminModulesCheckboxes"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                    <button type="button" class="btn btn-primary-custom" id="saveAdminModulesButton" onclick="saveAdminModules()">Lagre</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Data Cleanup Confirmation Modal -->
    <div class="modal fade" id="cleanupConfirmModal" tabindex="-1" aria-labelledby="cleanupConfirmTitle" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cleanupConfirmTitle"><i class="bi bi-exclamation-triangle me-2"></i>Bekreft permanent sletting</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Lukk"></button>
                </div>
                <div class="modal-body">
                    <p id="cleanupConfirmSummary" class="mb-2 fw-semibold"></p>
                    <p id="cleanupConfirmDetails" class="small text-muted mb-0"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                    <button type="button" class="btn btn-danger" id="cleanupConfirmSubmitBtn">Bekreft sletting</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="/saas_portal/assets/portal-workspace.js"></script>
    <script src="/saas_portal/assets/company-workspace.js"></script>
    <script>
        const companyId = <?= json_encode((string)$company_id, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const portalCsrf = <?= json_encode($_SESSION['portal_csrf'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const companyLogoUrl = <?= json_encode($company['logo_url'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const brregStaffCsrf = <?= json_encode($_SESSION['brreg_staff_csrf'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        
        function loadAdmins() {
            return portalRefreshAdmins();
        }
        
        let availableAdminStaff = {};

        function syncAdminEmailField() {
            const select = document.getElementById('admin_staff_select');
            const emailInput = document.getElementById('admin_email');
            const helpText = document.getElementById('admin_email_help');
            const staff = availableAdminStaff[select.value];

            if (staff) {
                emailInput.value = staff.email || '';
                emailInput.readOnly = true;
                helpText.textContent = staff.email
                    ? 'E-post hentes fra den valgte ansatte.'
                    : 'Valgt ansatt mangler e-post. Legg inn e-post på den ansatte før konto opprettes.';
            } else {
                emailInput.readOnly = false;
                helpText.textContent = 'Skriv inn e-post for innloggingskontoen.';
            }
        }

        function loadStaff() {
            // Replaces the old onclick="showEditStaff(...)" markup with safe DOM listeners.
            return portalRefreshStaff();
        }
        
        function showCreateAdmin(staffId) {
            const staff = availableAdminStaff[staffId];
            if (!staff || staff.has_account == 1) return;
            document.getElementById('createAdminForm').reset();
            const select = document.getElementById('admin_staff_select');
            select.replaceChildren(new Option(`${staff.first_name || ''} ${staff.last_name || ''}`, String(staff.id)));
            select.value = String(staff.id);
            select.disabled = true;
            portalLinkedAccountStaffId = String(staff.id);
            document.getElementById('createAccountStatus').replaceChildren();
            syncAdminEmailField();
            new bootstrap.Modal(document.getElementById('createAdminModal')).show();
        }
        
        function showCreateStaff() {
            if (document.getElementById('saveStaffButton').disabled) return;
            const form = document.getElementById('createStaffForm');
            form.reset();
            document.getElementById('staffId').value = '';
            document.getElementById('staffModalTitle').textContent = 'Opprett ansatt';
            document.getElementById('saveStaffButton').textContent = 'Opprett';
            document.getElementById('staffEmail').readOnly = false;
            document.getElementById('staffEmailAccountNote').classList.add('d-none');
            clearStaffFormStatus();
            new bootstrap.Modal(document.getElementById('createStaffModal')).show();
        }

        function clearStaffFormStatus() {
            const status = document.getElementById('staffFormStatus');
            status.textContent = '';
            status.className = 'alert d-none mt-3 mb-0';
        }

        function showEditStaff(id) {
            if (document.getElementById('saveStaffButton').disabled) return;
            const staff = availableAdminStaff[id];
            if (!staff) {
                alert('Fant ikke den ansatte. Oppdater listen og prøv igjen.');
                return;
            }
            const form = document.getElementById('createStaffForm');
            form.elements.first_name.value = staff.first_name || '';
            form.elements.last_name.value = staff.last_name || '';
            form.elements.email.value = staff.email || '';
            form.elements.phone.value = staff.phone || '';
            form.elements.job_title.value = staff.job_title || '';
            document.getElementById('staffId').value = staff.id;
            document.getElementById('staffModalTitle').textContent = 'Rediger ansatt';
            document.getElementById('saveStaffButton').textContent = 'Lagre endringer';
            document.getElementById('staffEmail').readOnly = staff.has_account == 1;
            document.getElementById('staffEmailAccountNote').classList.toggle('d-none', staff.has_account != 1);
            clearStaffFormStatus();
            new bootstrap.Modal(document.getElementById('createStaffModal')).show();
        }
        
        function createAdmin() {
            const form = document.getElementById('createAdminForm');
            const staff = availableAdminStaff[portalLinkedAccountStaffId];
            if (!staff || staff.has_account == 1 || !staff.email || document.getElementById('admin_staff_select').value !== String(staff.id)) {
                portalFailure('createAccountStatus', 'Velg en ansatt uten konto med gyldig e-post. Kontoen må være koblet til denne ansatte.');
                return;
            }
            const button = document.getElementById('createAccountButton');
            if (button.disabled) return;
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            const formData = new FormData(form);
            formData.append('company_id', companyId);
            formData.set('tenant_staff_id', String(staff.id));
            formData.set('email', staff.email);
            formData.set('csrf_token', portalCsrf);
            button.disabled = true;
            
            fetch('/saas_portal/api/create_admin.php', {method: 'POST', body: formData})
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('createAdminModal')).hide();
                    form.reset();
                    syncAdminEmailField();
                    loadAdmins();
                    loadStaff();
                    alert('Admin opprettet');
                } else {
                    portalFailure('createAccountStatus', data.message || 'Kunne ikke opprette konto.');
                }
            }).catch(error => portalFailure('createAccountStatus', error.message))
            .finally(() => { button.disabled = false; });
        }

        document.getElementById('admin_staff_select').addEventListener('change', syncAdminEmailField);
        
        async function saveStaff() {
            const button = document.getElementById('saveStaffButton');
            if (button.disabled) return;
            const form = document.getElementById('createStaffForm');
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            const staffId = document.getElementById('staffId').value;
            const status = document.getElementById('staffFormStatus');
            const creating = !staffId;
            button.disabled = true;
            status.className = 'alert alert-info mt-3 mb-0';
            status.textContent = creating ? 'Oppretter ansatt…' : 'Lagrer endringer…';

            try {
                if (!creating) {
                    const formData = new FormData(form);
                    const response = await fetch('/saas_portal/api/update_staff.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                        body: JSON.stringify({
                            company_id: companyId,
                            staff_id: staffId,
                            csrf_token: brregStaffCsrf,
                            first_name: formData.get('first_name'),
                            last_name: formData.get('last_name'),
                            email: formData.get('email'),
                            phone: formData.get('phone'),
                            job_title: formData.get('job_title')
                        })
                    });
                    const data = await response.json();
                    if (!response.ok || !data.success) {
                        throw new Error(data.message || 'Kunne ikke lagre endringene.');
                    }
                    bootstrap.Modal.getInstance(document.getElementById('createStaffModal')).hide();
                    loadStaff();
                    loadAdmins();
                    alert('Endringene er lagret');
                    return;
                }

                const formData = new FormData(form);
                formData.append('company_id', companyId);
            
                const response = await fetch('/saas_portal/api/create_staff.php', {method: 'POST', body: formData});
                const data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(data.message || 'Kunne ikke opprette den ansatte.');
                }
                bootstrap.Modal.getInstance(document.getElementById('createStaffModal')).hide();
                form.reset();
                loadStaff();
                alert('Ansatt opprettet');
            } catch (error) {
                status.className = 'alert alert-danger mt-3 mb-0';
                status.textContent = error.message || 'Kunne ikke lagre ansattopplysningene.';
            } finally {
                button.disabled = false;
            }
        }
        
        function manageAdminModules(adminId, username) {
            document.getElementById('selected_admin_id').value = adminId;
            document.querySelector('#adminModulesModal .modal-title').textContent = `Moduler for ${username}`;
            const container = document.getElementById('adminModulesCheckboxes');
            container.replaceChildren();
            portalText(container, 'div', '', 'portal-skeleton');
            const saveButton = document.getElementById('saveAdminModulesButton');
            saveButton.disabled = true;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('adminModulesModal')).show();
            portalRequest(`/saas_portal/api/get_admin_modules.php?admin_id=${encodeURIComponent(adminId)}&company_id=${encodeURIComponent(companyId)}`)
            .then(data => {
                if (document.getElementById('selected_admin_id').value !== String(adminId)) return;
                container.replaceChildren();
                (data.modules || []).forEach(m => {
                    const label = portalText(container, 'label', '', 'form-check module-checkbox d-block');
                    const input = document.createElement('input');
                    input.type = 'checkbox';
                    input.value = String(m.id);
                    input.checked = m.has_access == 1;
                    input.className = 'form-check-input';
                    label.appendChild(input);
                    portalText(label, 'span', m.name, 'form-check-label');
                });
                if (!data.modules || !data.modules.length) portalText(container, 'p', 'Ingen moduler tilgjengelig for bedriften.', 'text-muted');
                saveButton.disabled = false;
            }).catch(error => portalFailure('adminModulesCheckboxes', error.message, () => manageAdminModules(adminId, username)));
        }
        
        function saveAdminModules() {
            const adminId = document.getElementById('selected_admin_id').value;
            const checkboxes = document.querySelectorAll('#adminModulesCheckboxes input[type="checkbox"]');
            const moduleIds = Array.from(checkboxes)
                .filter(cb => cb.checked)
                .map(cb => cb.value);
            const button = document.getElementById('saveAdminModulesButton');
            if (button.disabled) return;
            button.disabled = true;
            
            fetch('/saas_portal/api/update_admin_modules.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({admin_id: adminId, module_ids: moduleIds, csrf_token: portalCsrf})
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('adminModulesModal')).hide();
                    alert('Moduler oppdatert');
                    loadAdmins();
                } else {
                    alert('Feil: ' + data.message);
                }
            })
            .catch(err => {
                console.error('Save admin modules error:', err);
                alert('Feil ved lagring av moduler');
            }).finally(() => { button.disabled = false; });
        }
        
        function deleteAdmin(id) {
            if (!confirm('Slett denne BRUKERKONTOEN? Den ansatte beholdes.')) return;
            fetch('/saas_portal/api/delete_admin.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({admin_id: id, csrf_token: portalCsrf})
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    loadAdmins();
                    loadStaff();
                    alert('Admin slettet');
                } else {
                    alert('Feil: ' + data.message);
                }
            }).catch(error => alert('Kunne ikke slette brukerkonto: ' + error.message));
        }
        
        function deleteStaff(id) {
            if (!confirm('Slett denne ansatte?')) return;
            fetch('/saas_portal/api/delete_staff.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({staff_id: id, csrf_token: brregStaffCsrf})
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    loadStaff();
                    loadAdmins();
                    alert('Ansatt slettet');
                } else {
                    alert('Feil: ' + data.message);
                }
            }).catch(error => alert('Kunne ikke slette ansatt: ' + error.message));
        }
        
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // DNS-administrasjon funksjoner
        function loadDNSInfo() {
            fetch(`/saas_portal/api/get_subdomain_info.php?company_id=${companyId}`)
            .then(r => r.json())
            .then(data => {
                const statusEl = document.getElementById('dnsStatus');
                const infoEl = document.getElementById('dnsInfo');
                const createBtn = document.getElementById('createSubdomainBtn');
                const deleteBtn = document.getElementById('deleteSubdomainBtn');
                
                if (data.success) {
                    if (data.subdomain_exists) {
                        statusEl.innerHTML = '<span class="badge bg-success">Aktiv</span>';
                        createBtn.disabled = true;
                        deleteBtn.disabled = false;
                        
                        infoEl.innerHTML = `
                            <table class="table table-sm">
                                <tr><th>Subdomain:</th><td>${escapeHtml(data.subdomain)}.salesman.no</td></tr>
                                <tr><th>DNS Record ID:</th><td>${escapeHtml(data.record_id || 'N/A')}</td></tr>
                                <tr><th>IP-adresse:</th><td>${escapeHtml(data.ip_address || 'N/A')}</td></tr>
                                <tr><th>TTL:</th><td>${escapeHtml(data.ttl || 'N/A')}</td></tr>
                                <tr><th>DNS opprettet:</th><td>${escapeHtml(data.dns_created || 'Ukjent')}</td></tr>
                                <tr><th>Siste sjekk:</th><td>${escapeHtml(data.last_check || 'Aldri')}</td></tr>
                            </table>
                        `;
                    } else {
                        statusEl.innerHTML = '<span class="badge bg-warning">Ikke opprettet</span>';
                        createBtn.disabled = false;
                        deleteBtn.disabled = true;
                        
                        infoEl.innerHTML = '<p class="text-muted">Subdomain er ikke opprettet ennå. Klikk "Opprett subdomain" for å opprette DNS-record.</p>';
                    }
                } else {
                    statusEl.innerHTML = '<span class="badge bg-danger">Feil</span>';
                    portalFailure('dnsInfo', data.message || 'Kunne ikke hente DNS-informasjon.', loadDNSInfo);
                }
            })
            .catch(err => {
                console.error('DNS info error:', err);
                document.getElementById('dnsStatus').innerHTML = '<span class="badge bg-danger">Feil</span>';
                portalFailure('dnsInfo', 'Kunne ikke laste DNS-informasjon.', loadDNSInfo);
            });
        }
        
        function createSubdomain() {
            const btn = document.getElementById('createSubdomainBtn');
            const msgEl = document.getElementById('dnsMessage');
            
            if (!confirm('Er du sikker på at du vil opprette subdomain for dette firmaet?')) {
                return;
            }
            
            btn.disabled = true;
            btn.textContent = 'Oppretter…';
            msgEl.innerHTML = '';
            
            fetch('/saas_portal/api/create_subdomain.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({company_id: companyId})
            })
            .then(r => r.json())
            .then(data => {
                btn.innerHTML = '<i class="bi bi-plus-circle"></i> Opprett subdomain';
                
                if (data.success) {
                    msgEl.innerHTML = '<div class="alert alert-success"><i class="bi bi-check-circle"></i> Subdomain opprettet!</div>';
                    setTimeout(() => {
                        msgEl.innerHTML = '';
                        loadDNSInfo();
                    }, 2000);
                } else {
                    msgEl.innerHTML = `<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> Feil: ${escapeHtml(data.message)}</div>`;
                    btn.disabled = false;
                }
            })
            .catch(err => {
                console.error('Create subdomain error:', err);
                msgEl.innerHTML = '<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> Feil ved oppretting av subdomain</div>';
                btn.innerHTML = '<i class="bi bi-plus-circle"></i> Opprett subdomain';
                btn.disabled = false;
            });
        }
        
        function deleteSubdomain() {
            const btn = document.getElementById('deleteSubdomainBtn');
            const msgEl = document.getElementById('dnsMessage');
            
            if (!confirm('Er du sikker på at du vil slette subdomenet? Dette kan ikke angres!')) {
                return;
            }
            
            btn.disabled = true;
            btn.textContent = 'Sletter…';
            msgEl.innerHTML = '';
            
            fetch('/saas_portal/api/delete_subdomain.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({company_id: companyId})
            })
            .then(r => r.json())
            .then(data => {
                btn.innerHTML = '<i class="bi bi-trash"></i> Slett subdomain';
                
                if (data.success) {
                    msgEl.innerHTML = '<div class="alert alert-success"><i class="bi bi-check-circle"></i> Subdomain slettet!</div>';
                    setTimeout(() => {
                        msgEl.innerHTML = '';
                        loadDNSInfo();
                    }, 2000);
                } else {
                    msgEl.innerHTML = `<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> Feil: ${escapeHtml(data.message)}</div>`;
                    btn.disabled = false;
                }
            })
            .catch(err => {
                console.error('Delete subdomain error:', err);
                msgEl.innerHTML = '<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> Feil ved sletting av subdomain</div>';
                btn.innerHTML = '<i class="bi bi-trash"></i> Slett subdomain';
                btn.disabled = false;
            });
        }
        
        // Laste DNS-informasjon når fanen åpnes
        document.getElementById('dns-tab').addEventListener('shown.bs.tab', function () {
            loadDNSInfo();
        });
        
        // Firmadata-skjema
        document.getElementById('companyDataForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const password = formData.get('admin_password');
            const passwordConfirm = formData.get('admin_password_confirm');
            
            // Valider passord hvis det er oppgitt
            if (password && password.length > 0) {
                if (password.length < 6) {
                    document.getElementById('companyDataMessage').innerHTML = 
                        '<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> Passordet må være minst 6 tegn</div>';
                    return;
                }
                
                if (password !== passwordConfirm) {
                    document.getElementById('companyDataMessage').innerHTML = 
                        '<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> Passordene stemmer ikke overens</div>';
                    return;
                }
            }
            
            const data = {
                company_id: companyId,
                name: formData.get('name'),
                subdomain: formData.get('subdomain'),
                legal_name: formData.get('legal_name'),
                org_number: formData.get('org_number'),
                industry: formData.get('industry'),
                about_us: formData.get('about_us'),
                contact_email: formData.get('contact_email'),
                contact_phone: formData.get('contact_phone'),
                website: formData.get('website'),
                logo_url: formData.get('logo_url'),
                address_street: formData.get('address_street'),
                address_zip: formData.get('address_zip'),
                address_city: formData.get('address_city'),
                address_country: formData.get('address_country'),
                admin_password: password
            };
            
            fetch('/saas_portal/api/update_company_data.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(data)
            })
            .then(r => r.json())
            .then(data => {
                const msgEl = document.getElementById('companyDataMessage');
                if (data.success) {
                    msgEl.innerHTML = '<div class="alert alert-success"><i class="bi bi-check-circle"></i> Firmadata lagret!</div>';
                    
                    // Tøm passord-feltene
                    document.getElementById('admin_password').value = '';
                    document.getElementById('admin_password_confirm').value = '';
                    
                    setTimeout(() => {
                        msgEl.innerHTML = '';
                        location.reload(); // Oppdater siden for å vise nye data
                    }, 1500);
                } else {
                    msgEl.innerHTML = `<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> Feil: ${escapeHtml(data.message)}</div>`;
                }
            })
            .catch(err => {
                console.error('Update company data error:', err);
                document.getElementById('companyDataMessage').innerHTML = 
                    '<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> Feil ved lagring</div>';
            });
        });
        
        // Initial loading is coordinated by company-workspace.js.
    </script>
    <script src="/saas_portal/assets/company-email.js"></script>
    <script src="/saas_portal/assets/subscription-catalog.js"></script>
    <script src="/saas_portal/assets/company-billing.js"></script>
    <script src="/saas_portal/assets/company-data-cleanup.js"></script>
    <script src="/saas_portal/assets/company-website.js?v=<?= @filemtime(__DIR__ . '/../assets/company-website.js') ?: 1 ?>"></script>
    <script src="/saas_portal/assets/brreg-staff-import.js"></script>
</body>
</html>
