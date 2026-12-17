<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/PublicSubdomainOffers.php';

function assertSame(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL [{$label}]: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n");
        exit(1);
    }
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$db->exec("CREATE TABLE tenant_companies (id TEXT PRIMARY KEY, name TEXT, subdomain TEXT, is_active INTEGER, logo_url TEXT)");
$db->exec("CREATE TABLE tenant_website_general (id TEXT PRIMARY KEY, company_id TEXT, is_active INTEGER, maintenance_mode INTEGER)");
$db->exec("CREATE TABLE tenant_website_config (id TEXT PRIMARY KEY, company_id TEXT, is_enabled INTEGER, is_public INTEGER, is_published INTEGER, access_password TEXT, allowed_roles TEXT, updated_at TEXT)");
$db->exec("CREATE TABLE events_eventdata (id TEXT PRIMARY KEY, company_id TEXT, title TEXT, description TEXT, start_date TEXT, start_time TEXT, end_date TEXT, end_time TEXT, venue_name TEXT, event_city TEXT, event_image_url TEXT, is_active INTEGER, is_member_exclusive INTEGER, share_code TEXT)");
$db->exec("CREATE TABLE rental_objects (id TEXT PRIMARY KEY, company_id TEXT, object_name TEXT, description TEXT, category TEXT, image_url TEXT, is_active INTEGER, is_available INTEGER, member_exclusive INTEGER, share_code TEXT)");
$db->exec("CREATE TABLE membership_plans (id TEXT PRIMARY KEY, company_id TEXT, name TEXT, description TEXT, image_url TEXT, is_active INTEGER, for_sale INTEGER, share_code TEXT)");
$db->exec("CREATE TABLE reservation_services (id TEXT PRIMARY KEY, company_id TEXT, service_name TEXT, description TEXT, duration_minutes INTEGER, img_url TEXT, is_active INTEGER, member_exclusive INTEGER, share_code TEXT)");
$db->exec("CREATE TABLE tenant_announcements (id TEXT PRIMARY KEY, company_id TEXT, title TEXT, content TEXT, is_published INTEGER, target_audience TEXT, publish_at TEXT, expire_at TEXT, image_url TEXT, share_code TEXT)");
$db->exec("CREATE TABLE announcement_products (id TEXT PRIMARY KEY, company_id TEXT, announcement_id TEXT, max_quantity INTEGER, amount_sold INTEGER, expiry_date TEXT)");

$db->exec("INSERT INTO tenant_companies VALUES
    ('c1', 'Bergsøy Danseklubb', 'bergsoy', 1, 'https://example.com/logo.png'),
    ('c2', 'Reserved Corp', 'admin', 1, NULL),
    ('c3', 'Maintenance Co', 'maintco', 1, NULL),
    ('c4', 'Locked Co', 'lockedco', 1, NULL)");

$db->exec("INSERT INTO tenant_website_general VALUES
    ('g1', 'c1', 1, 0),
    ('g2', 'c3', 1, 1),
    ('g3', 'c4', 1, 0)");

$db->exec("INSERT INTO tenant_website_config VALUES
    ('cfg1', 'c4', 1, 1, 1, 'secret123', NULL, '2026-12-10 10:00:00')");

$db->exec("INSERT INTO events_eventdata VALUES
    ('e1', 'c1', 'ROMJULSDANS', '<p>Velkommen til dans</p>', '2026-12-28', '19:00:00', '2026-12-29', '01:00:00', 'Høgtun', 'Fosnavåg', 'https://example.com/e1.jpg', 1, 0, 'dn4sk'),
    ('e2', 'c1', 'Slutt tidligere i dag', 'Over', '2026-12-17', '08:00:00', '2026-12-17', '11:00:00', 'Høgtun', '', NULL, 1, 0, 'done1'),
    ('e3', 'c1', 'Kun medlemmer', 'Lukket', '2026-12-30', '19:00:00', '2026-12-30', '23:00:00', 'Høgtun', '', NULL, 1, 1, 'mem11'),
    ('e4', 'c1', 'Ugyldig kode', 'For kort', '2026-12-30', '19:00:00', '2026-12-30', '23:00:00', 'Høgtun', '', NULL, 1, 0, 'ab'),
    ('e5', 'c3', 'Vedlikehold-event', 'Skjult', '2026-12-30', '19:00:00', '2026-12-30', '23:00:00', 'Høgtun', '', NULL, 1, 0, 'mnt99'),
    ('e6', 'c4', 'Passordbeskyttet', 'Skjult', '2026-12-30', '19:00:00', '2026-12-30', '23:00:00', 'Høgtun', '', NULL, 1, 0, 'lck99')");

$db->exec("INSERT INTO rental_objects VALUES
    ('r1', 'c1', 'Høgtun Selskapslokale', 'Flott lokale til leie', 'venue', 'https://example.com/r1.jpg', 1, 1, 0, '7845bb'),
    ('r2', 'c1', 'Privat utstyr', 'Skjult', 'tool', NULL, 1, 1, 1, 'priv11')");

$db->exec("INSERT INTO membership_plans VALUES
    ('m1', 'c1', 'Bergsøy Medlem', 'Årsmedlemskap', NULL, 1, 1, '5a9fa2'),
    ('m2', 'c1', 'Bergsøy Styre', 'Ikke til salgs', NULL, 1, 0, '39986c')");

$db->exec("INSERT INTO reservation_services VALUES
    ('s1', 'c1', 'Privat dansetime', 'En-til-en instruksjon', 60, NULL, 1, 0, 'TIME1234')");

$db->exec("INSERT INTO tenant_announcements VALUES
    ('a1', 'c1', 'Vårprogrammet er klart', 'Se hele programmet', 1, 'all', '2026-12-01 08:00:00', '2027-01-10 23:00:00', NULL, 'NYHET12'),
    ('a2', 'c1', 'Utsolgt kampanje', 'Tom kvote', 1, 'all', '2026-12-01 08:00:00', '2027-01-10 23:00:00', NULL, 'SOLD12'),
    ('a3', 'c1', 'Utløpt nyhet', 'Gammel', 1, 'all', '2026-11-01 08:00:00', '2026-12-10 08:00:00', NULL, 'OLD123')");

$db->exec("INSERT INTO announcement_products VALUES
    ('p1', 'c1', 'a2', 10, 10, '2027-01-01')");

$service = new PublicSubdomainOffers($db);
$result = $service->listPublicOffers(new DateTimeImmutable('2026-12-17 12:00:00', new DateTimeZone('Europe/Oslo')));

assertSame(1, count($result['companies']), 'only active, non-maintenance, non-password company included');
assertSame(5, count($result['offers']), 'exactly 5 public offers across all 5 types');

$urls = array_column($result['offers'], 'url');
assertSame([
    'https://bergsoy.salesman.no/events/romjulsdans-dn4sk',
    'https://bergsoy.salesman.no/rental/hogtun-selskapslokale-7845bb',
    'https://bergsoy.salesman.no/membership/bergsoy-medlem-5a9fa2',
    'https://bergsoy.salesman.no/reservations/privat-dansetime-TIME1234',
    'https://bergsoy.salesman.no/news/varprogrammet-er-klart-NYHET12',
], $urls, 'exact readable SEO subdomain URLs in expected order');

assertSame('Lokale', $result['offers'][1]['meta'], 'Norwegian rental category label');
assertSame('60 min', $result['offers'][3]['meta'], 'reservation duration formatted');

echo "PASS: all PublicSubdomainOffers readable SEO URL and visibility checks passed.\n";
