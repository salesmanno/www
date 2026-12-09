<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/services/PortalCompanyDataCleanup.php';

$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) {
        throw new RuntimeException("FAILED: {$message}");
    }
}

function expectInvalid(callable $fn, string $message): void
{
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        check(true, $message);
        return;
    }
    throw new RuntimeException("EXPECTED InvalidArgumentException: {$message}");
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('PRAGMA foreign_keys = ON');

$db->exec('CREATE TABLE tenant_companies (id TEXT PRIMARY KEY, name TEXT)');
$db->exec('CREATE TABLE output_products (id TEXT PRIMARY KEY, company_id TEXT, product_type TEXT, product_id TEXT)');
$db->exec('CREATE TABLE sales_cart (id TEXT PRIMARY KEY, company_id TEXT, output_product_id TEXT REFERENCES output_products(id))');
$db->exec('CREATE TABLE reservation_services (id TEXT PRIMARY KEY, company_id TEXT, output_product_id TEXT REFERENCES output_products(id), service_name TEXT, price REAL, duration_minutes INT, is_active INT, created_at TEXT)');
$db->exec('CREATE TABLE reservation_service_bookings (id TEXT PRIMARY KEY, service_id TEXT REFERENCES reservation_services(id))');
$db->exec('CREATE TABLE sales_products (id TEXT PRIMARY KEY, company_id TEXT, output_product_id TEXT REFERENCES output_products(id), sku TEXT, name TEXT, selling_price REAL, is_active INT, created_at TEXT)');
$db->exec('CREATE TABLE sales_products_stock (id TEXT PRIMARY KEY, product_id TEXT REFERENCES sales_products(id))');
$db->exec('CREATE TABLE sales_transactions (id TEXT PRIMARY KEY, company_id TEXT, sales_product_id TEXT REFERENCES sales_products(id))');
$db->exec('CREATE TABLE membership_plans (id TEXT PRIMARY KEY, company_id TEXT, output_product_id TEXT REFERENCES output_products(id), plan_code TEXT, name TEXT, price REAL, billing_cycle TEXT, is_active INT, created_at TEXT)');
$db->exec('CREATE TABLE membership_members (id TEXT PRIMARY KEY, company_id TEXT, membership_plan_id TEXT REFERENCES membership_plans(id))');
$db->exec('CREATE TABLE rental_objects (id TEXT PRIMARY KEY, company_id TEXT, output_product_id TEXT REFERENCES output_products(id), object_name TEXT, category TEXT, rental_price REAL, is_available INT, is_active INT, created_at TEXT)');
$db->exec('CREATE TABLE rental_schedule (id TEXT PRIMARY KEY, company_id TEXT, rental_object_id TEXT REFERENCES rental_objects(id))');
$db->exec('CREATE TABLE sales_orders (id TEXT PRIMARY KEY, company_id TEXT, order_number TEXT, order_date TEXT, status TEXT, payment_status TEXT, total_amount REAL, currency TEXT, created_at TEXT)');
$db->exec('CREATE TABLE sales_orders_items (id TEXT PRIMARY KEY, order_id TEXT REFERENCES sales_orders(id), product_id TEXT REFERENCES sales_products(id), product_name TEXT)');
$db->exec('CREATE TABLE unified_ledger (id TEXT PRIMARY KEY, order_id TEXT, company_id TEXT, module_source TEXT, item_type TEXT, source_id TEXT, item_name TEXT, quantity INT, selling_price REAL, customer_name TEXT, payment_method TEXT, payment_status TEXT, status TEXT, transaction_date TEXT)');

// Seed two companies to verify strict tenant isolation.
$db->exec("INSERT INTO tenant_companies VALUES ('c1', 'Bedrift A'), ('c2', 'Bedrift B')");

