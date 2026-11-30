<?php
declare(strict_types=1);

require __DIR__ . '/MockAssistantProvider.php';
require __DIR__ . '/../backend/assistant/AssistantConversation.php';
require __DIR__ . '/assistant-day-9-fixture.php';

$pdo = day9FixturePdo();
$cfg = ['maxToolResults' => 25, 'maxConversationTurns' => 6, 'maxOutputTokens' => 400];
$conversation = new AssistantConversation(new MockAssistantProvider([]), new InventoryTools(new PublicInventory($pdo, 25)), $cfg);
$cases = json_decode(file_get_contents(__DIR__ . '/fixtures/assistant-day-9.json'), true, 32, JSON_THROW_ON_ERROR);
$reply = static fn (string $message, array &$state): array => $conversation->reply($message, $state, hrtime(true) + 5000000000);
$assert = static function (bool $passed, string $label): void {
    if (!$passed) {
        throw new RuntimeException($label);
    }
};
if (($argv[1] ?? null) === 'day9_freshness') {
    $state = ['filters' => ['max_price' => '9999999.99'], 'listingIds' => [102, 107]];
    $assert($reply('Show the first listing', $state)['vehicles'] === [], 'reserved former recommendation returned');
    try {
        $reply('Show the second listing', $state);
        throw new RuntimeException('Repriced former recommendation bypassed budget');
    } catch (AssistantFailure $error) {
        $assert($error->validationReason === 'listing_outside_customer_budget', 'wrong repriced-listing failure');
    }
    $fresh = $reply('Recommend options, lower mileage', $state);
    $assert(!array_intersect([102, 107], array_column($fresh['vehicles'], 'id')), 'fresh ranking included stale listing');
    echo "PASS: reserved and repriced listings rechecked before details and reranking.\n";
    exit;
}
$failed = 0;
$latencies = [];
$byLanguage = [];
foreach ($cases as $case) {
    $state = [];
    if ($case['setup'] !== null) {
        $reply($case['setup'], $state);
    }
    try {
        $start = hrtime(true);
        $result = $reply($case['message'], $state);
        $latencies[] = (hrtime(true) - $start) / 1000000;
        $want = $case['expected'];
        $field = $want['field'];
        $assert(in_array($field, ['fuel_type', 'color', 'model', 'make', 'transmission', 'before_year'], true), 'bad test field');
        $clauses = ['1 = 1'];
        $args = [];
        if ($want['maxPrice'] !== null) {
            $clauses[] = 'price < 10000000.00';
        }
        $order = 'v.price ASC, id ASC';
        if ($want['mode'] === 'soft') {
            $order = "(CASE WHEN $field = ? THEN 1 ELSE 0 END) DESC, $order";
            $args[] = $want['value'];
            $assert(($state['soft'][$field] ?? null) === $want['value'] && !isset($state['filters'][$field]), 'soft preference changed eligibility');
        } else {
            $clauses[] = $field === 'before_year' ? 'year >= ?' : "$field <> ?";
            $args[] = $want['value'];
        }
        $sql = $pdo->prepare('SELECT id, CAST(price AS CHAR) AS price, status FROM assistant_public_vehicles v WHERE '
            . implode(' AND ', $clauses) . " ORDER BY $order LIMIT 25");
        $sql->execute($args);
        $actual = array_map(static fn ($row) => ['id' => $row['id'], 'price' => $row['price'], 'status' => $row['status']], $result['vehicles']);
        $assert($sql->fetchAll() === $actual, 'SQL card identity, availability, exact price or ordering');
        $assert($result['language'] === $case['language'] && $result['clarificationRequired'] === $want['clarification'], 'language or clarification');
        $assert(($conversation->decision()['kind'] ?? null) === $want['intent'], 'intent');
        $assert(($state['filters']['max_price'] ?? null) === $want['maxPrice'], 'budget changed');
        $byLanguage[$case['language']] = ($byLanguage[$case['language']] ?? 0) + 1;
    } catch (Throwable $error) {
        $failed++;
        fprintf(STDERR, "%s: %s\n", $case['id'], $error->getMessage());
    }
}

$state = [];
$reply('Recommend a vehicle under LKR 10 million', $state);
$reply('Increase my budget by 2 million rupees', $state);
$assert(($state['filters']['max_price'] ?? null) === '11999999.99', 'relative strict budget');
$assert($reply('Reduce my budget by 2', $state)['clarificationRequired'], 'relative unit ambiguity');
$reply('No electric cars', $state);
$reply('No diesel cars', $state);
$reply("I don't mind electric cars anymore", $state);
$assert($state['excluded']['fuel_type'] === ['Diesel'], 'only the named exclusion may be removed');
$reply('Electric vehicles are not my first choice', $state);
$assert(($state['soft']['avoid_fuel_type'] ?? null) === 'Electric', 'negative soft preference');
$reply('White would be nice', $state);
$reply('Any colour is fine', $state);
$assert(!isset($state['soft']['color']) && isset($state['soft']['avoid_fuel_type']), 'selective preference reset');
$assert($reply('Exclude moon-powered cars', $state)['clarificationRequired'], 'unrecognized exclusion');
$noBudget = [];
$assert($reply('Increase my budget by 2 million', $noBudget)['clarificationRequired'], 'unknown previous budget');
$conflict = ['filters' => ['fuel_type' => 'Electric']];
$assert($reply('No electric cars', $conflict)['vehicles'] === [], 'contradictory hard constraints');
$assert(($conflict['filters']['fuel_type'] ?? null) === 'Electric', 'conflict silently relaxed a positive constraint');
$check = new AssistantConversation(new MockAssistantProvider([
    MockAssistantProvider::tools([MockAssistantProvider::call('search_vehicles', [])]),
    MockAssistantProvider::final('en'),
]), new InventoryTools(new PublicInventory($pdo, 25)), $cfg);
$search = $check->reply('Show available vehicles', $state, hrtime(true) + 5000000000);
$assert($search['vehicles'] !== [] && !in_array('Diesel', array_column($search['vehicles'], 'fuel_type'), true),
    'ordinary provider search bypassed a saved exclusion');
$blocked = $pdo->query("SELECT id FROM assistant_public_vehicles WHERE fuel_type = 'Diesel' ORDER BY id LIMIT 1")->fetchColumn();
$assert(is_int($blocked), 'missing diesel fixture');
$state['listingIds'] = [$blocked];
try {
    $reply('Show the first listing', $state);
    throw new RuntimeException('Details bypassed a saved exclusion');
} catch (AssistantFailure $error) {
    $assert($error->validationReason === 'listing_conflicts_with_exclusion', 'wrong detail validation failure');
}
sort($latencies);
printf("Day 9 SQL-backed scenarios %d/%d, by language %s. Mean %.2f ms, p95 %.2f ms, max %.2f ms.\n",
    count($cases) - $failed, count($cases), json_encode($byLanguage), array_sum($latencies) / count($latencies),
    $latencies[(int) ceil(count($latencies) * 0.95) - 1], max($latencies));
exit($failed > 0 ? 1 : 0);
