<?php
declare(strict_types=1);

require __DIR__ . '/../backend/assistant/config.php';
require __DIR__ . '/../backend/assistant/GeminiProvider.php';
require __DIR__ . '/../backend/assistant/InventoryTools.php';

$input = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
$db = assistantPdo();
$tools = new InventoryTools(new PublicInventory($db, 25));
$ids = $input['ids'];
$samples = [
    ['search_vehicles', ['limit' => 25]], ['get_lowest_priced_vehicles', ['limit' => 25]],
    ['get_inventory_summary', []], ['get_price_range', []], ['get_available_brands', []],
    ['get_available_models', []],
];
foreach ($ids as $id) {
    $samples[] = ['get_vehicle_details', ['id' => $id]];
    $samples[] = ['get_vehicle_availability', ['id' => $id]];
}
if (count($ids) > 1) {
    $samples[] = ['compare_vehicles', ['ids' => array_slice($ids, 0, 3)]];
}
$largest = [];
foreach ($samples as [$name, $args]) {
    $result = $tools->execute($name, $args);
    $data = $result['data'] ?? [];
    if (strlen(json_encode($data, JSON_THROW_ON_ERROR)) > strlen(json_encode($largest, JSON_THROW_ON_ERROR))) {
        $largest = $data;
    }
}
$bytes = [];
$adapter = new GeminiProvider(GeminiProvider::FLASH_LITE_MODEL, 'estimate-only', static function ($url, $headers, $body) use (&$bytes): array {
    $bytes[] = strlen($body);
    $index = count($bytes);
    $parts = match (true) {
        $index <= 3 => [
            ['functionCall' => ['name' => 'search_vehicles', 'args' => (object) [], 'id' => 'sample-a'], 'thoughtSignature' => str_repeat('A', 2048)],
            ['functionCall' => ['name' => 'search_vehicles', 'args' => (object) [], 'id' => 'sample-b']],
        ],
        $index === 4 => [['text' => 'READY']],
        default => [['text' => '{"language":"en","kind":"inventory","resultIds":["call_1"],"attributes":[]}']],
    };
    return ['status' => 200, 'body' => json_encode(['candidates' => [['finishReason' => 'STOP',
        'content' => ['role' => 'model', 'parts' => $parts]]]], JSON_THROW_ON_ERROR)];
});
$state = $input['state'];
$request = ['system' => require __DIR__ . '/../backend/assistant/system-prompt.php', 'message' => $input['message'],
    'context' => ['filters' => $state['filters'] ?? [], 'customerNeeds' => $state['needs'] ?? [], 'listingIds' => $ids,
        'selectedListingId' => $state['selectedListingId'] ?? null, 'responseLanguage' => $state['language'] ?? null,
        'priorTurns' => array_fill(0, 3, ['outcome' => 'clarify_preferences', 'intent' => 'vehicle_information']),
        'verifiedPriceBounds' => $state['filters'] ?? [], 'budgetFollowUp' => null, 'pendingBudget' => 'amount'],
    'tools' => array_values($tools->contracts()), 'toolRounds' => []];
for ($round = 0; $round <= 3; $round++) {
    $result = $adapter->complete($request, 8000, 640);
    if ($round < 3) {
        $batch = [];
        foreach ($result['calls'] as $index => $call) {
            $batch[] = ['id' => 'call_' . ($round * 2 + $index + 1), 'name' => $call['name'],
                'arguments' => ['limit' => 25], 'data' => $largest];
        }
        $request['toolRounds'][] = $batch;
    }
}
echo json_encode($bytes, JSON_THROW_ON_ERROR);
