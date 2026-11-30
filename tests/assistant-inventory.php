<?php
declare(strict_types=1);

require __DIR__ . '/../backend/assistant/config.php';
require __DIR__ . '/../backend/assistant/PublicInventory.php';

function check(bool $condition, string $name): void
{
    if (!$condition) {
        throw new RuntimeException("FAIL: $name");
    }
    echo "PASS: $name\n";
}

function denied(PDO $db, string $sql): bool
{
    try {
        $db->exec($sql);
    } catch (PDOException $error) {
        return ($error->errorInfo[1] ?? null) === 1142;
    }
    return false;
}

putenv('AUTOMOBILE_LOCAL_API=1');
$db = assistantPdo();
$inventory = new PublicInventory($db, 2);
$rows = $inventory->available(2);
check(count($rows) === 1 && $rows[0]['title'] === 'Demo Toyota Aqua'
    && $rows[0]['status'] === 'available', 'Real MySQL retrieval excludes reserved stock');
check($inventory->available(1) === $rows && $rows[0]['price'] === '8750000.00'
    && $rows[0]['priceCurrency'] === 'LKR', 'Result limit and exact decimal price');
check($rows[0]['coverUrl'] === null && $rows[0]['galleryUrls'] === []
    && !str_contains(json_encode($rows, JSON_THROW_ON_ERROR), 'uploads')
    && !array_key_exists('description', $rows[0]), 'Generic demo image suppressed and public projection preserved');
try {
    $inventory->available(3);
    check(false, 'Excessive limit rejected');
} catch (InvalidArgumentException) {
    check(true, 'Excessive limit rejected');
}

$grants = $db->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
sort($grants);
check($grants === [
    'GRANT SELECT ON `automobile_local`.`assistant_public_images` TO `automobile_ai_reader`@`127.0.0.1`',
    'GRANT SELECT ON `automobile_local`.`assistant_public_vehicles` TO `automobile_ai_reader`@`127.0.0.1`',
    'GRANT USAGE ON *.* TO `automobile_ai_reader`@`127.0.0.1`',
], 'Only two view SELECT grants, no DDL privileges');
foreach (['customers', 'invoices', 'invoice_payments', 'quotations', 'users', 'investors', 'cashbook_expenses',
    'expenses', 'agreements', 'documents', 'invoice_documents', 'vehicles', 'website_leads', 'inquiries',
    'sale_vehicles', 'sale_vehicle_images'] as $table) {
    check(denied($db, "SELECT 1 FROM $table LIMIT 0"), "$table denied");
}
check(denied($db, 'INSERT INTO sale_vehicles (id) SELECT 0 WHERE 1=0'), 'INSERT denied');
check(denied($db, 'UPDATE sale_vehicles SET id=id WHERE 1=0'), 'UPDATE denied');
check(denied($db, 'DELETE FROM sale_vehicles WHERE 1=0'), 'DELETE denied');

$fixture = new PDO('sqlite::memory:', options: [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$fixture->exec("CREATE TABLE assistant_public_vehicles AS SELECT 1 AS id, 'පරීක්ෂණ වාහනය' AS title,
    NULL AS make, NULL AS model, NULL AS year, NULL AS mileage, NULL AS fuel_type, NULL AS transmission,
    NULL AS engine_cc, NULL AS color, NULL AS vehicle_condition, '12345678.90' AS price,
    'available' AS status, 'backend/uploads/documents/private.png' AS cover_key, 1 AS sort_order WHERE 0");
$fixture->exec('CREATE TABLE assistant_public_images (id INTEGER, vehicle_id INTEGER, image_key TEXT, sort_order INTEGER)');
$mock = new PublicInventory($fixture, 2);
check($mock->available(2) === [], 'Empty inventory returns empty list');
$fixture->exec("INSERT INTO assistant_public_vehicles VALUES
    (1, 'පරීක්ෂණ වාහනය', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL,
    '12345678.90', 'available', 'backend/uploads/documents/private.png', 1)");
$fixture->exec("INSERT INTO assistant_public_images VALUES (1, 1, 'backend/uploads/documents/private.png', 1)");
$row = $mock->available(1)[0];
check($row['title'] === 'පරීක්ෂණ වාහනය' && $row['make'] === null && $row['engine_cc'] === null
    && $row['coverUrl'] === null && $row['galleryUrls'] === [] && $row['price'] === '12345678.90',
    'Sinhala and nulls preserved, private media paths suppressed');
$fixture->exec("UPDATE assistant_public_vehicles SET cover_key = 'backend/uploads/sale_vehicles/test.png' WHERE id = 1");
$fixture->exec("INSERT INTO assistant_public_images VALUES (2, 1, 'backend/uploads/sale_vehicles/detail.png', 2)");
$row = $mock->available(1)[0];
check($row['coverUrl'] === '/backend/api/assistant-media.php?cover=1'
    && $row['galleryUrls'] === ['/backend/api/assistant-media.php?image=2'], 'Approved media still uses opaque public URLs');
putenv('AUTOMOBILE_LOCAL_API');
putenv('AI_DB_HOST');
putenv('AI_DB_NAME');
putenv('AI_DB_PASSWORD');
try {
    assistantPdo();
    check(false, 'Missing DB configuration fails closed');
} catch (RuntimeException $error) {
    check($error->getMessage() === 'Assistant DB configuration required', 'Missing DB configuration fails closed');
}
