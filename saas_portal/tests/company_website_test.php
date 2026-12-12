<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/PortalCompanyWebsiteService.php';

$passed = 0;
function websiteExpect(bool $condition, string $message): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
}

function websiteExpectThrows(callable $fn, string $exceptionClass, string $label): void
{
    global $passed;
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $exceptionClass) {
            $passed++;
            return;
        }
        throw new RuntimeException("FAIL ({$label}): expected {$exceptionClass}, got " . get_class($e) . ': ' . $e->getMessage());
    }
    throw new RuntimeException("FAIL ({$label}): expected {$exceptionClass} to be thrown.");
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "SKIP: PDO SQLite is unavailable.\n");
    exit(0);
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE tenant_companies (id TEXT PRIMARY KEY, name TEXT, subdomain TEXT, logo_url TEXT)');
$db->exec('CREATE TABLE tenant_website_general (
    id TEXT PRIMARY KEY,
    company_id TEXT UNIQUE,
    site_title TEXT,
    site_description TEXT,
    logo_url TEXT,
    primary_color TEXT,
    secondary_color TEXT,
    header_bg_color TEXT,
    nav_bg_color TEXT,
    body_bg_color TEXT,
    font_family TEXT,
    header_layout TEXT,
    footer_layout TEXT,
    header_bg_image TEXT,
    navigation_style TEXT,
    header_bg_alpha REAL,
    nav_bg_alpha REAL,
    nav_style TEXT,
    hero_enabled INTEGER,
    hero_title TEXT,
    hero_description TEXT,
    hero_button_text TEXT,
    contact_email TEXT,
    contact_phone TEXT,
    footer_text TEXT,
    custom_css TEXT,
    google_analytics_id TEXT,
    is_published INTEGER,
    is_enabled INTEGER,
    is_active INTEGER,
    maintenance_mode INTEGER,
    seo_title TEXT,
    button_radius INTEGER
)');

