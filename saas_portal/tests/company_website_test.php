<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/PortalCompanyWebsiteService.php';

function assertSame(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL [{$label}]: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n");
        exit(1);
    }
}

function assertThrows(callable $fn, string $expectedClass, string $label): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $expectedClass) {
            return;
        }
        fwrite(STDERR, "FAIL [{$label}]: expected {$expectedClass}, got " . get_class($e) . " ({$e->getMessage()})\n");
        exit(1);
    }
    fwrite(STDERR, "FAIL [{$label}]: expected {$expectedClass}, but no exception was thrown\n");
    exit(1);
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$db->exec("CREATE TABLE tenant_companies (
    id TEXT PRIMARY KEY,
    name TEXT NOT NULL,
    subdomain TEXT,
    logo_url TEXT
)");

$db->exec("CREATE TABLE tenant_website_general (
    id TEXT PRIMARY KEY,
    company_id TEXT NOT NULL UNIQUE,
    site_title TEXT,
    site_description TEXT,
    logo_url TEXT,
    favicon_url TEXT,
    header_layout TEXT DEFAULT 'standard',
    logo_position TEXT DEFAULT 'left',
    logo_height TEXT,
    company_header_font_size TEXT,
    font_family TEXT,
    navigation_style TEXT DEFAULT 'top',
    nav_position TEXT DEFAULT 'center',
    nav_style TEXT DEFAULT 'line',
    header_height TEXT,
    header_mode TEXT DEFAULT 'dynamic',
    footer_mode TEXT DEFAULT 'dynamic',
    footer_layout TEXT DEFAULT 'standard',
    socials_position TEXT DEFAULT 'footer',
    header_bg_alpha REAL DEFAULT 1.0,
    nav_bg_alpha REAL DEFAULT 1.0,
    header_bg_color TEXT DEFAULT '#FFFFFF',
    body_bg_color TEXT DEFAULT '#FFFFFF',
    primary_color TEXT DEFAULT '#3366CC',
    secondary_color TEXT DEFAULT '#666666',
    header_text_color TEXT DEFAULT '#111827',
    hero_text_color TEXT DEFAULT '#111827',
    reservation_form_bg_color TEXT DEFAULT '#FFFFFF',
    border_radius TEXT,
    spacing_unit TEXT,
    button_style TEXT DEFAULT 'rounded',
    backdrop_image_url TEXT,
    hero_enabled INTEGER DEFAULT 1,
    hero_title TEXT,
    hero_description TEXT,
    hero_image_url TEXT,
    hero_button_text TEXT,
    hero_button_url TEXT,
    contact_email TEXT,
    contact_phone TEXT,
    contact_address TEXT,
    social_media_links TEXT,
    footer_text TEXT,
    footer_links TEXT,
    homepage_module TEXT,
    is_active INTEGER DEFAULT 1,
    maintenance_mode INTEGER DEFAULT 0,
    maintenance_message TEXT,
    google_analytics_id TEXT,
    is_published INTEGER DEFAULT 0,
    is_enabled INTEGER DEFAULT 0,
    seo_title TEXT,
    canonical_url TEXT,
    custom_note TEXT,
    created_by TEXT
)");

$db->exec("INSERT INTO tenant_companies (id, name, subdomain, logo_url) VALUES ('comp-1', 'Test Bedrift AS', 'testbedrift', '/logo.png')");
$db->exec("INSERT INTO tenant_companies (id, name, subdomain, logo_url) VALUES ('comp-2', 'Ny Bedrift AS', 'nybedrift', NULL)");

$db->exec("INSERT INTO tenant_website_general (
    id, company_id, site_title, header_layout, logo_position, navigation_style, nav_position, nav_style,
    header_mode, footer_mode, footer_layout, socials_position, header_bg_alpha, nav_bg_alpha,
    header_bg_color, body_bg_color, primary_color, button_style, backdrop_image_url,
    hero_enabled, contact_email, is_active, seo_title, custom_note
) VALUES (
    'row-1', 'comp-1', 'Test Side', 'standard', 'centered', 'top', 'header center', 'line',
    'dynamic', 'static', 'centered', 'nav right', 0.85, 0.60,
    '#FFFFFF', '#FFFFFF', '#28635C', 'pill', 'https://cdn.example.com/backdrop.jpg',
    1, 'hei@test.no', 1, 'Protected SEO', 'init'
)");

