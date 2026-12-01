<?php
declare(strict_types=1);

require __DIR__ . '/MockAssistantProvider.php';
require __DIR__ . '/../backend/assistant/AssistantConversation.php';

$database = getenv('AUTOMOBILE_TEST_DB');
$password = getenv('AUTOMOBILE_TEST_PASSWORD');
if (!is_string($database) || preg_match('/^automobile_ai_test_([a-f0-9]{12})$/D', $database, $match) !== 1
    || !is_string($password) || preg_match('/^[a-f0-9]{48}$/D', $password) !== 1) {
    throw new RuntimeException('Run through the disposable local MySQL harness.');
}
$pdo = new PDO("mysql:host=127.0.0.1;port=33317;dbname=$database;charset=utf8mb4", 'ai_test_' . $match[1], $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$tools = new InventoryTools(new PublicInventory($pdo, 25));

// Use the original amount and comparator independently of PHP's cent adjustment.
$oracle = static function (string $predicate, array $amounts) use ($pdo): array {
    $query = $pdo->prepare("SELECT id, title, make, model, year, mileage, fuel_type, transmission, engine_cc,
        color, vehicle_condition, CAST(price AS CHAR) AS price, status, cover_key
        FROM assistant_public_vehicles WHERE $predicate ORDER BY sort_order DESC, id DESC LIMIT 25");
    $query->execute($amounts);
    $images = $pdo->prepare('SELECT id FROM assistant_public_images WHERE vehicle_id = ? ORDER BY sort_order ASC, id ASC LIMIT 6');
    $rows = $query->fetchAll();
    foreach ($rows as &$row) {
        $images->execute([$row['id']]);
        $row['priceCurrency'] = 'LKR';
        $row['coverUrl'] = $row['cover_key'] === null ? null : '/backend/api/assistant-media.php?cover=' . $row['id'];
        $row['galleryUrls'] = array_map(static fn ($id) => '/backend/api/assistant-media.php?image=' . $id,
            $images->fetchAll(PDO::FETCH_COLUMN));
        unset($row['cover_key']);
    }
    return $rows;
};

$cases = [
    ['strict explicit LKR', 'What vehicles are under LKR 10,000,000?', 'en', 'price < ?', ['10000000.00']],
    ['inclusive explicit LKR', 'Show vehicles up to LKR 10000000.', 'en', 'price <= ?', ['10000000.00']],
    ['strict lakhs', 'Show cars below 100 lakhs.', 'en', 'price < ?', ['10000000.00']],
    ['inclusive millions', 'Show cars at most 10 million.', 'en', 'price <= ?', ['10000000.00']],
    ['strict lower', 'Show cars above LKR 10 million.', 'en', 'price > ?', ['10000000.00']],
    ['inclusive lower', 'Show cars at least LKR 10 million.', 'en', 'price >= ?', ['10000000.00']],
    ['exact budget', 'Show cars exactly LKR 10 million.', 'en', 'price = ?', ['10000000.00']],
    ['inclusive range', 'Show cars between LKR 7 and 8 million inclusive.', 'en', 'price BETWEEN ? AND ?', ['7000000.00', '8000000.00']],
    ['Sinhala strict', 'ලක්ෂ 100කට අඩුවෙන් තියෙන වාහන මොනවාද?', 'si', 'price < ?', ['10000000.00']],
    ['Sinhala inclusive', 'රුපියල් මිලියන 10 හෝ ඊට අඩු වාහන මොනවාද?', 'si', 'price <= ?', ['10000000.00']],
    ['Singlish strict', 'Laksha 100 ta aduwen cars monawada thiyenne?', 'singlish', 'price < ?', ['10000000.00']],
    ['Singlish inclusive', 'Laksha 100 ho aduwen cars monawada thiyenne?', 'singlish', 'price <= ?', ['10000000.00']],
    ['mixed strict', 'ලක්ෂ 100ට අඩු cars ටික show කරන්න.', 'mixed', 'price < ?', ['10000000.00']],
    ['mixed inclusive', 'LKR 10M හෝ ඊට අඩුවෙන් cars show කරන්න.', 'mixed', 'price <= ?', ['10000000.00']],
    ['empty ceiling', 'Show vehicles under LKR 1,000,000.', 'en', 'price < ?', ['1000000.00']],
    ['bare full amount', 'what are the vehicles under 10000000', 'en', null, []],
    ['bare English', 'My budget is 100. What can I get?', 'en', null, []],
    ['bare Sinhala', 'මගේ වියදම් සීමාව 100යි. මොනවාද තියෙන්නේ?', 'si', null, []],
    ['bare Singlish', 'Budget eka 100. Monawada ganna puluwan?', 'singlish', null, []],
    ['bare mixed', 'මගේ budget එක 100.', 'mixed', null, []],
    ['known lakh unit follow-up', 'Show cars under 100.', 'en', 'price < ?', ['10000000.00'],
        ['max_price' => '12000000.00'], ['budgetUnit' => 'lakh']],
    ['unrequested extra lower bound', 'Show cars up to LKR 10 million.', 'en', 'price <= ?', ['10000000.00'],
        ['min_price' => '9000000.00', 'max_price' => '10000000.00']],
    ['unrequested follow-up widening', 'Show automatic ones only.', 'en',
        "price <= ? AND transmission = 'Automatic'", ['10000000.00'],
        ['max_price' => '12000000.00', 'transmission' => 'Automatic'],
        ['filters' => ['max_price' => '10000000.00'], 'budgetUnit' => 'million']],
];
if (($argv[1] ?? '') === 'budget-protection') {
    $saved = ['filters' => ['make' => 'Toyota', 'max_price' => '10000000.00'], 'budgetUnit' => 'million'];
    $automatic = ['filters' => ['make' => 'Toyota', 'max_price' => '10000000.00', 'transmission' => 'Automatic'], 'budgetUnit' => 'million'];
    $honda = ['filters' => ['make' => 'Honda', 'max_price' => '10000000.00', 'transmission' => 'Automatic'], 'budgetUnit' => 'million'];
    $cases = [
        ['unrequested maximum', 'Show available cars.', 'en', '1=1', [], ['max_price' => '1.00']],
        ['unrequested reduction', 'Show available cars.', 'en', "price <= ? AND make = 'Toyota'", ['10000000.00'],
            ['max_price' => '1.00'], $saved],
        ['change existing minimum', 'Show available cars.', 'en', 'price >= ?', ['10000000.00'],
            ['min_price' => '1.00'], ['filters' => ['min_price' => '10000000.00']]],
        ['unauthorized budget removal', 'Show automatic ones only.', 'en',
            "price <= ? AND make = 'Toyota' AND transmission = 'Automatic'", ['10000000.00'],
            ['transmission' => 'Automatic'], $saved, ['max_price']],
        ['strict despite inclusive proposal', 'Show cars under LKR 10 million.', 'en', 'price < ?', ['10000000.00'],
            ['max_price' => '10000000.00']],
        ['inclusive despite strict proposal', 'Show cars up to LKR 10 million.', 'en', 'price <= ?', ['10000000.00'],
            ['max_price' => '9999999.99']],
        ['explicit increase', 'Increase the budget to 12 million rupees.', 'en',
            "price <= ? AND make = 'Honda' AND transmission = 'Automatic'", ['12000000.00'],
            ['max_price' => '20000000.00'], $honda],
        ['explicit reduction', 'Reduce the budget to LKR 8 million.', 'en',
            "price <= ? AND make = 'Honda' AND transmission = 'Automatic'", ['8000000.00'], [], $honda],
        ['explicit budget removal', 'Remove the budget.', 'en',
            "make = 'Honda' AND transmission = 'Automatic'", [], ['max_price' => '1.00'], $honda],
        ['explicit budget replacement', 'Replace my budget with 8 million rupees.', 'en',
            'price <= ?', ['8000000.00'], ['min_price' => '5000000.00'],
            ['filters' => ['min_price' => '9000000.00', 'max_price' => '11000000.00']]],
        ['follow-up transmission and make injection', 'Show automatic ones only.', 'en',
            "price <= ? AND make = 'Toyota' AND transmission = 'Automatic'", ['10000000.00'],
            ['make' => 'Honda', 'transmission' => 'Automatic'], $saved],
        ['follow-up make', 'What about Honda?', 'en',
            "price <= ? AND make = 'Honda' AND transmission = 'Automatic'", ['10000000.00'],
            ['make' => 'Honda', 'transmission' => 'Manual'], $automatic],
        ['follow-up mileage', 'Show cars with at most 20,000 km.', 'en',
            "price <= ? AND make = 'Honda' AND transmission = 'Automatic' AND mileage <= ?", ['10000000.00', 20000],
            ['max_mileage' => 20000, 'max_price' => '12000000.00'], $honda],
        ['simultaneous mixed changes', 'Honda automatic cars LKR 8 millionට අඩු show කරන්න.', 'mixed',
            "price < ? AND make = 'Honda' AND transmission = 'Automatic'", ['8000000.00'],
            ['make' => 'Honda', 'transmission' => 'Automatic', 'max_price' => '10000000.00'], $saved],
        ['invented feature filters', 'Show available cars.', 'en', '1=1', [],
            ['make' => 'Honda', 'model' => 'Fit', 'year' => 2020, 'max_mileage' => 100, 'fuel_type' => 'Electric',
                'transmission' => 'Automatic', 'engine_cc' => 101, 'vehicle_condition' => 'Used', 'color' => 'Blue']],
        ['incompatible saved floor', 'Show cars under LKR 8 million.', 'en', null, [], [], ['filters' => ['min_price' => '9000000.00']]],
        ['ambiguous multiple price units', 'Show cars for 10 million or 20 lakhs.', 'en', null, []],
        ['unspecified budget change', 'Increase my budget.', 'en', null, [], [], $saved],
        ['relative budget change needs absolute amount', 'Raise the budget by 2 million.', 'en', null, [], [], $saved],
        ['negative wording preserves ceiling', 'No budget increase please.', 'en',
            "price <= ? AND make = 'Toyota'", ['10000000.00'], ['max_price' => '12000000.00'], $saved, ['max_price']],
        ['year range rejects extra exact year', 'Show 2020 to 2022 manufacture years.', 'en',
            'year BETWEEN 2020 AND 2022', [], ['min_year' => 2020, 'max_year' => 2022, 'year' => 2020]],
        ['chain begins', 'Show Toyota cars up to LKR 10 million.', 'en', "price <= ? AND make = 'Toyota'",
            ['10000000.00'], ['make' => 'Toyota', 'max_price' => '20000000.00'], [], [], true],
        ['chain narrows transmission', 'Show automatic ones only.', 'en',
            "price <= ? AND make = 'Toyota' AND transmission = 'Automatic'", ['10000000.00'],
            ['transmission' => 'Automatic', 'max_price' => '12000000.00'], [], [], true],
        ['chain changes make', 'What about Honda?', 'en',
            "price <= ? AND make = 'Honda' AND transmission = 'Automatic'", ['10000000.00'],
            ['make' => 'Honda'], [], [], true],
        ['chain increases budget', 'Increase the budget to 12 million rupees.', 'en',
            "price <= ? AND make = 'Honda' AND transmission = 'Automatic'", ['12000000.00'],
            [], [], [], true],
    ];
}
$failures = 0;
$chainState = [];
foreach ($cases as $case) {
    [$name, $message, $language, $predicate, $amounts] = $case;
    $state = ($case[8] ?? false) ? $chainState : ($case[6] ?? []);
    $arguments = $case[5] ?? [];
    $observed = [];
    $provider = new MockAssistantProvider($predicate === null ? [] : [
        MockAssistantProvider::tools([MockAssistantProvider::call('search_vehicles', $arguments)], $case[7] ?? []),
        static function (array $request) use (&$observed, $language): array {
            $observed = $request['toolRounds'][0][0]['arguments'];
            return MockAssistantProvider::final($language);
        },
    ]);
    $expected = $predicate === null ? [] : $oracle($predicate, $amounts);
    try {
        $chat = new AssistantConversation($provider, $tools,
            ['maxToolResults' => 25, 'maxConversationTurns' => 6, 'maxOutputTokens' => 400]);
        $reply = $chat->reply($message, $state, hrtime(true) + 5_000_000_000);
        if ($reply['vehicles'] !== $expected || $reply['clarificationRequired'] !== ($predicate === null)
            || $reply['language'] !== $language) {
            throw new RuntimeException('reply differs from expected rows, clarification, or language');
        }
        foreach ($expected as $row) {
            if (!str_contains($reply['message'], LkrPrice::display($row['price']))) {
                throw new RuntimeException('exact price missing from the grounded reply');
            }
        }
        if ($predicate !== null && $expected === [] && $reply['message'] === '') {
            throw new RuntimeException('no empty-result message');
        }
        if ($case[8] ?? false) {
            $chainState = $state;
        }
        echo "PASS $name ", json_encode(['cards' => count($expected), 'effective' => $observed]), "\n";
    } catch (Throwable $error) {
        $failures++;
        $actualIds = array_column($reply['vehicles'] ?? [], 'id');
        $expectedIds = array_column($expected, 'id');
        echo "FAIL $name ", json_encode(['reason' => $error->getMessage(), 'effective' => $observed,
            'actualCount' => count($actualIds), 'expectedCount' => count($expectedIds),
            'extraIds' => array_values(array_diff($actualIds, $expectedIds)),
            'missingIds' => array_values(array_diff($expectedIds, $actualIds))]), "\n";
    }
    unset($reply);
}
echo count($cases) - $failures, '/', count($cases), " budget audit cases passed.\n";
if (($argv[1] ?? '') === 'budget-protection') {
    foreach (['get_vehicle_details' => ['id' => 104], 'compare_vehicles' => ['ids' => [101, 104]]] as $tool => $arguments) {
        $provider = new MockAssistantProvider([MockAssistantProvider::tools([MockAssistantProvider::call($tool, $arguments)])]);
        $chat = new AssistantConversation($provider, $tools,
            ['maxToolResults' => 25, 'maxConversationTurns' => 6, 'maxOutputTokens' => 400]);
        $state = ['filters' => ['max_price' => '10000000.00'], 'listingIds' => [101, 104]];
        try {
            $chat->reply('Show automatic ones only.', $state, hrtime(true) + 5_000_000_000);
            $failures++;
            echo "FAIL $tool bypassed the customer budget\n";
        } catch (AssistantFailure $error) {
            if ($error->validationReason === 'listing_outside_customer_budget') {
                echo "PASS $tool cannot bypass an active budget\n";
            } else {
                throw $error;
            }
        }
    }
    foreach (['get_vehicle_details' => ['id' => 104], 'compare_vehicles' => ['ids' => [101, 104]]] as $tool => $arguments) {
        $provider = new MockAssistantProvider([MockAssistantProvider::tools([MockAssistantProvider::call($tool, $arguments)])]);
        $chat = new AssistantConversation($provider, $tools,
            ['maxToolResults' => 25, 'maxConversationTurns' => 6, 'maxOutputTokens' => 400]);
        $state = ['listingIds' => [101]];
        try {
            $chat->reply('Show cars below LKR 104 lakh.', $state, hrtime(true) + 5_000_000_000);
            $failures++;
            echo "FAIL $tool accepted an invented listing ID\n";
        } catch (AssistantFailure $error) {
            if ($error->validationReason !== 'listing_not_requested') {
                throw $error;
            }
            echo "PASS $tool rejects a provider-invented listing ID\n";
        }
    }
}
exit($failures === 0 ? 0 : 1);