$db->exec("INSERT INTO tenant_companies VALUES ('comp-a', 'Fjord Studio', 'fjord', '/logo.png')");
$db->exec("INSERT INTO tenant_companies VALUES ('comp-b', 'Nordic Craft', 'nordic', NULL)");
$db->exec("INSERT INTO tenant_website_general (id, company_id, site_title, primary_color, header_bg_color, header_bg_image, navigation_style, header_bg_alpha, nav_bg_alpha, nav_style, hero_enabled, contact_email, is_published, is_enabled, is_active, seo_title, button_radius)
    VALUES ('row-a', 'comp-a', 'Fjord Studio AS', '#28635C', '#FFFFFF', '/hero.jpg', 'top', 1.0, 0.85, 'line', 1, 'hei@fjord.no', 1, 1, 1, 'SEO Kept', 8)");

$service = new PortalCompanyWebsiteService($db);

// 1. Existing row read + extra column discovery
$a = $service->get('comp-a');
websiteExpect($a['settings']['navigation_style'] === 'top', 'comp-a navigation_style should be top');
websiteExpect($a['settings']['header_bg_alpha'] === 1.0, 'comp-a header_bg_alpha should be 1.0');
websiteExpect($a['settings']['nav_bg_alpha'] === 0.85, 'comp-a nav_bg_alpha should be 0.85');
websiteExpect($a['settings']['nav_style'] === 'line', 'comp-a nav_style should be line');
websiteExpect($a['settings']['site_title'] === 'Fjord Studio AS', 'site_title loaded');
websiteExpect($a['settings']['contact_email'] === 'hei@fjord.no', 'contact_email loaded');
websiteExpect(count($a['extra_fields']) === 1 && $a['extra_fields'][0]['name'] === 'button_radius' && $a['extra_fields'][0]['value'] === '8', 'extra DB column button_radius discovered');
websiteExpect($a['schema']['missing_fields'] === [], 'all 4 core header/nav fields available');

// 2. Full website save across sections (header, branding, hero, contact, footer, advanced, extra)
$savedFull = $service->save('comp-a', [
    'settings' => [
        'navigation_style' => 'header',
        'header_bg_alpha' => 0.8,
        'nav_bg_alpha' => 0.35,
        'nav_style' => 'frosted_gallery',
        'site_title' => 'Fjord Ny Tittel',
        'primary_color' => '#112233',
        'hero_enabled' => 0,
        'hero_title' => 'Velkommen',
        'contact_email' => 'post@fjord.no',
        'footer_layout' => 'extended',
        'footer_text' => '© Fjord Studio',
        'maintenance_mode' => 1,
        'custom_css' => 'body { letter-spacing: 0.01em; }',
    ],
    'extra_fields' => [
        'button_radius' => 12,
    ],
]);
websiteExpect($savedFull['settings']['effective_header_bg_alpha'] === 0.35, 'header mode effective header alpha is min');
websiteExpect($savedFull['settings']['effective_nav_bg_alpha'] === 0.35, 'header mode effective nav alpha is min');
websiteExpect($savedFull['settings']['site_title'] === 'Fjord Ny Tittel', 'site_title updated');
websiteExpect($savedFull['settings']['primary_color'] === '#112233', 'primary_color normalized');
websiteExpect($savedFull['settings']['hero_enabled'] === 0, 'hero_enabled updated');
websiteExpect($savedFull['settings']['footer_layout'] === 'extended', 'footer_layout updated');
websiteExpect($savedFull['settings']['maintenance_mode'] === 1, 'maintenance_mode updated');
websiteExpect($savedFull['extra_fields'][0]['value'] === '12', 'extra field button_radius updated');

// Protected SEO column untouched
$seoTitle = $db->query("SELECT seo_title FROM tenant_website_general WHERE company_id = 'comp-a'")->fetchColumn();
websiteExpect($seoTitle === 'SEO Kept', 'SEO column untouched by website save');

// 3. All 13 nav_style variants round-trip cleanly
foreach (PortalCompanyWebsiteService::NAV_STYLES as $variant) {
    $res = $service->save('comp-a', ['nav_style' => $variant]);
    websiteExpect($res['settings']['nav_style'] === $variant, "nav_style {$variant} persisted");
}

// 4. Inserting for company B does not auto-publish and does not touch company A
$service->save('comp-b', [
    'navigation_style' => 'header',
    'header_bg_alpha' => 0.25,
    'nav_bg_alpha' => 0.9,
    'nav_style' => 'split_brutalist',
    'site_title' => 'Nordic Craft',
]);
$rowB = $db->query("SELECT is_published, is_enabled, is_active, nav_style FROM tenant_website_general WHERE company_id = 'comp-b'")->fetch(PDO::FETCH_ASSOC);
websiteExpect((int)$rowB['is_published'] === 0 && (int)$rowB['is_active'] === 0, 'new row is not auto-published');
websiteExpect($rowB['nav_style'] === 'split_brutalist', 'comp-b nav_style saved');
websiteExpect($service->get('comp-a')['settings']['nav_style'] === 'frosted_gallery', 'comp-b save did not affect comp-a');

// 5. Validation & protected column rejection
websiteExpectThrows(fn() => $service->save('comp-a', ['header_bg_alpha' => -0.01]), InvalidArgumentException::class, 'negative alpha');
websiteExpectThrows(fn() => $service->save('comp-a', ['nav_bg_alpha' => 1.05]), InvalidArgumentException::class, 'alpha > 1');
websiteExpectThrows(fn() => $service->save('comp-a', ['nav_style' => 'unknown_style']), InvalidArgumentException::class, 'invalid nav_style');
websiteExpectThrows(fn() => $service->save('comp-a', ['primary_color' => 'red']), InvalidArgumentException::class, 'invalid color');
websiteExpectThrows(fn() => $service->save('comp-a', ['contact_email' => 'not-an-email']), InvalidArgumentException::class, 'invalid email');
websiteExpectThrows(fn() => $service->save('comp-a', ['logo_url' => 'javascript:alert(1)']), InvalidArgumentException::class, 'javascript URL rejected');
websiteExpectThrows(fn() => $service->save('comp-a', ['seo_title' => 'hijack']), InvalidArgumentException::class, 'protected seo_title rejected');
websiteExpectThrows(fn() => $service->save('comp-a', ['company_id' => 'comp-b']), InvalidArgumentException::class, 'empty payload when only company_id passed');

// 6. Schema-missing handling
$dbMinimal = new PDO('sqlite::memory:');
$dbMinimal->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$dbMinimal->exec('CREATE TABLE tenant_companies (id TEXT PRIMARY KEY, name TEXT)');
$dbMinimal->exec('CREATE TABLE tenant_website_general (id TEXT PRIMARY KEY, company_id TEXT UNIQUE, navigation_style TEXT)');
$dbMinimal->exec("INSERT INTO tenant_companies VALUES ('c1', 'Minimal AS')");
$minService = new PortalCompanyWebsiteService($dbMinimal);
$minState = $minService->get('c1');
websiteExpect(
    $minState['schema']['missing_fields'] === ['header_bg_alpha', 'nav_bg_alpha', 'nav_style'],
    'missing core columns detected accurately'
);
websiteExpectThrows(
    fn() => $minService->save('c1', ['header_bg_alpha' => 0.5]),
    PortalWebsiteSchemaException::class,
    'saving missing column fails explicitly'
);

echo "PASS: {$passed} checks passed for PortalCompanyWebsiteService.\n";
