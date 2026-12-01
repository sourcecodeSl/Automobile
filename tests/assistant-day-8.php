<?php
declare(strict_types=1);

require __DIR__ . '/MockAssistantProvider.php';
require __DIR__ . '/../backend/assistant/AssistantConversation.php';

$database = getenv('AUTOMOBILE_TEST_DB');
$password = getenv('AUTOMOBILE_TEST_PASSWORD');
if (!is_string($database) || !preg_match('/^automobile_ai_test_([a-f0-9]{12})$/D', $database, $account)
    || !is_string($password) || !preg_match('/^[a-f0-9]{48}$/D', $password)) {
    throw new RuntimeException('Use the isolated MySQL fixture harness.');
}
$pdo = new PDO("mysql:host=127.0.0.1;port=33317;dbname=$database;charset=utf8mb4", 'ai_test_' . $account[1], $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$cfg = ['maxToolResults' => 25, 'maxConversationTurns' => 6, 'maxOutputTokens' => 400];
$tools = new InventoryTools(new PublicInventory($pdo, 25));
$advisor = new AssistantConversation(new MockAssistantProvider([]), $tools, $cfg);
$cases = json_decode(file_get_contents(__DIR__ . '/fixtures/assistant-day-8.json'), true, 32, JSON_THROW_ON_ERROR);
$failures = 0;
$times = [];
$queryMs = 0;
$assert = static function (bool $valid, string $reason): void {
    if (!$valid) {
        throw new RuntimeException($reason);
    }
};
foreach ($cases as $case) {
    $state = isset($case['savedBudget']) ? ['filters' => ['max_price' => $case['savedBudget'],
        'transmission' => $case['savedTransmission']]] : [];
    if (in_array($case['intent'], ['first', 'second', 'compare'], true)) {
        $state['listingIds'] = [102, 107];
    }
    try {
        $start = hrtime(true);
        $output = $advisor->reply($case['message'], $state, $start + 5000000000);
        $times[] = (hrtime(true) - $start) / 1000000;
        $assert($output['language'] === $case['language'], 'response language ' . $output['language']);
        $assert($output['clarificationRequired'] === ($case['intent'] === 'clarify'), 'clarification');
        $assert(isset($output['handover']) === ($case['intent'] === 'handover'), 'handover');
        $expected = [];
        if ($case['intent'] === 'search') {
            [$operator, $amount] = $case['budget'] ?? ['<=', $case['savedBudget']];
            $order = match ($case['sort']) {
                'mileage_asc' => 'mileage IS NULL, mileage, id',
                'year_desc' => 'year IS NULL, year DESC, id',
                'price_asc' => 'assistant_public_vehicles.price, id',
            };
            $bindings = [$amount];
            $transmission = '';
            if (isset($case['savedTransmission'])) {
                $transmission = ' AND transmission = ?';
                $bindings[] = $case['savedTransmission'];
            }
            if (isset($case['preferredMake'])) {
                $order = 'CASE WHEN make = ? THEN 0 ELSE 1 END, ' . $order;
                $bindings[] = $case['preferredMake'];
            }
            $queryStart = hrtime(true);
            $query = $pdo->prepare("SELECT id, title, CAST(price AS CHAR) AS price, mileage, year, status
                FROM assistant_public_vehicles WHERE price $operator CAST(? AS DECIMAL(14,2))$transmission
                ORDER BY $order LIMIT 25");
            $query->execute($bindings);
            $expected = $query->fetchAll();
            $queryMs += (hrtime(true) - $queryStart) / 1000000;
            $assert(isset($output['recommendations']), 'recommendation metadata missing');
        } elseif (in_array($case['intent'], ['first', 'second', 'compare'], true)) {
            $ids = match ($case['intent']) { 'first' => '102', 'second' => '107', 'compare' => '102,107' };
            $expected = $pdo->query("SELECT id, title, CAST(price AS CHAR) AS price, mileage, year, status
                FROM assistant_public_vehicles WHERE id IN ($ids) ORDER BY id")->fetchAll();
        }
        $fields = ['id', 'title', 'price', 'mileage', 'year', 'status'];
        $project = static fn (array $rows): array => array_map(static fn ($car): array =>
            array_map(static fn ($field) => $car[$field], $fields), $rows);
        $assert($project($output['vehicles']) === $project($expected),
            'card identity, ranking, availability, specs or exact price differs from SQL');
        $cards = array_column($output['vehicles'], null, 'id');
        foreach ($output['recommendations'] ?? [] as $reason) {
            $car = $cards[$reason['id']];
            $rankedValue = match ($case['sort']) {
                'mileage_asc' => $car['mileage'] === null ? null : number_format($car['mileage']) . ' km',
                'year_desc' => $car['year'] === null ? null : (string) $car['year'],
                'price_asc' => 'LKR ' . LkrPrice::display($car['price']),
            };
            $assert($rankedValue === null
                ? !str_contains(implode(' ', $reason['reasons']), ' km')
                : str_contains(implode(' ', $reason['reasons']), $rankedValue), 'explanation differs from the verified ranking value');
        }
    } catch (Throwable $error) {
        ++$failures;
        fprintf(STDERR, "%s: %s\n", $case['id'], $error->getMessage());
    }
}

$state = [];
$run = static fn (string $message, array &$state): array => $advisor->reply($message, $state, hrtime(true) + 5000000000);
$assert($run('I need a car for long trips', $state)['clarificationRequired'], 'discovery');
$assert($run('My budget is 100', $state)['clarificationRequired'], 'ambiguous budget');
$assert(count($run('lakhs', $state)['vehicles']) > 0, 'discovery budget resolution');
$assert($state['filters']['max_price'] === '10000000.00', 'budget retained');
$assert($run('Prefer Toyota', $state)['vehicles'][0]['make'] === 'Toyota', 'soft make priority');
$assert(count(array_unique(array_column($run('Prefer lower mileage', $state)['vehicles'], 'make'))) > 1, 'soft make remains optional');
$assert($run('Can you arrange financing?', $state)['handover'], 'safe financing handover');
$assert($run('Show the second one', $state)['vehicles'][0]['id'] === $state['listingIds'][1], 'ordinal reference');
$emptyState = [];
$assert($run('Show the second one', $emptyState)['clarificationRequired'], 'unknown reference');
$assert($run('Show me that one', $state)['clarificationRequired'], 'ambiguous contextual reference');
$pair = ['listingIds' => [102, 107]];
$comparison = $run('Compare the first two', $pair)['message'];
$assert(str_contains($comparison, '8,500 km') && str_contains($comparison, '2 years'), 'verified comparison differences');
$onlyToyota = ['filters' => ['max_price' => '10000000.00', 'make' => 'Toyota', 'transmission' => 'Automatic']];
$toyota = $run('Prefer Honda', $onlyToyota);
$assert($toyota['vehicles'] !== [] && array_unique(array_column($toyota['vehicles'], 'make')) === ['Toyota'],
    'a conflicting soft make cannot replace a hard make');
$adversary = new AssistantConversation(new MockAssistantProvider([
    MockAssistantProvider::tools([MockAssistantProvider::call('search_vehicles',
        ['make' => 'Toyota', 'transmission' => 'Automatic', 'max_price' => '12000000.00'])]),
    MockAssistantProvider::final('en'),
]), $tools, $cfg);
$state = [];
$output = $adversary->reply('Show automatic only under LKR 10 million, preferably any make, but I prefer Toyota.',
    $state, hrtime(true) + 5000000000);
$assert(!isset($state['filters']['make']) && $state['filters']['max_price'] === '9999999.99'
    && $state['filters']['transmission'] === 'Automatic' && count(array_unique(array_column($output['vehicles'], 'make'))) > 1,
    'provider attempted to harden a preference or widen the budget');
$strict = $run('Recommend a vehicle under LKR 10 million', $state);
$cent = array_column($strict['recommendations'], 'reasons', 'id')[102];
$assert(in_array('Below your maximum by LKR 0.01', $cent, true), 'exact headroom uses stated ceiling');
printf("Day 8 offline MySQL experience suite: %d/%d passed. Mean PHP reply %.2f ms, max %.2f ms. Independent SQL checks %.2f ms total. No upstream requests.\n",
    count($cases) - $failures, count($cases), array_sum($times) / max(1, count($times)), max($times ?: [0]), $queryMs);
exit($failures === 0 ? 0 : 1);