// Output products + cart
$db->exec("INSERT INTO output_products VALUES
    ('op-s1', 'c1', 'service', 's1'), ('op-s2', 'c1', 'service', 's2'), ('op-s-other', 'c2', 'service', 's-c2'),
    ('op-p1', 'c1', 'product', 'p1'), ('op-p2', 'c1', 'product', 'p2'),
    ('op-m1', 'c1', 'membership', 'm1'),
    ('op-r1', 'c1', 'rental', 'r1')");
$db->exec("INSERT INTO sales_cart VALUES ('cart1', 'c1', 'op-p1'), ('cart2', 'c2', 'op-s-other')");

// Services + bookings
$db->exec("INSERT INTO reservation_services VALUES
    ('s1', 'c1', 'op-s1', 'Klipp', 500, 45, 1, '2026-10-01 10:00:00'),
    ('s2', 'c1', 'op-s2', 'Farge', 900, 90, 1, '2026-10-02 10:00:00'),
    ('s-c2', 'c2', 'op-s-other', 'Annen bedrift', 300, 30, 1, '2026-10-02 10:00:00')");
$db->exec("INSERT INTO reservation_service_bookings VALUES ('sb1', 's1'), ('sb2', 's-c2')");

// Products + stock + transactions
$db->exec("INSERT INTO sales_products VALUES
    ('p1', 'c1', 'op-p1', 'SKU1', 'Sjampo', 250, 1, '2026-10-01 10:00:00'),
    ('p2', 'c1', 'op-p2', 'SKU2', 'Balsam', 220, 1, '2026-10-02 10:00:00'),
    ('p-c2', 'c2', NULL, 'SKU9', 'Annen vare', 100, 1, '2026-10-02 10:00:00')");
$db->exec("INSERT INTO sales_products_stock VALUES ('st1', 'p1'), ('st2', 'p-c2')");
$db->exec("INSERT INTO sales_transactions VALUES ('tx1', 'c1', 'p1'), ('tx2', 'c2', 'p-c2')");

// Memberships + members
$db->exec("INSERT INTO membership_plans VALUES
    ('m1', 'c1', 'op-m1', 'GOLD', 'Gull', 399, 'monthly', 1, '2026-10-01 10:00:00'),
    ('m-c2', 'c2', NULL, 'BASIC', 'Basis', 199, 'monthly', 1, '2026-10-01 10:00:00')");
$db->exec("INSERT INTO membership_members VALUES ('mm1', 'c1', 'm1'), ('mm2', 'c2', 'm-c2')");

// Rentals + schedule
$db->exec("INSERT INTO rental_objects VALUES
    ('r1', 'c1', 'op-r1', 'Sal A', 'Lokale', 1500, 1, 1, '2026-10-01 10:00:00'),
    ('r-c2', 'c2', NULL, 'Sal B', 'Lokale', 1200, 1, 1, '2026-10-01 10:00:00')");
$db->exec("INSERT INTO rental_schedule VALUES ('rs1', 'c1', 'r1'), ('rs2', 'c2', 'r-c2')");

// Orders (draft + sent + completed) + items
$db->exec("INSERT INTO sales_orders VALUES
    ('o1', 'c1', 'ORD-001', '2026-10-01', 'sent', 'paid', 250, 'NOK', '2026-10-01 12:00:00'),
    ('o2', 'c1', 'ORD-002', '2026-10-02', 'draft', 'pending', 220, 'NOK', '2026-10-02 12:00:00'),
    ('o-c2', 'c2', 'ORD-999', '2026-10-02', 'sent', 'paid', 100, 'NOK', '2026-10-02 12:00:00')");
$db->exec("INSERT INTO sales_orders_items VALUES
    ('oi1', 'o1', 'p1', 'Sjampo'),
    ('oi2', 'o2', 'p2', 'Balsam'),
    ('oi3', 'o-c2', 'p-c2', 'Annen vare')");

// Unified ledger: cash, kontant, vipps, stripe, NULL, plus another company's cash
$db->exec("INSERT INTO unified_ledger VALUES
    ('l-cash', 'ORD-001', 'c1', 'sales', 'product', 'p1', 'Kontantsalg', 1, 250, 'Ola', 'cash', 'completed', 'active', '2026-10-01 12:00:00'),
    ('l-kontant', 'ORD-002', 'c1', 'sales', 'product', 'p2', 'Kontant NO', 2, 440, 'Kari', ' Kontant ', 'completed', 'active', '2026-10-02 12:00:00'),
    ('l-vipps', 'ORD-003', 'c1', 'sales', 'product', 'p1', 'Vipps-salg', 1, 250, 'Per', 'vipps', 'completed', 'active', '2026-10-03 12:00:00'),
    ('l-null', 'ORD-004', 'c1', 'sales', 'product', 'p1', 'Ukjent metode', 1, 250, 'Lise', NULL, 'completed', 'active', '2026-10-04 12:00:00'),
    ('l-c2', 'ORD-999', 'c2', 'sales', 'product', 'p-c2', 'Annen kontant', 1, 100, 'Bo', 'cash', 'completed', 'active', '2026-10-04 12:00:00')");

$service = new PortalCompanyDataCleanup($db);

// 1. Overview checks
$overview = $service->overview('c1');
check($overview['categories']['services']['count'] === 2, 'Expected 2 services for c1');
check($overview['categories']['products']['count'] === 2, 'Expected 2 products for c1');
check($overview['categories']['memberships']['count'] === 1, 'Expected 1 membership for c1');
check($overview['categories']['rentals']['count'] === 1, 'Expected 1 rental for c1');
check($overview['categories']['orders']['count'] === 2, 'Expected 2 orders for c1');
check($overview['categories']['ledger_cash']['count'] === 2, 'Expected only 2 cash/kontant ledger rows for c1');
$ledgerIds = array_column($overview['categories']['ledger_cash']['items'], 'id');
check(in_array('l-cash', $ledgerIds, true) && in_array('l-kontant', $ledgerIds, true), 'Both cash and kontant must be listed');
check(!in_array('l-vipps', $ledgerIds, true) && !in_array('l-null', $ledgerIds, true), 'Non-cash ledger rows must never be listed');

// 2. Deleting a specific product cleans up stock, transactions, cart, output_products, and nulls order_items.product_id without breaking the order
$res = $service->delete('c1', 'products', 'selected', ['p1', 'p-c2']); // p-c2 belongs to c2 and must be ignored
check($res['deleted'] === 1, 'Only c1 product p1 should be deleted');
check((int)$db->query("SELECT COUNT(*) FROM sales_products WHERE id = 'p-c2'")->fetchColumn() === 1, 'c2 product must remain untouched');
check((int)$db->query("SELECT COUNT(*) FROM sales_products_stock WHERE product_id = 'p1'")->fetchColumn() === 0, 'Stock for p1 must be removed');
check((int)$db->query("SELECT COUNT(*) FROM sales_transactions WHERE sales_product_id = 'p1'")->fetchColumn() === 0, 'Sales transactions for p1 must be removed');
check((int)$db->query("SELECT COUNT(*) FROM output_products WHERE id = 'op-p1'")->fetchColumn() === 0, 'Output product for p1 must be removed');
check((int)$db->query("SELECT COUNT(*) FROM sales_cart WHERE id = 'cart1'")->fetchColumn() === 0, 'Cart row for op-p1 must be removed');
check($db->query("SELECT product_id FROM sales_orders_items WHERE id = 'oi1'")->fetchColumn() === null, 'Order item product_id must be nulled cleanly');

// 3. Deleting a specific sent order removes the order and its items
$res = $service->delete('c1', 'orders', 'selected', ['o1', 'o-c2']);
check($res['deleted'] === 1, 'Sent order o1 should be deleted');
check((int)$db->query("SELECT COUNT(*) FROM sales_orders_items WHERE order_id = 'o1'")->fetchColumn() === 0, 'Order items for o1 must be deleted');
check((int)$db->query("SELECT COUNT(*) FROM sales_orders WHERE id = 'o-c2'")->fetchColumn() === 1, 'c2 order must remain untouched');

// 4. Deleting all remaining orders for c1
$res = $service->delete('c1', 'orders', 'all');
check($res['deleted'] === 1, 'Remaining c1 order o2 should be deleted');
check((int)$db->query("SELECT COUNT(*) FROM sales_orders WHERE company_id = 'c1'")->fetchColumn() === 0, 'All c1 orders should be gone');

// 5. Attempting to delete non-cash ledger row by explicit ID must delete 0 rows
$res = $service->delete('c1', 'ledger_cash', 'selected', ['l-vipps', 'l-null', 'l-c2']);
check($res['deleted'] === 0, 'Non-cash and cross-company ledger rows must never be deleted');

// 6. Deleting one selected cash ledger row, then deleting all remaining cash ledger rows
$res = $service->delete('c1', 'ledger_cash', 'selected', ['l-cash']);
check($res['deleted'] === 1, 'Selected cash ledger row should be deleted');
$res = $service->delete('c1', 'ledger_cash', 'all');
check($res['deleted'] === 1, 'Remaining kontant ledger row should be deleted');
check((int)$db->query("SELECT COUNT(*) FROM unified_ledger WHERE id IN ('l-vipps', 'l-null', 'l-c2')")->fetchColumn() === 3, 'Vipps, NULL, and c2 ledger rows must remain intact');

// 7. Bulk delete all remaining catalog categories (services, products, memberships, rentals)
$res = $service->delete('c1', 'all_catalog', 'all');
check($res['deleted'] === 5, 'Expected 2 services + 1 product + 1 membership + 1 rental deleted (got ' . $res['deleted'] . ')');
check((int)$db->query("SELECT COUNT(*) FROM reservation_service_bookings WHERE id = 'sb1'")->fetchColumn() === 0, 'Service booking for c1 must be removed');
check((int)$db->query("SELECT COUNT(*) FROM membership_members WHERE company_id = 'c1'")->fetchColumn() === 0, 'Membership members for c1 must be removed');
check((int)$db->query("SELECT COUNT(*) FROM rental_schedule WHERE company_id = 'c1'")->fetchColumn() === 0, 'Rental schedule for c1 must be removed');
// Verify c2 is completely untouched across all tables
check((int)$db->query("SELECT COUNT(*) FROM reservation_services WHERE company_id = 'c2'")->fetchColumn() === 1, 'c2 service untouched');
check((int)$db->query("SELECT COUNT(*) FROM membership_plans WHERE company_id = 'c2'")->fetchColumn() === 1, 'c2 membership untouched');
check((int)$db->query("SELECT COUNT(*) FROM rental_objects WHERE company_id = 'c2'")->fetchColumn() === 1, 'c2 rental untouched');
check((int)$db->query("SELECT COUNT(*) FROM sales_cart WHERE id = 'cart2'")->fetchColumn() === 1, 'c2 cart untouched');

// 8. Validation checks
expectInvalid(fn() => $service->delete('c1', 'invalid_cat', 'all'), 'Invalid category rejected');
expectInvalid(fn() => $service->delete('c1', 'services', 'selected', []), 'Empty selection rejected');
expectInvalid(fn() => $service->overview('non-existent'), 'Unknown company rejected');

// 9. Singular rental_object & missing optional tables resilience
$db2 = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db2->exec('CREATE TABLE tenant_companies (id TEXT PRIMARY KEY)');
$db2->exec('CREATE TABLE rental_object (id TEXT PRIMARY KEY, company_id TEXT, object_name TEXT, rental_price REAL)');
$db2->exec("INSERT INTO tenant_companies VALUES ('c1')");
$db2->exec("INSERT INTO rental_object VALUES ('r1', 'c1', 'Kano', 300)");
$svc2 = new PortalCompanyDataCleanup($db2);
$ov2 = $svc2->overview('c1');
check($ov2['categories']['rentals']['available'] === true && $ov2['categories']['rentals']['count'] === 1, 'Singular rental_object supported');
check($ov2['categories']['services']['available'] === false, 'Missing tables report available=false cleanly');
check($svc2->delete('c1', 'rentals', 'all')['deleted'] === 1, 'Deleting from singular rental_object works');

echo "PASS company data cleanup: {$checks} checks passed.\n";