$service = new PortalCompanyWebsiteService($db);

// 1. Read existing settings and verify alias normalization (centered -> center)
$initial = $service->get('comp-1');
assertSame('top', $initial['settings']['navigation_style'], 'initial navigation_style');
assertSame('center', $initial['settings']['logo_position'], 'logo_position centered normalized to center');
assertSame('header center', $initial['settings']['nav_position'], 'initial nav_position');
assertSame('nav right', $initial['settings']['socials_position'], 'initial socials_position');
assertSame(0.85, $initial['settings']['header_bg_alpha'], 'initial header_bg_alpha');
assertSame(0.6, $initial['settings']['nav_bg_alpha'], 'initial nav_bg_alpha');
assertSame('https://cdn.example.com/backdrop.jpg', $initial['preview']['backdrop_image_url'], 'preview backdrop url');
assertSame('custom_note', $initial['extra_fields'][0]['name'] ?? '', 'discovers uncurated column');

// 2. Save across all 5 documented sections + percent alpha normalization + header min() rule
$updated = $service->save('comp-1', [
    'settings' => [
        'site_title' => 'Oppdatert Side',
        'logo_position' => 'right',
        'logo_height' => '48px',
        'company_header_font_size' => '0px',
        'font_family' => 'Inter, sans-serif',
        'navigation_style' => 'header',
        'nav_position' => 'right',
        'nav_style' => 'frosted_gallery',
        'header_height' => '0px',
        'header_mode' => 'static',
        'footer_mode' => 'dynamic',
        'footer_layout' => 'minimal',
        'socials_position' => 'header right',
        'header_bg_alpha' => '80%',
        'nav_bg_alpha' => 25,
        'header_bg_color' => '#112233',
        'body_bg_color' => '#fafafa',
        'header_text_color' => '#ffffff',
        'hero_text_color' => '#222222',
        'reservation_form_bg_color' => '#f4f4f4',
        'border_radius' => '0.75rem',
        'spacing_unit' => '16px',
        'button_style' => 'square',
        'backdrop_image_url' => 'https://images.example.com/bg.webp',
        'hero_enabled' => false,
        'hero_title' => 'Velkommen',
        'hero_button_text' => 'Bestill',
        'hero_button_url' => '/tjenester',
        'contact_email' => 'kontakt@test.no',
        'social_media_links' => 'https://instagram.com/test, https://facebook.com/test',
        'homepage_module' => 'reservasjon',
        'maintenance_mode' => true,
        'google_analytics_id' => 'G-ABCD1234EF',
    ],
    'extra_fields' => [
        'custom_note' => 'oppdatert',
    ],
], 'saas-admin-1');

