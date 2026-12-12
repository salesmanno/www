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
    primary_color TEXT,
    secondary_color TEXT,
    header_bg_color TEXT,
    nav_bg_color TEXT,
    header_bg_image TEXT,
    navigation_style TEXT,
    header_bg_alpha REAL,
    nav_bg_alpha REAL,
    nav_style TEXT,
    is_published INTEGER,
    is_enabled INTEGER,
    is_active INTEGER
)');

$db->exec("INSERT INTO tenant_companies VALUES ('comp-a', 'Fjord Studio', 'fjord', '/logo.png')");
$db->exec("INSERT INTO tenant_companies VALUES ('comp-b', 'Nordic Craft', 'nordic', NULL)");
$db->exec("INSERT INTO tenant_website_general (id, company_id, site_title, primary_color, header_bg_color, header_bg_image, navigation_style, header_bg_alpha, nav_bg_alpha, nav_style, is_published, is_enabled, is_active)
    VALUES ('row-a', 'comp-a', 'Fjord Studio AS', '#28635C', '#FFFFFF', '/hero.jpg', 'top', 1.0, 0.85, 'line', 1, 1, 1)");

$service = new PortalCompanyWebsiteService($db);

// 1. Existing row read + defaults for missing row
$a = $service->get('comp-a');
websiteExpect($a['settings']['navigation_style'] === 'top', 'comp-a navigation_style should be top');
websiteExpect($a['settings']['header_bg_alpha'] === 1.0, 'comp-a header_bg_alpha should be 1.0');
websiteExpect($a['settings']['nav_bg_alpha'] === 0.85, 'comp-a nav_bg_alpha should be 0.85');
websiteExpect($a['settings']['nav_style'] === 'line', 'comp-a nav_style should be line');
websiteExpect($a['settings']['effective_header_bg_alpha'] === 1.0, 'top mode keeps header alpha independent');
websiteExpect($a['settings']['effective_nav_bg_alpha'] === 0.85, 'top mode keeps nav alpha independent');
websiteExpect($a['preview']['has_header_bg_image'] === true, 'preview detects configured header background image');
websiteExpect($a['schema']['missing_fields'] === [], 'all 4 fields available');

$b = $service->get('comp-b');
websiteExpect($b['settings']['navigation_style'] === 'top', 'missing row defaults navigation_style to top');
websiteExpect($b['settings']['header_bg_alpha'] === 1.0, 'missing row defaults header_bg_alpha to 1.0');
websiteExpect($b['settings']['nav_bg_alpha'] === 1.0, 'missing row defaults nav_bg_alpha to 1.0');
websiteExpect($b['settings']['nav_style'] === 'line', 'missing row defaults nav_style to line');

// 2. navigation_style = header uses min(header_bg_alpha, nav_bg_alpha)
$savedHeader = $service->save('comp-a', [
    'navigation_style' => 'header',
    'header_bg_alpha' => 0.8,
    'nav_bg_alpha' => 0.35,
    'nav_style' => 'frosted_gallery',
]);
websiteExpect($savedHeader['settings']['effective_header_bg_alpha'] === 0.35, 'header mode effective header alpha is min');
websiteExpect($savedHeader['settings']['effective_nav_bg_alpha'] === 0.35, 'header mode effective nav alpha is min');
websiteExpect($savedHeader['settings']['header_bg_alpha'] === 0.8, 'stored header_bg_alpha preserved');
websiteExpect($savedHeader['settings']['nav_bg_alpha'] === 0.35, 'stored nav_bg_alpha preserved');
websiteExpect($savedHeader['settings']['nav_style'] === 'frosted_gallery', 'nav_style updated to frosted_gallery');

// Unrelated columns preserved
$rowA = $db->query("SELECT site_title, is_published, is_enabled, is_active FROM tenant_website_general WHERE company_id = 'comp-a'")->fetch(PDO::FETCH_ASSOC);
websiteExpect($rowA['site_title'] === 'Fjord Studio AS' && (int)$rowA['is_published'] === 1, 'update did not alter unrelated columns');

// 3. All 13 nav_style variants round-trip cleanly
foreach (PortalCompanyWebsiteService::NAV_STYLES as $variant) {
    $res = $service->save('comp-a', ['nav_style' => $variant]);
    websiteExpect($res['settings']['nav_style'] === $variant, "nav_style {$variant} persisted");
}

// 4. Boundary values 0 and 1
$zero = $service->save('comp-a', ['navigation_style' => 'side', 'header_bg_alpha' => 0, 'nav_bg_alpha' => '0.00']);
websiteExpect($zero['settings']['header_bg_alpha'] === 0.0 && $zero['settings']['nav_bg_alpha'] === 0.0, '0 alpha accepted');
$one = $service->save('comp-a', ['header_bg_alpha' => 1, 'nav_bg_alpha' => '1']);
websiteExpect($one['settings']['header_bg_alpha'] === 1.0 && $one['settings']['nav_bg_alpha'] === 1.0, '1 alpha accepted');

// 5. Inserting for company B does not auto-publish and does not touch company A
$service->save('comp-b', [
    'navigation_style' => 'header',
    'header_bg_alpha' => 0.25,
    'nav_bg_alpha' => 0.9,
    'nav_style' => 'split_brutalist',
]);
$rowB = $db->query("SELECT is_published, is_enabled, is_active, nav_style FROM tenant_website_general WHERE company_id = 'comp-b'")->fetch(PDO::FETCH_ASSOC);
websiteExpect((int)$rowB['is_published'] === 0 && (int)$rowB['is_active'] === 0, 'new row is not auto-published');
websiteExpect($rowB['nav_style'] === 'split_brutalist', 'comp-b nav_style saved');
websiteExpect($service->get('comp-a')['settings']['nav_style'] === 'frosted_gallery', 'comp-b save did not affect comp-a');

// 6. Validation rejects bad values
websiteExpectThrows(fn() => $service->save('comp-a', ['header_bg_alpha' => -0.01]), InvalidArgumentException::class, 'negative alpha');
websiteExpectThrows(fn() => $service->save('comp-a', ['nav_bg_alpha' => 1.05]), InvalidArgumentException::class, 'alpha > 1');
websiteExpectThrows(fn() => $service->save('comp-a', ['header_bg_alpha' => 'abc']), InvalidArgumentException::class, 'non-numeric alpha');
websiteExpectThrows(fn() => $service->save('comp-a', ['header_bg_alpha' => true]), InvalidArgumentException::class, 'bool alpha');
websiteExpectThrows(fn() => $service->save('comp-a', ['nav_style' => 'unknown_style']), InvalidArgumentException::class, 'invalid nav_style');
websiteExpectThrows(fn() => $service->save('comp-a', ['navigation_style' => 'bottom']), InvalidArgumentException::class, 'invalid navigation_style');
websiteExpectThrows(fn() => $service->save('comp-a', []), InvalidArgumentException::class, 'empty payload');
websiteExpectThrows(fn() => $service->get('does-not-exist'), InvalidArgumentException::class, 'unknown company');

// 7. Schema-missing handling
$dbMinimal = new PDO('sqlite::memory:');
$dbMinimal->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$dbMinimal->exec('CREATE TABLE tenant_companies (id TEXT PRIMARY KEY, name TEXT)');
$dbMinimal->exec('CREATE TABLE tenant_website_general (id TEXT PRIMARY KEY, company_id TEXT UNIQUE, navigation_style TEXT)');
$dbMinimal->exec("INSERT INTO tenant_companies VALUES ('c1', 'Minimal AS')");
$minService = new PortalCompanyWebsiteService($dbMinimal);
$minState = $minService->get('c1');
websiteExpect(
    $minState['schema']['missing_fields'] === ['header_bg_alpha', 'nav_bg_alpha', 'nav_style'],
    'missing columns detected accurately'
);
websiteExpectThrows(
    fn() => $minService->save('c1', ['header_bg_alpha' => 0.5]),
    PortalWebsiteSchemaException::class,
    'saving missing column fails explicitly'
);

echo "PASS: {$passed} checks passed for PortalCompanyWebsiteService.\n";
