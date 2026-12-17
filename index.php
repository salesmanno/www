<?php
// Also handle a project mounted at the legacy hyphenated portal URL.
$entryPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($entryPath === '/saas-portal/' || $entryPath === '/saas-portal') {
    header('Location: /saas_portal/login.php', true, 302);
    exit;
}
// Subdomain detection og routing
$host = $_SERVER['HTTP_HOST'] ?? '';

// Sjekk om dette er et subdomain (ikke www, api, eller saas_portal)
if (preg_match('/^([^.]+)\.salesman\.no$/', $host, $matches)) {
    $subdomain = $matches[1];

    // Route subdomain til customer-side (unntatt spesielle subdomain)
    if ($subdomain !== 'www' && $subdomain !== 'api' && $subdomain !== 'saas_portal') {
        require_once __DIR__ . '/customer/index.php';
        exit;
    }
}

// Serve the main landing page for www.salesman.no eller salesman.no with server-rendered subdomain offers
$html = @file_get_contents(__DIR__ . '/index.html');
if ($html === false) {
    http_response_code(500);
    exit;
}

$offers = [];
$cacheFile = rtrim(sys_get_temp_dir(), '/\\') . '/salesman_public_offers_v1.json';
if (is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < 120) {
    $cached = json_decode((string)@file_get_contents($cacheFile), true);
    if (is_array($cached) && isset($cached['offers']) && is_array($cached['offers'])) {
        $offers = $cached['offers'];
    }
} else {
    try {
        require_once __DIR__ . '/config/database.php';
        require_once __DIR__ . '/includes/PublicSubdomainOffers.php';
        $payload = (new PublicSubdomainOffers(getDBConnection()))->listPublicOffers();
        $offers = $payload['offers'];
        @file_put_contents($cacheFile, json_encode(['offers' => $offers], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    } catch (Throwable $e) {
        error_log('Landing page offers lookup failed: ' . get_class($e));
        $offers = [];
    }
}

if (!empty($offers)) {
    $cardsHtml = '';
    foreach ($offers as $offer) {
        $url = htmlspecialchars((string)($offer['url'] ?? ''), ENT_QUOTES, 'UTF-8');
        $type = preg_replace('/[^a-z]/', '', (string)($offer['type'] ?? 'event'));
        $typeLabel = htmlspecialchars((string)($offer['type_label'] ?? ''), ENT_QUOTES, 'UTF-8');
        $companyName = htmlspecialchars((string)($offer['company_name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $subdomain = htmlspecialchars((string)($offer['subdomain'] ?? ''), ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars((string)($offer['title'] ?? ''), ENT_QUOTES, 'UTF-8');
        $meta = htmlspecialchars((string)($offer['meta'] ?? ''), ENT_QUOTES, 'UTF-8');
        $summary = htmlspecialchars((string)($offer['summary'] ?? ''), ENT_QUOTES, 'UTF-8');
        $imgUrl = is_string($offer['image_url'] ?? null) && preg_match('#^https://#i', $offer['image_url'])
            ? htmlspecialchars($offer['image_url'], ENT_QUOTES, 'UTF-8')
            : '';

        $cardsHtml .= '<a class="offer-card" href="' . $url . '" data-offer-type="' . $type . '" aria-label="' . $title . ' hos ' . $companyName . '">';
        if ($imgUrl !== '') {
            $cardsHtml .= '<div class="offer-media"><img src="' . $imgUrl . '" alt="' . $title . '" loading="lazy" decoding="async" onerror="this.parentElement.remove()"></div>';
        }
        $cardsHtml .= '<div class="offer-body">';
        $cardsHtml .= '<div class="offer-top"><span class="offer-badge offer-badge-' . $type . '">' . $typeLabel . '</span><span class="offer-company">' . $companyName . '</span></div>';
        $cardsHtml .= '<h3 class="offer-title">' . $title . '</h3>';
        if ($meta !== '') {
            $cardsHtml .= '<p class="offer-meta">' . $meta . '</p>';
        }
        if ($summary !== '') {
            $cardsHtml .= '<p class="offer-summary">' . $summary . '</p>';
        }
        $cardsHtml .= '<div class="offer-foot"><span class="offer-host">' . $subdomain . '.salesman.no</span><span class="offer-cta">Gå til tilbud →</span></div>';
        $cardsHtml .= '</div></a>';
    }

    $seedJson = str_replace('</', '<\/', (string)json_encode($offers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $html = str_replace(
        '<p id="publicOffersStatus" class="offers-status">Laster aktuelle tilbud…</p>' . "\n" . '                <div id="publicOffersGrid" class="offers-grid"></div>',
        '<p id="publicOffersStatus" class="offers-status" hidden></p>' . "\n" . '                <div id="publicOffersGrid" class="offers-grid">' . $cardsHtml . '</div>' . "\n" . '                <script id="publicOffersSeed" type="application/json">' . $seedJson . '</script>',
        $html
    );
}

echo $html;