assertSame('Oppdatert Side', $updated['settings']['site_title'], 'saved site_title');
assertSame('right', $updated['settings']['logo_position'], 'saved logo_position');
assertSame('48px', $updated['settings']['logo_height'], 'saved logo_height');
assertSame('0px', $updated['settings']['company_header_font_size'], 'saved company_header_font_size 0px');
assertSame('header', $updated['settings']['navigation_style'], 'saved navigation_style');
assertSame('frosted_gallery', $updated['settings']['nav_style'], 'saved nav_style');
assertSame('static', $updated['settings']['header_mode'], 'saved header_mode');
assertSame('minimal', $updated['settings']['footer_layout'], 'saved footer_layout');
assertSame('header right', $updated['settings']['socials_position'], 'saved socials_position');
assertSame(0.8, $updated['settings']['header_bg_alpha'], '80% normalized to 0.8');
assertSame(0.25, $updated['settings']['nav_bg_alpha'], '25 normalized to 0.25');
assertSame(0.25, $updated['settings']['effective_header_bg_alpha'], 'header mode effective alpha = min(0.8, 0.25)');
assertSame('#112233', $updated['settings']['header_bg_color'], 'saved header_bg_color');
assertSame('#FAFAFA', $updated['settings']['body_bg_color'], 'uppercased body_bg_color');
assertSame('0.75rem', $updated['settings']['border_radius'], 'saved border_radius');
assertSame('square', $updated['settings']['button_style'], 'saved button_style');
assertSame('https://images.example.com/bg.webp', $updated['settings']['backdrop_image_url'], 'saved backdrop_image_url');
assertSame(0, $updated['settings']['hero_enabled'], 'saved hero_enabled=0');
assertSame('reservasjon', $updated['settings']['homepage_module'], 'saved homepage_module');
assertSame(1, $updated['settings']['maintenance_mode'], 'saved maintenance_mode=1');
assertSame('G-ABCD1234EF', $updated['settings']['google_analytics_id'], 'saved GA ID');
assertSame('oppdatert', $updated['extra_fields'][0]['value'], 'saved extra column');
assertSame('Protected SEO', $db->query("SELECT seo_title FROM tenant_website_general WHERE company_id = 'comp-1'")->fetchColumn(), 'SEO untouched');

// 3. All 13 nav_style values accepted
foreach (PortalCompanyWebsiteService::NAV_STYLES as $style) {
    $res = $service->save('comp-1', ['settings' => ['nav_style' => $style]], 'saas-admin-1');
    assertSame($style, $res['settings']['nav_style'], "nav_style {$style}");
}

// 4. Insert new row for company without tenant_website_general row
$inserted = $service->save('comp-2', ['settings' => ['navigation_style' => 'side', 'header_bg_alpha' => 0, 'nav_bg_alpha' => 0]], 'saas-admin-2');
assertSame('side', $inserted['settings']['navigation_style'], 'inserted navigation_style');
assertSame(0.0, $inserted['settings']['header_bg_alpha'], 'inserted alpha 0');

// 5. Validation rejections per documentation
assertThrows(fn() => $service->save('comp-1', ['settings' => ['backdrop_image_url' => 'http://insecure.example.com/a.jpg']]), InvalidArgumentException::class, 'reject non-HTTPS backdrop_image_url');
assertThrows(fn() => $service->save('comp-1', ['settings' => ['backdrop_image_url' => 'javascript:alert(1)']]), InvalidArgumentException::class, 'reject javascript backdrop_image_url');
assertThrows(fn() => $service->save('comp-1', ['settings' => ['logo_height' => '40px; background:red']]), InvalidArgumentException::class, 'reject CSS injection in logo_height');
assertThrows(fn() => $service->save('comp-1', ['settings' => ['google_analytics_id' => '<script>alert(1)</script>']]), InvalidArgumentException::class, 'reject script in GA ID');
assertThrows(fn() => $service->save('comp-1', ['settings' => ['social_media_links' => 'https://ok.no, javascript:alert(1)']]), InvalidArgumentException::class, 'reject bad social link');
assertThrows(fn() => $service->save('comp-1', ['settings' => ['seo_title' => 'Blocked']]), InvalidArgumentException::class, 'reject protected seo_title');
assertThrows(fn() => $service->save('comp-1', ['settings' => ['canonical_url' => 'https://x.no']]), InvalidArgumentException::class, 'reject protected canonical_url');
assertThrows(fn() => $service->save('comp-1', ['settings' => ['header_bg_alpha' => 150]]), InvalidArgumentException::class, 'reject alpha > 100');
assertThrows(fn() => $service->save('comp-1', ['settings' => ['nav_style' => 'bogus']]), InvalidArgumentException::class, 'reject invalid nav_style');
assertThrows(fn() => $service->save('comp-1', ['settings' => ['header_mode' => 'side']]), InvalidArgumentException::class, 'reject invalid header_mode');

echo "PASS: all PortalCompanyWebsiteService documentation checks passed.\n";
