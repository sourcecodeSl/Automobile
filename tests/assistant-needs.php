<?php
declare(strict_types=1);

require __DIR__ . '/../backend/assistant/AssistantConversation.php';
require __DIR__ . '/../backend/assistant/GeminiProvider.php';

$database = getenv('AUTOMOBILE_TEST_DB');
$password = getenv('AUTOMOBILE_TEST_PASSWORD');
if (!is_string($database) || !preg_match('/^automobile_ai_test_([a-f0-9]{12})$/D', $database, $match)
    || !is_string($password) || !preg_match('/^[a-f0-9]{48}$/D', $password)) {
    throw new RuntimeException('Run through the disposable MySQL harness.');
}
$pdo = new PDO("mysql:host=127.0.0.1;port=33317;dbname=$database;charset=utf8mb4", 'ai_test_' . $match[1], $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
]);
$provider = new class implements AssistantProvider {
    public int $calls = 0;
    public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
    {
        $this->calls++;
        throw new AssistantFailure('provider_budget_exhausted');
    }
};
$chat = new AssistantConversation($provider, new InventoryTools(new PublicInventory($pdo, 5)),
    ['localSearch' => true, 'maxToolResults' => 5, 'maxConversationTurns' => 6, 'maxOutputTokens' => 400]);
$ask = static function (string $message, array &$state) use ($chat): array {
    return $chat->reply($message, $state, hrtime(true) + 3_000_000_000);
};
$scenarios = require __DIR__ . '/fixtures/assistant-needs-scenarios.php';
$counts = $failures = $times = [];
foreach ($scenarios as $language => [$families, $drives, $fuel, $explain, $energy]) {
    foreach ($families as $index => $family) {
        foreach ($drives as $step => $drive) {
            $state = ['language' => $language, 'filters' => ['make' => 'Toyota', 'model' => 'Aqua', 'max_price' => '9999999.99'],
                'statedMax' => '10000000.00'];
            $passengers = $index + 2;
            $km = 23 + $index * 11 + $step * 9;
            $checks = [];
            try {
                $start = hrtime(true);
                $request = match ($language) {
                    'si' => ' හොඳ වාහනයක් නිර්දේශ කරන්න.',
                    'singlish' => ' Hoda car ekak recommend karanna.',
                    'mixed' => ' හොඳ car එකක් recommend කරන්න.',
                    default => ' Could you recommend a suitable car?',
                };
                $familyReply = $ask($family . $request, $state);
                $distance = $ask(sprintf($drive, $km), $state);
                $guidance = $ask($fuel, $state);
                $reason = $ask($explain, $state);
                $times[] = (hrtime(true) - $start) / 4e6;
                $checks = [
                    'profile' => ($state['needs'][$language === 'en' && $index === 3 ? 'passengers' : 'familySize'] ?? null) === $passengers
                        && ($state['needs']['dailyKm'] ?? null) === $km && ($state['needs']['fuelSaving'] ?? false),
                    'grounding' => array_column($familyReply['vehicles'], 'id') === [102]
                        && $distance['vehicles'] === []
                        && str_contains($reason['message'], '9,999,999.99') && !isset($reason['handover']),
                    'context' => ($state['filters']['max_price'] ?? null) === '9999999.99' && ($state['needs']['recommendedIds'] ?? []) === [102],
                    'relevance' => str_contains($reason['message'], (string) $passengers)
                        && str_contains($reason['message'], (string) $km)
                        && str_contains($guidance['message'], $energy) && str_contains($distance['message'], (string) $km)
                        && !$distance['clarificationRequired'],
                    'language' => $familyReply['language'] === $language && $distance['language'] === $language
                        && $guidance['language'] === $language && $reason['language'] === $language,
                    'presentation' => $guidance['vehicles'] === [] && $reason['vehicles'] === [] && !isset($guidance['handover']),
                ];
            } catch (AssistantFailure $error) {
                $failures["$language-$index-$step"] = $error->safeCode;
            }
            if ($checks !== [] && !in_array(false, $checks, true)) {
                $counts[$language] = ($counts[$language] ?? 0) + 1;
            } elseif ($checks !== []) {
                $failures["$language-$index-$step"] = array_keys(array_filter($checks, static fn (bool $pass): bool => !$pass));
            }
        }
    }
}
$holdout = require __DIR__ . '/fixtures/assistant-needs-holdout.php';
$holdoutPass = 0;
foreach ($holdout as $index => [$input, $expected]) {
    $actual = AssistantNeeds::extract($input);
    $matched = array_intersect_key($actual, $expected);
    ksort($matched);
    ksort($expected);
    if ($matched === $expected && ($expected !== [] || $actual === [])) {
        $holdoutPass++;
    } else {
        $failures['holdout-' . $index] = $actual;
    }
}
$planningPassed = 0;
foreach (require __DIR__ . '/fixtures/assistant-planning-holdout.php' as $language => [$family, $drive, $budget, $luggage, $viewing, $limitation]) {
    $state = ['language' => $language, 'filters' => ['make' => 'Toyota', 'model' => 'Aqua']];
    try {
        $question = $ask($family, $state);
        $repeat = $ask($family, $state);
        $updated = $ask($drive, $state);
        $requestListing = $ask($luggage, $state);
        $result = $ask($budget, $state);
        $details = $ask($luggage, $state);
        $contact = $ask($viewing, $state);
        if ($question['clarificationRequired'] && $repeat['clarificationRequired'] && $updated['clarificationRequired']
            && $requestListing['clarificationRequired'] && $question['message'] !== $repeat['message']
            && $question['vehicles'] === [] && $repeat['vehicles'] === [] && $updated['vehicles'] === []
            && array_column($result['vehicles'], 'id') === [102] && $state['filters']['max_price'] === '9999999.99'
            && $details['vehicles'] === [] && str_contains($details['message'], $limitation)
            && ($contact['inquiryVehicleId'] ?? null) === 102 && ($contact['handover'] ?? false)) {
            $planningPassed++;
        } else {
            $failures['planning-' . $language] = array_map(static fn (array $reply): array => [
                $reply['language'], $reply['clarificationRequired'], $reply['message'], array_column($reply['vehicles'], 'id'),
            ], [$question, $repeat, $updated, $requestListing, $result, $details, $contact]);
        }
    } catch (AssistantFailure $error) {
        $failures['planning-' . $language] = $error->safeCode;
    }
}
$approxPassed = 0;
$approxCases = [
    ['singlish', 'laksha 90 wage budget ekak thiyenne'],
    ['singlish', 'laksa 90 withara'],
    ['singlish', 'mage budget eka laksha 90k wage'],
    ['singlish', 'laksha 90kata kittuwen'],
    ['en', 'around 9 million'],
    ['en', 'approximately 9 million rupees'],
    ['en', 'about 90 lakhs'],
    ['si', 'ලක්ෂ 90ක් වගේ'],
    ['si', 'ලක්ෂ 90ක් විතර'],
    ['si', 'ලක්ෂ 90කට ආසන්න මුදලක්'],
    ['mixed', 'මගේ budget එක ලක්ෂ 90ක් විතර'],
    ['en', 'change my budget to roughly 9 million'],
];
foreach ($approxCases as $index => [$language, $money]) {
    $state = ['language' => $language, 'filters' => ['fuel_type' => 'Hybrid'],
        'listingIds' => [107], 'selectedListingId' => 107,
        'needs' => ['familySize' => 4, 'dailyKm' => 64, 'fuelSaving' => true, 'awaitingBudget' => true]];
    try {
        $reply = $ask($money, $state);
        $eligible = array_column($reply['vehicles'], 'id');
        if ($reply['language'] === $language && str_contains($reply['message'], '9,000,000.00')
            && $eligible === [118, 111, 107] && $state['filters'] === ['fuel_type' => 'Hybrid', 'max_price' => '9000000.00']
            && $state['needs']['budgetApproximate'] && !isset($state['needs']['awaitingBudget'])
            && $state['selectedListingId'] === 107
            && $state['needs']['familySize'] === 4 && $state['needs']['dailyKm'] === 64 && $state['needs']['fuelSaving']) {
            $approxPassed++;
        } else {
            $failures['approx-' . $index] = [$reply['language'], $eligible, $state['filters'], $state['needs']];
        }
    } catch (AssistantFailure $error) {
        $failures['approx-' . $index] = $error->safeCode;
    }
}
$providerModes = 0;
$ledger = tempnam(sys_get_temp_dir(), 'dn-approximate-');
if ($ledger === false) {
    throw new RuntimeException('Cannot create the test budget ledger.');
}
try {
    $today = new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles'));
    foreach ([0, 345] as $used) {
        $original = json_encode(['day' => $today->format('Y-m-d'), 'count' => $used, 'recent' => []], JSON_THROW_ON_ERROR);
        file_put_contents($ledger, $original);
        $gemini = new GeminiProvider(GeminiProvider::FLASH_LITE_MODEL, 'offline-test-key',
            static fn () => throw new RuntimeException('Deterministic budget hit the transport'),
            new GeminiBudget($ledger, GeminiProvider::FLASH_LITE_MODEL, 350, 10, clock: static fn () => $today));
        $advisor = new AssistantConversation($gemini, new InventoryTools(new PublicInventory($pdo, 5)),
            ['localSearch' => true, 'maxToolResults' => 5, 'maxConversationTurns' => 6, 'maxOutputTokens' => 400]);
        $state = [];
        foreach (['I need a first car', 'about 1 million'] as $message) {
            $result = $advisor->reply($message, $state, hrtime(true) + 3_000_000_000);
        }
        if ($gemini->metrics()['requests'] === 0 && file_get_contents($ledger) === $original
            && !file_exists($ledger . '.requests.jsonl') && $result['vehicles'] === []
            && str_contains($result['message'], 'flexibility') && $state['filters']['max_price'] === '1000000.00') {
            $providerModes++;
        } else {
            $failures['provider-mode-' . $used] = $result['message'];
        }
    }
} finally {
    unlink($ledger);
}
$fuelPassed = 0;
foreach ([
    ['sin', 'petrol walata loku ganak yan nathi car ekak one'],
    ['sin', 'petrol wiyadama adu ekak one'],
    ['sin', 'fuel cost eka manage karaganna puluwan car ekak'],
    ['sin', 'petrol bonna nathi car ekak'],
    ['sin', 'litre ekakata godak dura yanna puluwan ekak'],
    ['en', 'I want to spend less on fuel.'],
    ['en', 'I need an economical daily commuter.'],
    ['en', 'I’d like a fuel-efficient runabout for the school run.'],
    ['si', 'ඉන්ධන වියදම අඩු වාහනයක් ඕනේ.'],
    ['si', 'පෙට්‍රල් වැය අඩු වාහනයක් හොයනවා.'],
    ['mixed', 'Petrol bill එක අඩු කරගන්න car එකක් ඕන.'],
    ['mixed', 'Daily commute එකට fuel-efficient vehicle එකක් බලමු.'],
] as $index => [$language, $message]) {
    $language = $language === 'sin' ? 'singlish' : $language;
    $state = ['language' => $language, 'listingIds' => [102], 'statedMax' => '10000000.00',
        'filters' => ['make' => 'Toyota', 'model' => 'Aqua', 'max_price' => '10000000.00'],
        'needs' => ['familySize' => 5, 'dailyKm' => 72]];
    $filters = $state['filters'];
    try {
        $reply = $ask($message, $state);
        if (($state['needs']['fuelSaving'] ?? false) && $state['needs']['familySize'] === 5
            && $state['filters'] === $filters && $reply['language'] === $language && $reply['vehicles'] === []
            && str_contains($reply['message'], '72') && str_contains($reply['message'], '9,999,999.99')
            && $chat->decision()['tools'] === ['get_vehicle_details']) {
            $fuelPassed++;
        } else {
            $failures['fuel-' . $index] = [$reply['language'], $chat->decision()['action'] ?? null, $state['needs']];
        }
    } catch (AssistantFailure $error) {
        $failures['fuel-' . $index] = $error->safeCode;
    }
}
$uncertain = 'Could we talk about fuel bills?';
$state = ['language' => 'en', 'filters' => ['max_price' => '9000000.00'], 'needs' => ['dailyKm' => 40]];
$recovery = $ask($uncertain, $state);
if (($chat->decision()['providerFailure'] ?? null) !== 'provider_budget_exhausted' || !$recovery['clarificationRequired']
    || !str_contains($recovery['message'], 'particular listing') || isset($state['needs']['fuelSaving'])
    || $state['filters']['max_price'] !== '9000000.00' || $state['needs']['dailyKm'] !== 40) {
    $failures['fuel-recovery'] = $chat->decision();
}
if (AssistantFuelIntent::assess('What is the fuel economy of this car?') !== 'measured'
    || !AssistantFuelIntent::hasExplicitFilter('Fuel-saving automatic only')) {
    $failures['fuel-categories'] = true;
}
echo json_encode(['passedByLanguage' => $counts, 'holdout' => $holdoutPass, 'holdoutTotal' => count($holdout),
    'planningHoldout' => $planningPassed, 'approximateBudgets' => $approxPassed, 'geminiBudgetModes' => $providerModes,
    'fuelPreferenceCases' => $fuelPassed, 'simulatedProviderAttempts' => $provider->calls,
    'meanMsPerTurn' => $times === [] ? null : round(array_sum($times) / count($times), 2),
    'failures' => $failures], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PHP_EOL;
exit($failures === [] && $provider->calls === 1 ? 0 : 1);
