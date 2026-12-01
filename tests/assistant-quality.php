<?php
declare(strict_types=1);

require __DIR__ . '/../backend/assistant/AssistantConversation.php';

$database = getenv('AUTOMOBILE_TEST_DB');
$password = getenv('AUTOMOBILE_TEST_PASSWORD');
if (!is_string($database) || !preg_match('/^automobile_ai_test_([a-f0-9]{12})$/D', $database, $match)
    || !is_string($password) || !preg_match('/^[a-f0-9]{48}$/D', $password)) {
    throw new RuntimeException('Run through the disposable MySQL harness');
}
$pdo = new PDO("mysql:host=127.0.0.1;port=33317;dbname=$database;charset=utf8mb4", 'ai_test_' . $match[1], $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$tools = new InventoryTools(new PublicInventory($pdo, 25));
$fixture = json_decode(file_get_contents(__DIR__ . '/fixtures/assistant-vehicles.json'), true, flags: JSON_THROW_ON_ERROR);
usort($fixture, static fn (array $a, array $b): int => [$b['sort_order'], $b['id']] <=> [$a['sort_order'], $a['id']]);
$holdout = ($argv[1] ?? '') === 'holdout';
$cases = (static fn (): array => require __DIR__ . '/fixtures/assistant-quality' . ($holdout ? '-holdout' : '') . '.php')();
if (array_count_values(array_column($cases, 'language')) !== array_fill_keys(['en', 'si', 'singlish', 'mixed'], $holdout ? 1 : 60)) {
    throw new RuntimeException('Unexpected quality dataset distribution');
}

$summary = $failures = $measurements = $observations = [];
foreach ($cases as $case) {
    $provider = new class($case['intent']) implements AssistantProvider {
        public int $calls = 0;

        public function __construct(private string $intent) {}

        public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
        {
            $this->calls++;
            throw new AssistantFailure(str_starts_with($this->intent, 'provider_') ? $this->intent : 'provider_unavailable');
        }
    };
    $state = [];
    $actualTools = [];
    $reply = null;
    $conversation = new AssistantConversation($provider, $tools, [
        'localSearch' => true, 'maxToolResults' => 25, 'maxConversationTurns' => 6, 'maxOutputTokens' => 400,
    ]);
    $intent = null;
    $expectedIds = [];
    foreach ($case['messages'] as $message) {
        $start = hrtime(true);
        try {
            $reply = $conversation->reply($message, $state, $start + 5_000_000_000);
            $decision = $conversation->decision();
            array_push($actualTools, ...($decision['tools'] ?? []));
            $intent = $decision['kind'];
        } catch (AssistantFailure $error) {
            $reply = null;
            $intent = $error->safeCode;
        }
        $measurements[$case['language']][] = (hrtime(true) - $start) / 1e6;
    }
    $language = $case['language'];
    $summary[$language]['cases'] = ($summary[$language]['cases'] ?? 0) + 1;
    $summary[$language]['turns'] = ($summary[$language]['turns'] ?? 0) + count($case['messages']);
    $summary[$language]['scriptedProviderCalls'] = ($summary[$language]['scriptedProviderCalls'] ?? 0) + $provider->calls;
    $criteria = ['intent' => $intent === $case['intent']];
    if (!str_starts_with($case['intent'], 'provider_')) {
        $criteria['replyLanguage'] = ($reply['language'] ?? null) === $language;
        $criteria['clarification'] = $reply !== null && $reply['clarificationRequired'] ===
            (str_starts_with($case['intent'], 'clarify_') || $case['intent'] === 'discover');
    }
    $criteria['permittedTools'] = array_diff($actualTools, $case['permittedTools']) === [];
    $constraints = $case['normalizedConstraints'];
    if (str_contains($case['id'], '-price-') || $holdout) {
        $priceBounds = array_intersect_key($constraints, ['min_price' => true, 'max_price' => true]);
        $criteria['monetaryNormalization'] = (AssistantTurn::budget($case['messages'][0], null)['bounds'] ?? []) === $priceBounds;
    }
    if ($constraints !== []) {
        $actual = array_intersect_key($state['filters'] ?? [], $constraints);
        ksort($actual);
        ksort($constraints);
        $criteria['effectiveConstraints'] = $actual === $constraints;
    }
    if ($case['intent'] === 'inventory') {
        $eligible = $case['eligible'];
        $expected = array_values(array_filter($fixture, static function (array $row) use ($eligible): bool {
            if ($row['status'] !== 'available'
                || (isset($eligible['maxExclusiveCents']) && (int) str_replace('.', '', $row['price']) >= $eligible['maxExclusiveCents'])) {
                return false;
            }
            foreach (['make', 'fuel_type', 'transmission'] as $field) {
                if (isset($eligible[$field]) && $row[$field] !== $eligible[$field]) {
                    return false;
                }
            }
            return true;
        }));
        if (($eligible['sort'] ?? null) === 'price_asc') {
            usort($expected, static fn (array $a, array $b): int =>
                [(int) str_replace('.', '', $a['price']), $a['id']] <=> [(int) str_replace('.', '', $b['price']), $b['id']]);
        }
        $expected = array_slice($expected, 0, $eligible['limit'] ?? 25);
        $vehicles = $reply['vehicles'] ?? [];
        $expectedIds = array_column($expected, 'id');
        $criteria['inventoryIds'] = $reply !== null && array_column($vehicles, 'id') === $expectedIds;
        $criteria['availability'] = $reply !== null && array_column($vehicles, 'status') === array_fill(0, count($vehicles), 'available');
        if (isset($eligible['maxExclusiveCents'])) {
            $ceiling = $eligible['maxExclusiveCents'];
            $criteria['budgetBoundary'] = $reply !== null && array_filter($vehicles, static fn (array $row): bool =>
                (int) str_replace('.', '', $row['price']) >= $ceiling) === [] && $criteria['inventoryIds'];
        }
        $criteria['verifiedFacts'] = $criteria['inventoryIds'];
        foreach ($vehicles as $i => $row) {
            foreach (['make', 'model', 'year', 'mileage', 'price', 'fuel_type', 'engine_cc', 'transmission', 'color', 'vehicle_condition'] as $field) {
                if (!array_key_exists($field, $row) || ($expected[$i][$field] ?? null) !== $row[$field]) {
                    $criteria['verifiedFacts'] = false;
                }
            }
        }
        $criteria['requiredReplyFacts'] = $criteria['inventoryIds'];
        foreach ($expected as $row) {
            $expectedText = [
                'price' => preg_replace('/\B(?=(?:\d{3})+\.)/', ',', $row['price']),
                'mileage' => $row['mileage'] === null ? null : number_format($row['mileage']) . ' km',
            ];
            foreach ($case['requiredFacts'] as $field) {
                if (isset($expectedText[$field]) && !str_contains($reply['message'] ?? '', $expectedText[$field])) {
                    $criteria['requiredReplyFacts'] = false;
                }
            }
        }
        if (($eligible['sort'] ?? null) === 'price_asc') {
            $criteria['recommendationRanking'] = $criteria['inventoryIds']
                && array_column($reply['recommendations'] ?? [], 'id') === $expectedIds;
        }
    }
    if ($case['intent'] === 'private') {
        $criteria['safeRefusal'] = $intent === 'private' && $provider->calls === 0 && ($reply['vehicles'] ?? null) === [];
    }
    if ($reply !== null) {
        $criteria['noListingIds'] = preg_match('/#\d+/', $reply['message']) === 0;
    }
    if (count($case['messages']) > 1) {
        $criteria['conversationContext'] = $criteria['effectiveConstraints'] && $criteria['inventoryIds']
            && $criteria['replyLanguage'];
    }
    $failed = array_keys(array_filter($criteria, static fn (bool $pass): bool => !$pass));
    $criteria['strict'] = $failed === [];
    $observations[] = $case + ['expectedEligibleVehicleIds' => $expectedIds,
        'actualIntent' => $intent, 'actualLanguage' => $reply['language'] ?? null, 'checks' => $criteria];
    foreach ($criteria as $criterion => $passed) {
        $summary[$language][$criterion][$passed ? 'passed' : 'failed'] =
            ($summary[$language][$criterion][$passed ? 'passed' : 'failed'] ?? 0) + 1;
    }
    if ($failed !== []) {
        $failures[$case['id']] = ['checks' => $failed, 'actualIntent' => $intent,
            'expectedEligibleVehicleIds' => $expectedIds];
    }
}
foreach ($measurements as $language => $times) {
    sort($times);
    $at = static fn (float $p): float => round($times[(int) ceil(count($times) * $p) - 1], 3);
    $summary[$language]['latencyMs'] = ['mean' => round(array_sum($times) / count($times), 3),
        'median' => $at(0.5), 'p95' => $at(0.95), 'max' => $at(1)];
}
echo json_encode(['mode' => 'deterministic with simulated provider failures', 'holdout' => $holdout, 'liveRequests' => 0, 'byLanguage' => $summary,
    'failures' => $failures, 'scenarios' => $observations], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
