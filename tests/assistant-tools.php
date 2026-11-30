<?php
declare(strict_types=1);

require __DIR__ . '/../backend/assistant/InventoryTools.php';

function same(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('FAIL: ' . $label . ' (expected ' . json_encode($expected)
            . ', got ' . json_encode($actual) . ')');
    }
}

function data(InventoryTools $tools, string $name, array $args = []): mixed
{
    $result = $tools->execute($name, $args);
    if (!array_key_exists('data', $result)) {
        throw new RuntimeException('Tool returned an error: ' . $name . ' / ' . $result['error']['code']);
    }
    return $result['data'];
}

$dbName = getenv('AUTOMOBILE_TEST_DB');
$password = getenv('AUTOMOBILE_TEST_PASSWORD');
if (!is_string($dbName) || !preg_match('/^automobile_ai_test_([a-f0-9]{12})$/D', $dbName, $name)
    || !is_string($password) || !preg_match('/^[a-f0-9]{48}$/D', $password)) {
    throw new RuntimeException('Run through tests/run-assistant-tools.cjs');
}
$db = new PDO("mysql:host=127.0.0.1;port=33317;dbname=$dbName;charset=utf8mb4", 'ai_test_' . $name[1], $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$tools = new InventoryTools(new PublicInventory($db, 25));
$missing = ['id' => 101, 'status' => 'not_available_in_public_inventory'];
$mode = $argv[1] ?? '';
if ($mode === 'status_changed') {
    same($missing, data($tools, 'get_vehicle_availability', ['id' => 101]), 'Status was rechecked');
    same(null, data($tools, 'get_vehicle_details', ['id' => 101]), 'Previously visible details removed');
    $comparison = data($tools, 'compare_vehicles', ['ids' => [101, 102]]);
    same($missing + ['vehicle' => null], $comparison['listings'][0], 'No stale recommendation');
    same([], $comparison['price_differences'], 'Unavailable price excluded');
    echo "PASS: live availability change across fresh tool calls\n";
    exit;
}
if ($mode === 'empty') {
    same([], data($tools, 'search_vehicles'), 'Empty available view');
    same(['count' => 0, 'min_price' => null, 'max_price' => null, 'currency' => 'LKR'],
        data($tools, 'get_inventory_summary'), 'Empty summary');
    same([], data($tools, 'get_available_brands'), 'Empty brands');
    echo "PASS: empty inventory and summaries on MySQL\n";
    exit;
}
same('baseline', $mode, 'Known fixture mode');

$all = data($tools, 'search_vehicles');
same(24, count($all), 'Available inventory count');
same([], array_values(array_intersect(array_column($all, 'id'), [103, 106, 112, 114, 120, 123, 130, 131])),
    'Reserved and sold excluded');
same([101, 102], array_column(data($tools, 'search_vehicles', ['make' => 'tOyOtA', 'model' => 'aQuA']), 'id'),
    'Case-insensitive exact matching');
same([101, 102], array_column(data($tools, 'search_vehicles', ['make' => "\u{00A0}Toyota\u{00A0}", 'model' => 'Aqua']), 'id'),
    'Unicode whitespace trimmed from filter');
same([101], array_column(data($tools, 'search_vehicles',
    ['min_price' => '10000000.00', 'max_price' => '10000000.00']), 'id'), 'Inclusive exact price boundary');
same([102], array_column(data($tools, 'search_vehicles',
    ['make' => 'Toyota', 'model' => 'Aqua', 'max_price' => '9999999.99']), 'id'), 'One-cent separation');
same(104, data($tools, 'search_vehicles', ['make' => 'Toyota', 'sort' => 'price_desc', 'limit' => 1])[0]['id'],
    'Price sorted numerically across digit lengths');
same(117, data($tools, 'get_lowest_priced_vehicles', ['fuel_type' => 'Electric', 'limit' => 1])[0]['id'],
    'Lowest price uses same filters');
same(104, data($tools, 'search_vehicles', ['sort' => 'year_desc', 'limit' => 1])[0]['id'], 'Year sort with deterministic tie');
same(132, array_column(data($tools, 'search_vehicles', ['sort' => 'mileage_asc']), 'id')[23], 'Unknown mileage sorts last');
$unknown = data($tools, 'get_vehicle_details', ['id' => 132]);
same('ඩෙමියෝ', $unknown['model'], 'Unicode model');
same([132], array_column(data($tools, 'search_vehicles', ['model' => 'ඩෙමියෝ']), 'id'), 'Unicode predicate');
same([null, null, null], [$unknown['year'], $unknown['engine_cc'], $unknown['transmission']], 'Null specifications');
same([], data($tools, 'search_vehicles', ['make' => 'Toyota', 'transmission' => 'Manual', 'year' => 2025]),
    'Combined filters never relaxed');
same([], data($tools, 'search_vehicles', ['make' => "' OR 1=1 --"]), 'Binding does not interpret input as SQL');
$detail = data($tools, 'get_vehicle_details', ['id' => 101]);
same('10000000.00', $detail['price'], 'Exact price output');
same('/backend/api/assistant-media.php?cover=101', $detail['coverUrl'], 'Opaque cover');
same(['/backend/api/assistant-media.php?image=1'], $detail['galleryUrls'], 'Opaque gallery');
foreach ([103, 106, 2147483647] as $id) {
    same('not_available_in_public_inventory', data($tools, 'get_vehicle_availability', ['id' => $id])['status'], 'Status privacy');
    same(null, data($tools, 'get_vehicle_details', ['id' => $id]), 'Unavailable details');
}
same(null, data($tools, 'compare_vehicles', ['ids' => [101, 103]])['listings'][1]['vehicle'], 'Comparison hides unavailable facts');
same(['count' => 24, 'min_price' => '4500000.00', 'max_price' => '14200000.00', 'currency' => 'LKR'],
    data($tools, 'get_inventory_summary'), 'Public inventory summary');
same(['min_price' => null, 'max_price' => null, 'currency' => 'LKR'], data($tools, 'get_price_range', ['make' => 'Absent']),
    'Empty price range');
same(9, count($tools->contracts()), 'All registered contracts');
if (str_contains(json_encode($tools->contracts(), JSON_THROW_ON_ERROR), '"handler"')) {
    throw new RuntimeException('Callable handler leaked into external contract');
}
foreach ([
    ['search_vehicles', ['limit' => 26]], ['search_vehicles', ['limit' => '1']],
    ['search_vehicles', ['max_price' => 10000000.00]], ['search_vehicles', ['max_price' => "10.00\n"]],
    ['search_vehicles', ['min_price' => '12.00', 'max_price' => '11.00']],
    ['search_vehicles', ['min_year' => 2026, 'year' => 2025]],
    ['search_vehicles', ['sort' => 'price ASC, id']], ['search_vehicles', ['make' => "\xFF"]],
    ['search_vehicles', ['make' => ' ']], ['search_vehicles', ['sql' => 'SELECT 1']],
    ['get_lowest_priced_vehicles', ['sort' => 'year_desc']], ['get_vehicle_details', []],
    ['get_vehicle_details', ['id' => -1]], ['get_vehicle_details', ['id' => '101']],
    ['get_vehicle_availability', ['id' => 2147483648]], ['compare_vehicles', ['ids' => [101, 101]]],
    ['compare_vehicles', ['ids' => [101, 102, 103, 104, 105]]], ['compare_vehicles', ['ids' => [0 => 101, 2 => 102]]],
] as [$tool, $args]) {
    same('invalid_arguments', $tools->execute($tool, $args)['error']['code'], 'Invalid arguments for ' . $tool);
}
foreach (['query_sql', 'read_file', 'http_fetch', 'update_vehicle'] as $name) {
    same('unknown_tool', $tools->execute($name, [])['error']['code'], 'Unregistered capability rejected');
}
foreach (['SELECT 1 FROM customers LIMIT 0', 'SELECT 1 FROM sale_vehicles LIMIT 0',
    'UPDATE sale_vehicles SET id=id WHERE 1=0', 'DELETE FROM sale_vehicles WHERE 1=0',
    'INSERT INTO sale_vehicles (id) SELECT 0 WHERE 1=0'] as $sql) {
    $denied = false;
    try {
        $db->exec($sql);
    } catch (PDOException $error) {
        $denied = ($error->errorInfo[1] ?? null) === 1142;
    }
    same(true, $denied, 'Disposable reader denied base-table operation');
}
echo "PASS: filters, sorting, bounds, details, comparisons, summaries, media, input validation and MySQL permissions\n";

foreach (['10 million', '10M', '100 lakhs', '100 lakh', '100 laks', 'laksha 100', 'ලක්ෂ 100', 'ලක්ෂ 100ක්',
    '1 crore', 'කෝටියක්', 'koti 1', 'Rs. 10,000,000', 'LKR 10000000', 'LKR 10M'] as $example) {
    same('10000000.00', LkrPrice::normalize($example), 'Equivalent LKR amount: ' . $example);
}
same('8550000.00', LkrPrice::normalize('85.5 lakhs'), 'Fractional lakh');
same('0.01', LkrPrice::normalize('0.0000001 lakh'), 'Smallest cent');
same('0.00', LkrPrice::normalize('Rs 0'), 'Zero amount');
same('999999999999.99', LkrPrice::normalize('LKR 999999999999.99'), 'Max DECIMAL(14,2) amount');
foreach (['100', '100.00', '-1 lakh', 'LKR 1e7', 'USD 10M', '10,00,000 rupees', 'LKR 1.001', 'LKR 1000000000000',
    '100-ish lakh', '0.00000001 lakh', '100 lakh or 90 lakh'] as $bad) {
    try {
        LkrPrice::normalize($bad);
        throw new RuntimeException('Invalid amount accepted');
    } catch (InvalidArgumentException) {
        // Expected rejection.
    }
}
echo "PASS: exact English, Sinhala and Singlish monetary normalization and rejection cases\n";

$cases = json_decode(file_get_contents(__DIR__ . '/fixtures/assistant-multilingual.json'), true, flags: JSON_THROW_ON_ERROR);
same(['en' => 25, 'si' => 25, 'singlish' => 25, 'mixed' => 15], array_count_values(array_column($cases, 'language')),
    'Multilingual distribution');
$calls = 0;
foreach ($cases as $case) {
    $tool = $case['expected_tool'];
    $args = $case['expected_arguments'];
    $facts = $case['required_answer_facts'];
    $label = $case['id'];
    if ($tool === null) {
        same([], $case['expected_fixture_ids'], $label . ' no execution fixture');
        same(null, $args, $label . ' no execution arguments');
        same($case['intent'] === 'ambiguous_budget', $case['clarification_required'], $label . ' clarification annotation');
        continue;
    }
    $result = data($tools, $tool, $args);
    $calls++;
    switch ($tool) {
        case 'get_vehicle_details':
            $ids = [$result['id']];
            $actual = [['id' => $result['id'], 'price' => $result['price'], 'year' => $result['year']]];
            break;
        case 'get_vehicle_availability':
            $ids = $result['status'] === 'available' ? [$result['id']] : [];
            $actual = [$result];
            break;
        case 'compare_vehicles':
            $ids = array_column($result['listings'], 'id');
            $actual = $result['price_differences'];
            break;
        case 'get_available_models':
        case 'get_available_brands':
        case 'get_price_range':
            $ids = array_column(data($tools, 'search_vehicles', array_intersect_key($args, ['make' => true])), 'id');
            $actual = $tool === 'get_price_range' ? [$result] : [['values' => $result]];
            break;
        default:
            $ids = array_column($result, 'id');
            $actual = array_map(fn ($row) => ['id' => $row['id'], 'price' => $row['price']], $result);
    }
    same($case['expected_fixture_ids'], $ids, $label . ' fixture IDs');
    same($facts, $actual, $label . ' tool facts');
}
echo "PASS: " . count($cases) . " multilingual annotations, $calls structured tool executions and "
    . (count($cases) - $calls) . " no-tool annotations\n";
