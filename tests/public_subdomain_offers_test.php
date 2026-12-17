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
$db->exec("CREATE TABLE events_eventdata (id TEXT PRIMARY KEY, company_id TEXT, title TEXT, description TEXT, start_date TEXT, end_date TEXT, venue_name TEXT, event_city TEXT, event_image_url TEXT, is_active INTEGER, is_member_exclusive INTEGER, share_code TEXT)");
$db->exec("CREATE TABLE rental_objects (id TEXT PRIMARY KEY, company_id TEXT, object_name TEXT, description TEXT, category TEXT, image_url TEXT, is_active INTEGER, is_available INTEGER, member_exclusive INTEGER, share_code TEXT)");
$db->exec("CREATE TABLE membership_plans (id TEXT PRIMARY KEY, company_id TEXT, name TEXT, description TEXT, image_url TEXT, is_active INTEGER, for_sale INTEGER, share_code TEXT)");
$db->exec("CREATE TABLE reservation_services (id TEXT PRIMARY KEY, company_id TEXT, service_name TEXT, description TEXT, duration_minutes INTEGER, img_url TEXT, is_active INTEGER, member_exclusive INTEGER, share_code TEXT)");
$db->exec("CREATE TABLE tenant_announcements (id TEXT PRIMARY KEY, company_id TEXT, title TEXT, content TEXT, is_published INTEGER, target_audience TEXT, publish_at TEXT, expire_at TEXT, image_url TEXT, share_code TEXT)");

$db->exec("INSERT INTO tenant_companies VALUES
    ('c1', 'Bergsøy Danseklubb', 'bergsoy', 1, 'https://example.com/logo.png'),
    ('c2', 'Reserved Corp', 'admin', 1, NULL),
    ('c3', 'Inactive Co', 'inactiveco', 0, NULL)");

$db->exec("INSERT INTO events_eventdata VALUES
    ('e1', 'c1', 'Romjulsdans', '<p>Velkommen til dans</p>', '2026-12-28', '2026-12-29', 'Høgtun', 'Fosnavåg', 'https://example.com/e1.jpg', 1, 0, 'dn4sk'),
    ('e2', 'c1', 'Gammelt arrangement', 'Forbi', '2026-11-01', '2026-11-01', 'Høgtun', '', NULL, 1, 0, 'old11'),
    ('e3', 'c1', 'Kun medlemmer', 'Lukket', '2026-12-30', '2026-12-30', 'Høgtun', '', NULL, 1, 1, 'mem11'),
    ('e4', 'c1', 'Inaktivt', 'Avlyst', '2026-12-30', '2026-12-30', 'Høgtun', '', NULL, 0, 0, 'off11')");

$db->exec("INSERT INTO rental_objects VALUES
    ('r1', 'c1', 'Høgtun Selskapslokale', 'Flott lokale til leie', 'Lokale', 'https://example.com/r1.jpg', 1, 1, 0, '7845bb'),
    ('r2', 'c1', 'Privat utstyr', 'Skjult', 'Utstyr', NULL, 1, 1, 1, 'priv11')");

$db->exec("INSERT INTO membership_plans VALUES
    ('m1', 'c1', 'Bergsøy Medlem', 'Årsmedlemskap', NULL, 1, 1, '5a9fa2'),
    ('m2', 'c1', 'Bergsøy Styre', 'Ikke til salgs', NULL, 1, 0, '39986c')");

$db->exec("INSERT INTO reservation_services VALUES
    ('s1', 'c1', 'Privat dansetime', 'En-til-en instruksjon', 60, NULL, 1, 0, 'time01')");

$db->exec("INSERT INTO tenant_announcements VALUES
    ('a1', 'c1', 'Vårprogrammet er klart', 'Se hele programmet', 1, 'all', '2026-12-01 08:00:00', '2027-01-10 23:00:00', NULL, 'news01'),
    ('a2', 'c1', 'Utløpt nyhet', 'Gammel', 1, 'all', '2026-11-01 08:00:00', '2026-12-10 08:00:00', NULL, 'news02'),
    ('a3', 'c1', 'Uten kode', 'Ingen lenke', 1, 'all', '2026-12-01 08:00:00', NULL, NULL, NULL)");

$service = new PublicSubdomainOffers($db);
$result = $service->listPublicOffers(new DateTimeImmutable('2026-12-17 12:00:00', new DateTimeZone('Europe/Oslo')));

assertSame(1, count($result['companies']), 'only active valid company included');
assertSame(5, count($result['offers']), 'exactly 5 public offers across all 5 types');

$urls = array_column($result['offers'], 'url');
assertSame([
    'https://bergsoy.salesman.no/dn4sk?type=event',
    'https://bergsoy.salesman.no/7845bb?type=rental',
    'https://bergsoy.salesman.no/5a9fa2?type=membership',
    'https://bergsoy.salesman.no/time01?type=reservation',
    'https://bergsoy.salesman.no/news01?type=announcement',
], $urls, 'exact direct subdomain URLs in expected order');

assertSame('Velkommen til dans', $result['offers'][0]['summary'], 'HTML stripped from summary');
assertSame('28. des 2026 · Høgtun', $result['offers'][0]['meta'], 'Norwegian date + venue formatted');
assertSame('60 min', $result['offers'][3]['meta'], 'reservation duration formatted');

echo "PASS: all PublicSubdomainOffers checks passed.\n";
