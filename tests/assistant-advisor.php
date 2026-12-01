<?php
declare(strict_types=1);

require __DIR__ . '/../backend/assistant/AssistantConversation.php';
require_once __DIR__ . '/../backend/assistant/GeminiProvider.php';

$schema = getenv('AUTOMOBILE_TEST_DB');
$password = getenv('AUTOMOBILE_TEST_PASSWORD');
if (!is_string($schema) || !preg_match('/^automobile_ai_test_([a-f0-9]{12})$/D', $schema, $match)
    || !is_string($password) || !preg_match('/^[a-f0-9]{48}$/D', $password)) {
    throw new RuntimeException('Run through the disposable MySQL harness.');
}
$pdo = new PDO("mysql:host=127.0.0.1;port=33317;dbname=$schema;charset=utf8mb4", 'ai_test_' . $match[1], $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
]);
$tools = new InventoryTools(new PublicInventory($pdo, 5));
$config = ['localSearch' => true, 'maxToolResults' => 5, 'maxConversationTurns' => 6, 'maxOutputTokens' => 400];
$counted = new class("mysql:host=127.0.0.1;port=33317;dbname=$schema;charset=utf8mb4", 'ai_test_' . $match[1], $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false]) extends PDO {
    public int $reads = 0;
    public bool $failNextRead = false;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'assistant_public_vehicles')) {
            $this->reads++;
            if ($this->failNextRead) {
                $this->failNextRead = false;
                throw new PDOException('Injected inventory outage.');
            }
        }
        return parent::prepare($query, $options);
    }
};
$countedTools = new InventoryTools(new PublicInventory($counted, 5));
foreach ([
    ['search_vehicles', [], ['sort' => 'featured'], 1, null],
    ['search_vehicles', [], ['limit' => 1], 2, null],
    ['search_vehicles', [], [], 1, 'truncated'],
    ['search_vehicles', [], [], 1, 'invalid'],
    ['search_vehicles', [], [], 1, 'late_semantic'],
    ['search_vehicles', [], [], 1, 'database'],
    ['search_vehicles', ['make' => 'Volvo'], ['make' => 'VOLVO'], 1, null],
    ['search_vehicles', ['make' => 'Honda'], ['make' => 'HONDA'], 1, null],
    ['get_available_brands', [], ['limit' => 5], 1, null],
    ['get_available_models', ['make' => 'Honda'], ['make' => 'HONDA'], 1, null],
] as [$name, $first, $second, $reads, $failure]) {
    $counted->reads = 0;
    $counted->failNextRead = $failure === 'database';
    $wireCalls = 0;
    $provider = new GeminiProvider(GeminiProvider::FLASH_LITE_MODEL, 'test-key',
        static function ($url, $headers, $body) use (&$wireCalls, $name, $first, $second, $reads, $failure) {
            $wireCalls++;
            $payload = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            $finish = 'STOP';
            if ($wireCalls === 2 && $failure === 'late_semantic') {
                $parts = [['functionCall' => ['name' => 'resolve_conversation', 'args' => ['language' => 'en']]]];
            } elseif ($wireCalls <= 2) {
                $parts = [['functionCall' => ['name' => $name, 'args' => (object)($wireCalls === 1 ? $first : $second)]]];
            } elseif ($reads === 2 && $wireCalls === 3) {
                $parts = [['text' => 'READY']];
            } else {
                $evidence = json_decode($payload['contents'][0]['parts'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
                if (isset($payload['tools']) || count($evidence['availableResultIds']) !== $reads) {
                    throw new RuntimeException('Finalization must have only verified evidence and no tools.');
                }
                $parts = [['text' => json_encode(['language' => 'en', 'kind' => 'inventory',
                    'resultIds' => [$failure === 'invalid' ? 'call_999' : 'call_1'], 'attributes' => []])]];
                $finish = $failure === 'truncated' ? 'MAX_TOKENS' : 'STOP';
            }
            return ['status' => 200, 'body' => json_encode(['candidates' => [['finishReason' => $finish,
                'content' => ['role' => 'model', 'parts' => $parts]]]], JSON_THROW_ON_ERROR)];
        });
    $chat = new AssistantConversation($provider, $countedTools, array_replace($config, ['localSearch' => false]));
    $state = ['language' => 'en', 'filters' => ['max_price' => '8999999.99'], 'statedMax' => '9000000.00'];
    $before = $state;
    $question = isset($first['make']) ? "Which {$first['make']} listings would be worth considering?"
        : 'Which listings would be worth considering?';
    try {
        $answer = $chat->reply($question, $state, hrtime(true) + 2_500_000_000);
        if ($failure !== null || $answer['language'] !== 'en' || $state['filters']['max_price'] !== '8999999.99') {
            throw new RuntimeException('Unexpected recovered response.');
        }
        if ($name === 'search_vehicles') {
            $expectedEmpty = ($first['make'] ?? null) === 'Volvo';
            if (($answer['vehicles'] === []) !== $expectedEmpty) {
                throw new RuntimeException('Recovered search did not reflect the verified availability.');
            }
            foreach ($answer['vehicles'] as $vehicle) {
                if ($vehicle['status'] !== 'available' || LkrPrice::cents($vehicle['price']) >= 900000000) {
                    throw new RuntimeException('Recovered search violated availability or the strict budget.');
                }
            }
        }
    } catch (AssistantFailure $error) {
        $expectedFailure = match ($failure) {
            'database' => 'inventory_unavailable', 'late_semantic' => 'invalid_tool_call',
            default => 'invalid_provider_response',
        };
        if ($failure === null || $error->safeCode !== $expectedFailure || $state !== $before) {
            throw $error;
        }
        $beforeLocal = $provider->metrics()['requests'];
        $reply = $chat->reply('Hello', $state, hrtime(true) + 2_500_000_000);
        if ($reply['language'] !== 'en' || $provider->metrics()['requests'] !== $beforeLocal) {
            throw new RuntimeException('A provider or inventory failure prevented a local greeting.');
        }
    }
    $expectedRequests = match ($failure) {
        'database' => 1, 'late_semantic' => 2, default => $reads === 2 ? 4 : 3,
    };
    if ($counted->reads !== ($reads === 2 ? 3 : 1) || $provider->metrics()['requests'] !== $expectedRequests) {
        throw new RuntimeException(sprintf('%s (%s): %d inventory reads and %d provider requests',
            $name, $failure ?? json_encode($second), $counted->reads, $provider->metrics()['requests']));
    }
}
echo "PASS: progress-aware Gemini orchestration with isolated SQL and injected responses\n";
$matrix = require __DIR__ . '/fixtures/assistant-advisor-conversations.php';
$affirmative = ['en' => 'Yes', 'si' => 'ඔව්', 'singlish' => 'Ow', 'mixed' => 'ඔව්'];
$failures = $passed = $latency = [];
$attempts = 0;
foreach ($matrix as $language => $openings) {
    foreach ($openings as $index => [$message, $focus]) {
        foreach (['confirm', 'budget_confirm', 'interrupt'] as $variant) {
            $case = "$language-$index-$variant";
            $fixture = ['type' => 'conversation', 'decision' => [
                'primaryIntent' => 'preference', 'secondaryIntents' => [], 'language' => $language,
                'action' => 'ask_preferences', 'needsClarification' => true, 'needsInventory' => false,
                'preferenceFocus' => $focus,
            ]];
            $provider = new class($fixture) implements AssistantProvider {
                public int $attempts = 0;
                public function __construct(private array $fixture) {}
                public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
                {
                    if (++$this->attempts !== 1) {
                        throw new AssistantFailure('provider_budget_exhausted');
                    }
                    return $this->fixture;
                }
            };
            $chat = new AssistantConversation($provider, $tools, $config);
            $state = $variant === 'budget_confirm'
                ? ['language' => $language, 'filters' => ['max_price' => '8999999.99'], 'statedMax' => '9000000.00']
                : ['language' => $language];
            $field = AssistantNeeds::FOCUS_FIELDS[$focus];
            $ask = static function (string $text) use ($chat, &$state, &$latency): array {
                $started = hrtime(true);
                try {
                    return $chat->reply($text, $state, $started + 3_000_000_000);
                } finally {
                    $latency[] = (hrtime(true) - $started) / 1e6;
                }
            };
            try {
                $reply = $ask($message);
                $proposed = ($state['needs']['pendingFocus'] ?? null) === $focus && !isset($state['needs'][$field])
                    && $reply['language'] === $language && $reply['vehicles'] === [] && $reply['clarificationRequired'];
                $next = $ask($variant === 'interrupt' ? 'What does automatic transmission mean?' : $affirmative[$language]);
                $checks = [
                    'proposal' => $proposed,
                    'confirmation' => !isset($state['needs']['pendingFocus'])
                        && ($state['needs'][$field] ?? false) === ($variant !== 'interrupt'),
                    'continuity' => $variant === 'interrupt' ? $next['language'] === 'en' : $next['language'] === $language,
                    'grounding' => $next['vehicles'] === [] && !isset($next['handover']),
                    'budget' => ($state['filters']['max_price'] ?? null) === ($variant === 'budget_confirm' ? '8999999.99' : null),
                    'routing' => $provider->attempts === 1,
                ];
                $bad = array_keys(array_filter($checks, static fn (bool $value): bool => !$value));
                if ($bad !== []) {
                    $failures[$case] = $bad;
                } else {
                    $passed[$language] = ($passed[$language] ?? 0) + 1;
                }
            } catch (AssistantFailure $failure) {
                $failures[$case] = $failure->safeCode;
            }
            $attempts += $provider->attempts;
        }
    }
}
echo json_encode(['passedByLanguage' => $passed, 'conversations' => 120, 'providerAdapterAttempts' => $attempts,
    'liveCalls' => 0, 'meanMs' => round(array_sum($latency) / count($latency), 2), 'failures' => $failures], JSON_THROW_ON_ERROR), PHP_EOL;

$offline = new class implements AssistantProvider {
    public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
    {
        throw new RuntimeException('Holdout reached the provider.');
    }
};
$chat = new AssistantConversation($offline, $tools, $config);
foreach ([
    ['Hi, mama first time car ekak ganna balanne', 'singlish', 'laksha 90 wage'],
    ['Mama palaweni parata wahana ekak ganna hithanne', 'singlish', 'laksha 90 wage'],
    ['Hello, I’m looking to buy my first vehicle', 'en', 'around 9 million'],
    ["Hi! I'm planning to buy my first car. Can you help me find something suitable?", 'en', 'around 9 million'],
    ['I’m thinking about buying my first vehicle. Could you recommend a suitable car?', 'en', 'around 9 million'],
    ['මම පළමු වතාවට වාහනයක් ගන්න බලන්නේ', 'si', 'ලක්ෂ 90ක් වගේ'],
] as [$opener, $language, $budgetReply]) {
    $firstPurchase = [];
    $question = $chat->reply($opener, $firstPurchase, hrtime(true) + 3_000_000_000);
    if ($question['language'] !== $language || !$question['clarificationRequired'] || $question['vehicles'] !== []
        || !($firstPurchase['needs']['firstTimeBuyer'] ?? false) || !($firstPurchase['awaitingAdviceBudget'] ?? false)) {
        throw new RuntimeException('First-purchase opener should ask for a budget and retain first-time buyer context.');
    }
    $chat->reply($budgetReply, $firstPurchase, hrtime(true) + 3_000_000_000);
    if (($firstPurchase['filters']['max_price'] ?? null) !== '9000000.00'
        || !($firstPurchase['needs']['firstTimeBuyer'] ?? false) || ($firstPurchase['awaitingAdviceBudget'] ?? false)) {
        throw new RuntimeException('First-purchase budget follow-up should preserve the buyer context.');
    }
}
echo "PASS: multilingual first-purchase openers and budget follow-ups without a provider\n";
$customerProfile = [];
$englishReplay = json_decode(file_get_contents(__DIR__ . '/fixtures/assistant-customer-profile-replay.json'), true, flags: JSON_THROW_ON_ERROR);
foreach (array_slice($englishReplay, 0, 8) as $index => $wording) {
    $before = $customerProfile;
    $answer = $chat->reply($wording, $customerProfile, hrtime(true) + 3_000_000_000);
    if ($index >= 2 && $answer['vehicles'] !== []) {
        throw new RuntimeException('A profile-only turn repeated inventory: ' . ($index + 1));
    }
    if ($index === 7 && $before !== $customerProfile) {
        throw new RuntimeException('Reading the profile changed accepted state.');
    }
}
$expectedNeeds = ['firstTimeBuyer' => true, 'monthlyKm' => 1500, 'monthlyDistanceApproximate' => true, 'environment' => 'city',
    'fuelSaving' => true, 'maintenance' => true, 'familySize' => 4, 'occasionalLongTrips' => true];
if (array_diff_assoc($expectedNeeds, $customerProfile['needs']) !== []
    || ($customerProfile['filters']['max_price'] ?? null) !== '9500000.00'
    || ($customerProfile['preferredMake'] ?? null) !== 'Toyota' || isset($customerProfile['filters']['make'])
    || ($customerProfile['soft']['transmission'] ?? null) !== 'Automatic' || isset($customerProfile['filters']['transmission'])
    || ($customerProfile['acceptedOptions']['transmission'] ?? null) !== ['Automatic', 'Manual']) {
    throw new RuntimeException('English replay profile differs from the independently specified state.');
}
foreach (['9,500,000', 'Toyota', 'Automatic', 'Manual', '1,500', 'family of 4', 'long trips', 'maintenance', 'first car'] as $detail) {
    if (!str_contains($answer['message'], $detail)) {
        throw new RuntimeException('Profile summary omitted ' . $detail);
    }
}
echo "PASS: English profile replay, exact accepted state and read-only summary\n";
foreach ([
    ['Which brand did I say I prefer?', 'Toyota'],
    ['Is manual transmission acceptable to me?', 'Manual'],
    ['How much do I drive every month?', '1,500'],
    ['Do you remember my budget?', '9,500,000'],
    ['mage requirements monawada?', 'Toyota'],
    ['මගේ අවශ්‍යතා මොනවාද?', '9,500,000'],
    ['මගේ requirements මොනවාද?', 'Manual'],
] as [$question, $fact]) {
    $recallState = $customerProfile;
    $answer = $chat->reply($question, $recallState, hrtime(true) + 3_000_000_000);
    unset($recallState['language']);
    if ($answer['vehicles'] !== [] || !str_contains($answer['message'], $fact)
        || $recallState !== array_diff_key($customerProfile, ['language' => true])) {
        throw new RuntimeException('Profile recall did not preserve accepted state or report the requested fact.');
    }
}
echo "PASS: multilingual full and partial profile recall with no inventory or state changes\n";
$profileProvider = new class implements AssistantProvider {
    public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
    {
        return ['type' => 'conversation', 'decision' => AssistantSemanticDecision::fromWire([
            'action' => 'summarize_profile', 'language' => 'en',
        ])];
    }
};
$semanticProfile = new AssistantConversation($profileProvider, $countedTools, $config);
$semanticState = $customerProfile;
$readsBefore = $counted->reads;
$recap = $semanticProfile->reply('Could you recap what I need in my next car?', $semanticState, hrtime(true) + 3_000_000_000);
if ($counted->reads !== $readsBefore || $semanticState !== $customerProfile || !str_contains($recap['message'], '9,500,000')) {
    throw new RuntimeException('A provider-selected recap must render exclusively from accepted state.');
}
echo "PASS: injected Gemini profile action reads accepted state without inventory tools\n";
foreach (array_slice($englishReplay, 8) as $index => $wording) {
    try {
        $answer = $chat->reply($wording, $customerProfile, hrtime(true) + 3_000_000_000);
    } catch (Throwable $failure) {
        throw new RuntimeException('English replay stopped at turn ' . ($index + 9), previous: $failure);
    }
    $cap = $index >= 4 ? '9000000.00' : '9500000.00';
    if (($customerProfile['filters']['max_price'] ?? null) !== $cap
        || array_diff_assoc($expectedNeeds, $customerProfile['needs']) !== []
        || ($index >= 6 && isset($customerProfile['preferredMake']))) {
        throw new RuntimeException('English replay changed accepted requirements at turn ' . ($index + 9));
    }
    foreach ($answer['vehicles'] as $vehicle) {
        if ($vehicle['status'] !== 'available' || LkrPrice::cents($vehicle['price']) > LkrPrice::cents($cap)) {
            throw new RuntimeException('English replay returned an ineligible listing.');
        }
    }
    if (($index === 5 && !str_contains($answer['message'], '9,000,000'))
        || ($index === 7 && (str_contains($answer['message'], 'Toyota') || !str_contains($answer['message'], 'Manual')))) {
        throw new RuntimeException('Updated profile summary is inaccurate at turn ' . ($index + 9));
    }
}
echo "PASS: English profile continuation, exact budget reduction and preference removal\n";
if (AssistantAdvice::intent("I'm planning to buy my first car. Can you help me find a hybrid under LKR 9 million?") !== null) {
    throw new RuntimeException('The first-car opener must not swallow specific purchase requirements.');
}
$original = ['language' => 'singlish', 'filters' => ['make' => 'Toyota', 'max_price' => '9000000.00'],
    'statedMax' => '9000000.00', 'soft' => ['transmission' => 'Automatic'],
    'needs' => ['monthlyKm' => 1500, 'fuelSaving' => true], 'excluded' => ['color' => ['Red']],
    'listingIds' => [102], 'selectedListingId' => 102];
foreach ([
    'Toyota witharak nemei anith brands unath kamak naha',
    "I'm not specifically looking for Toyota",
    'Toyota epa kiyala nemei, anith ewath balamu',
    'මට Toyota විතරක් අවශ්‍ය නැහැ',
    'I don’t mind which manufacturer it is',
    'Remove my brand restriction',
] as $wording) {
    $profile = $original;
    $answer = $chat->reply($wording, $profile, hrtime(true) + 3_000_000_000);
    if ($answer['vehicles'] !== [] || $answer['clarificationRequired'] || isset($profile['filters']['make'])
        || $profile['filters']['max_price'] !== '9000000.00' || $profile['soft'] !== $original['soft']
        || $profile['excluded'] !== $original['excluded'] || $profile['selectedListingId'] !== 102
        || $profile['needs']['monthlyKm'] !== 1500 || !$profile['needs']['fuelSaving']) {
        throw new RuntimeException('Preference relaxation changed unrelated state: ' . $wording);
    }
    $answer = $chat->reply('Recommend options', $profile, hrtime(true) + 3_000_000_000);
    $makes = array_unique(array_column($answer['vehicles'], 'make'));
    if (count($makes) < 2) {
        throw new RuntimeException('Expected eligible vehicles from multiple brands.');
    }
    foreach ($answer['vehicles'] as $car) {
        if ($car['status'] !== 'available' || $car['color'] === 'Red' || LkrPrice::cents($car['price']) > 900000000) {
            throw new RuntimeException('Broadened search violated an unrelated requirement.');
        }
    }
}
$profile = $original;
foreach ([
    ['Toyota nam epa', 'preference_exclude'],
    ['Include Toyota again', 'preference_allow'],
    ['Automatic nam hodai, manual unath awlak naha', 'preference_prefer'],
    ['Hybrid unath petrol unath kamak naha', 'preference_accept'],
    ['Honda witharai one', 'preference_require'],
    ['Honda hari Suzuki hari balamu', 'preference_accept'],
] as [$wording, $action]) {
    $answer = $chat->reply($wording, $profile, hrtime(true) + 3_000_000_000);
    if ($answer['vehicles'] !== [] || ($chat->decision()['action'] ?? null) !== $action
        || $profile['selectedListingId'] !== 102 || $profile['filters']['max_price'] !== '9000000.00'
        || $profile['excluded']['color'] !== ['Red']) {
        throw new RuntimeException('Preference transition failed: ' . $wording);
    }
}
if (isset($profile['filters']['make']) || isset($profile['excluded']['make']) || isset($profile['filters']['transmission'])
    || $profile['soft']['transmission'] !== 'Automatic') {
    throw new RuntimeException('Preference transition left an unwanted hard restriction.');
}
$profile = $original;
$answer = $chat->reply('For now, just show Honda options', $profile, hrtime(true) + 3_000_000_000);
if ($answer['vehicles'] === [] || array_unique(array_column($answer['vehicles'], 'make')) !== ['Honda']
    || $profile['filters'] !== $original['filters'] || $profile['selectedListingId'] !== 102) {
    throw new RuntimeException('Temporary exploration changed permanent scope or returned the wrong brand.');
}
$profile['filters']['color'] = 'Black';
$answer = $chat->reply('Colour එක ගැන preference එකක් නැහැ', $profile, hrtime(true) + 3_000_000_000);
if ($answer['language'] !== 'mixed' || isset($profile['filters']['color']) || $profile['excluded']['color'] !== ['Red']) {
    throw new RuntimeException('Mixed-language no-preference turn changed the exclusion or retained the colour requirement.');
}
$answer = $chat->reply('My budget is flexible', $profile, hrtime(true) + 3_000_000_000);
if (!$answer['clarificationRequired'] || $profile['filters']['max_price'] !== '9000000.00') {
    throw new RuntimeException('Unquantified flexibility changed the budget.');
}
echo "PASS: multilingual preference transitions and budget-safe multi-brand SQL expansion\n";
$single = ['language' => 'en', 'filters' => ['make' => 'Toyota', 'max_price' => '10000000.00',
    'year' => 2025, 'engine_cc' => 1490, 'color' => 'White'], 'listingIds' => [101], 'selectedListingId' => 101,
    'shownPrices' => [101 => '10000000.00']];
$chat->reply('Remove my brand restriction', $single, hrtime(true) + 3_000_000_000);
$answer = $chat->reply('Recommend options', $single, hrtime(true) + 3_000_000_000);
if (($answer['showVehicleCards'] ?? true) || array_column($answer['vehicles'], 'id') !== [101]
    || !str_contains($answer['message'], 'only available listing') || ($single['selectedListingId'] ?? null) !== 101) {
    throw new RuntimeException('A broadened search with one eligible listing should explain the result without repeating its card.');
}
echo "PASS: broadened SQL shortlist explains a sole verified match and suppresses an unchanged card\n";
$profile = [];
$purchaseReplay = [
    'Hi, mama first time car ekak ganna balanne',
    'mage atha thiyenne laksha 95k wage',
    'Toyota ekak nam hodai',
    'Toyota witharak nemei anith brands unath kamak naha',
    'mama godakma traffic eke drive karanne',
    'automatic nam hodai manual unath awlak naha',
    'petrol walata yana ganath adu wenna one',
    'oya laga thiyena hondama options dekak kiyanna',
    'Honda ekak nadda?',
    'Toyota epa kiyala nemei, Toyota ekath balamu',
    'mage requirements okkoma anuwa options pennanna',
];
foreach ($purchaseReplay as $index => $wording) {
    try {
        $answer = $chat->reply($wording, $profile, hrtime(true) + 3_000_000_000);
    } catch (Throwable $error) {
        throw new RuntimeException('Purchase replay failed at turn ' . ($index + 1), previous: $error);
    }
    if (($index > 0 && ($profile['filters']['max_price'] ?? null) !== '9500000.00')
        || isset($profile['filters']['transmission']) || in_array('Toyota', $profile['excluded']['make'] ?? [], true)
        || ($index >= 4 && ($profile['needs']['environment'] ?? null) !== 'city')
        || ($index >= 5 && ($profile['soft']['transmission'] ?? null) !== 'Automatic')
        || ($index >= 6 && !($profile['needs']['fuelSaving'] ?? false))
        || ($index === 7 && count($answer['vehicles']) !== 2)
        || (in_array($index, [2, 3, 5, 9], true) && $answer['vehicles'] !== [])) {
        throw new RuntimeException('Purchase replay state or response mismatch at turn ' . ($index + 1));
    }
    foreach ($answer['vehicles'] as $car) {
        if ($car['status'] !== 'available' || LkrPrice::cents($car['price']) > 950000000) {
            throw new RuntimeException('Purchase replay inventory violated public availability or budget.');
        }
    }
}
echo "PASS: complete 11-turn first-buyer preference replay\n";
$availabilityState = ['language' => 'singlish', 'listingIds' => [102], 'selectedListingId' => 102,
    'filters' => ['max_price' => '9000000.00'], 'statedMax' => '9000000.00'];
foreach ([
    ['Is the Honda Fit available?', 'More than one', true],
    ['Is the Honda Civic available?', 'lists a Honda Civic as available', false],
    ['Honda Fit එක available ද?', 'listings එකකට වඩා', true],
    ['Suzuki Swift eka dan available da?', 'status eka confirm karanna ba', false],
    ['Is the Mazda MX-30 available?', 'status is unverified', false],
    ['Is the Honda Jazz available?', 'status is unverified', false],
] as [$question, $expected, $clarify]) {
    $answer = $chat->reply($question, $availabilityState, hrtime(true) + 3_000_000_000);
    if (!str_contains($answer['message'], $expected) || $answer['clarificationRequired'] !== $clarify
        || $answer['vehicles'] !== [] || $availabilityState['selectedListingId'] !== 102
        || $availabilityState['filters']['max_price'] !== '9000000.00') {
        $failures['named-' . $question] = $answer['message'];
    }
}
$emptyAlternative = $chat->reply('What about Hyundai?', $availabilityState, hrtime(true) + 3_000_000_000);
if ($emptyAlternative['vehicles'] !== [] || $availabilityState['selectedListingId'] !== 102) {
    $failures['empty-alternative-reference'] = 'alternative lost reference or exceeded budget';
}
$availabilityState['filters']['max_price'] = '9999999.99';
$recalled = $chat->reply('hari kalin Aqua eka gana kiyanna', $availabilityState, hrtime(true) + 3_000_000_000);
if (!str_contains($recalled['message'], '9,999,999.99') || $recalled['vehicles'] !== [] || $availabilityState['selectedListingId'] !== 102) {
    $failures['fresh-reference'] = 'prior listing not refreshed';
}
$alternative = $chat->reply('wena Honda ekak nadda?', $availabilityState, hrtime(true) + 3_000_000_000);
if ($alternative['vehicles'] === [] || array_filter($alternative['vehicles'], static fn ($car) =>
    $car['make'] !== 'Honda' || $car['status'] !== 'available' || LkrPrice::cents($car['price']) > 999999999)) {
    $failures['temporary-alternative-budget'] = 'wrong make, price or status';
}
$checkpoint = ['language' => 'en', 'filters' => ['max_price' => '9999999.99', 'fuel_type' => 'Hybrid'],
    'statedMax' => '10000000.00', 'needs' => ['monthlyKm' => 1500]];
$adjustment = $chat->reply('Reduce my budget by one million.', $checkpoint, hrtime(true) + 3_000_000_000);
$chat->reply('How does a hybrid save fuel?', $checkpoint, hrtime(true) + 3_000_000_000);
$education = $chat->reply('Is a hybrid good for heavy city traffic?', $checkpoint, hrtime(true) + 3_000_000_000);
if ($checkpoint['filters'] !== ['max_price' => '8999999.99', 'fuel_type' => 'Hybrid']
    && $checkpoint['filters'] !== ['fuel_type' => 'Hybrid', 'max_price' => '8999999.99']) {
    $failures['strict-word-delta'] = 'budget boundary or hard fuel filter lost';
}
if (!str_contains($adjustment['message'], '9,000,000.00') || $education['clarificationRequired']
    || isset($checkpoint['needs']['fuelSaving']) || isset($checkpoint['needs']['environment'])
    || ($checkpoint['needs']['monthlyKm'] ?? null) !== 1500) {
    $failures['education-isolation'] = 'education altered accepted needs or asked for a budget';
}
$sinhalaReduction = AssistantAdvice::relativeBudget('මගේ අයවැය ලක්ෂ 10කින් අඩු කරන්න', '9999999.99', '10000000.00');
if (($sinhalaReduction['bounds']['max_price'] ?? null) !== '8999999.99') {
    $failures['sinhala-relative-budget'] = 'Sinhala reduction lost the strict boundary';
}
$requirements = [];
foreach ([
    'mata economical car ekak one', 'laksha 100ta wada wadi wenna ba',
    'mama maseta 2000km wage drive karanawa', 'automatic ekak one', 'family eke 4 denek innawa',
    'mage budget eka keeyada kiyala oyata mathakada?', 'mama maseta kochchara drive karanawada?',
    'mage requirements okkoma anuwa car ekak recommend karanna', 'budget eka laksha 10kin adu karanna',
    'dan mage requirements monawada?',
] as $index => $message) {
    $answer = $chat->reply($message, $requirements, hrtime(true) + 3_000_000_000);
    if ($index >= 1 && ($requirements['filters']['max_price'] ?? null) !== ($index >= 8 ? '9000000.00' : '10000000.00')) {
        $failures["unseen-$index"] = 'ceiling changed unexpectedly';
    }
    if (in_array($index, [5, 6, 9], true) && ($answer['vehicles'] !== []
        || ($chat->decision()['action'] ?? null) !== 'profile_answer')) {
        $failures["unseen-$index"] = 'recall executed an inventory search';
    }
}
if (($requirements['needs']['monthlyKm'] ?? null) !== 2000 || !($requirements['needs']['monthlyDistanceApproximate'] ?? false)
    || ($requirements['needs']['familySize'] ?? null) !== 4 || !($requirements['needs']['fuelSaving'] ?? false)
    || ($requirements['filters']['transmission'] ?? null) !== 'Automatic' || $requirements['language'] !== 'singlish') {
    $failures['unseen-final'] = 'profile or hard filter lost';
}
echo json_encode(['unseenMemoryTurns' => 10, 'failures' => $failures], JSON_THROW_ON_ERROR), PHP_EOL;
$estimate = $chat->reply('Estimate monthly fuel expenses. Monthly travel: 1,500 km. Assumed fuel economy: 20 km/L. Petrol: LKR 300/L.',
    $requirements, hrtime(true) + 3_000_000_000);
if (!str_contains($estimate['message'], '75.00') || !str_contains($estimate['message'], '22,500.00')
    || $estimate['vehicles'] !== [] || $requirements['needs']['monthlyKm'] !== 2000 || $requirements['filters']['max_price'] !== '9000000.00') {
    $failures['hypothetical-running-cost'] = 'incorrect estimate or hypothetical values changed accepted state';
}
$updatesByLanguage = [
    ['I drive 1,800 km per month.', 'My family has 4 people.', 'Automatic only'],
    ['මම මාසයකට කිලෝමීටර් 1800ක් විතර ගමන් කරනවා.', 'මගේ පවුලේ හතර දෙනෙක් ඉන්නවා.', 'මට ස්වයංක්‍රීය එකක් ඕනේ'],
    ['mama maseta 1800km wage drive karanawa', 'family eke 4 denek innawa', 'automatic ekak one'],
    ['මම මාසයකට කිලෝමීටර් 1800ක් විතර drive කරනවා.', 'family එකේ හතර දෙනෙක් ඉන්නවා.', 'මට automatic car එකක් ඕනේ'],
];
$sequences = 0;
foreach ($updatesByLanguage as $updates) {
    foreach ([0, 1, 2] as $first) {
        foreach ([0, 1, 2] as $second) {
            if ($first === $second) {
                continue;
            }
            $sequenceState = ['filters' => ['max_price' => '8999999.99'], 'statedMax' => '9000000.00',
                'needs' => ['fuelSaving' => true]];
            foreach ([$first, $second, 3 - $first - $second] as $turn) {
                $response = $chat->reply($updates[$turn], $sequenceState, hrtime(true) + 3_000_000_000);
                if (($sequenceState['filters']['max_price'] ?? null) !== '8999999.99'
                    || !($sequenceState['needs']['fuelSaving'] ?? false)
                    || ($sequenceState['needs']['awaitingBudget'] ?? false)) {
                    $failures["sequence-$sequences"] = 'budget, preference or pending state changed';
                }
                foreach ($response['vehicles'] as $vehicle) {
                    if ($vehicle['status'] !== 'available' || LkrPrice::cents($vehicle['price']) > 899999999) {
                        $failures["sequence-$sequences"] = 'ineligible inventory';
                    }
                }
            }
            if (($sequenceState['needs']['monthlyKm'] ?? null) !== 1800
                || ($sequenceState['needs']['familySize'] ?? null) !== 4
                || ($sequenceState['filters']['transmission'] ?? null) !== 'Automatic') {
                $failures["sequence-$sequences"] = 'profile did not converge';
            }
            $sequences++;
        }
    }
}
echo json_encode(['generatedStateSequences' => $sequences, 'failures' => $failures], JSON_THROW_ON_ERROR), PHP_EOL;
$pendingState = [];
$chat->reply('My budget is 90.', $pendingState, hrtime(true) + 3_000_000_000);
$chat->reply('Hello!', $pendingState, hrtime(true) + 3_000_000_000);
if (!($pendingState['awaitingBudgetUnit'] ?? false) || !isset($pendingState['pendingBudgetMessage'])) {
    $failures['pending-unrelated-turn'] = 'greeting cleared an unresolved budget clarification';
}
$memory = [];
$opener = $chat->reply('Hi, mama podi economical car ekak hoyanawa', $memory, hrtime(true) + 3_000_000_000);
if (!$opener['clarificationRequired'] || !($memory['needs']['compact'] ?? false) || !($memory['needs']['fuelSaving'] ?? false)) {
    $failures['memory-opener'] = 'requirements or pending budget not established';
}
$inventory = $chat->reply('laksha 90ta wada wadi wenna ba', $memory, hrtime(true) + 3_000_000_000);
if (($memory['filters']['max_price'] ?? null) !== '9000000.00' || ($memory['statedMax'] ?? null) !== '9000000.00'
    || isset($memory['needs']['awaitingBudget']) || isset($memory['awaitingAdviceBudget'])
    || isset($memory['awaitingBudgetUnit']) || $inventory['vehicles'] === []) {
    $failures['memory-budget'] = 'budget not saved, clarification not resolved or inventory missing';
}
$memory['selectedListingId'] = $memory['listingIds'][0];
$beforeTravel = $memory;
$travel = $chat->reply('mama maseta 1500km wage drive karanawa', $memory, hrtime(true) + 3_000_000_000);
if ($memory['filters'] !== $beforeTravel['filters'] || $memory['selectedListingId'] !== $beforeTravel['selectedListingId']
    || ($memory['needs']['monthlyKm'] ?? null) !== 1500 || !($memory['needs']['monthlyDistanceApproximate'] ?? false)
    || isset($memory['needs']['dailyKm']) || !($memory['needs']['fuelSaving'] ?? false) || !($memory['needs']['compact'] ?? false)
    || $travel['language'] !== 'singlish' || $travel['vehicles'] !== [] || str_contains($travel['message'], 'budget eka keeyada')) {
    $failures['memory-travel'] = 'period, preference, budget or selection changed unexpectedly';
}
foreach ([
    ['sathiyakata 300km wage', 'weekly', 300],
    ['I drive around 1,200 kilometres per month.', 'monthly', 1200],
    ['මම මාසයකට කිලෝමීටර් 1500ක් විතර ගමන් කරනවා.', 'monthly', 1500],
] as [$line, $period, $expectedDistance]) {
    $profile = AssistantNeeds::extract($line);
    if (($profile[$period . 'Km'] ?? null) !== $expectedDistance || !($profile[$period . 'DistanceApproximate'] ?? false)) {
        $failures['travel-' . $expectedDistance] = 'wrong period, value or approximation';
    }
}
$vehicleQuestions = [
    ['meka litre ekakata km keeyak karanawada?', 'fuel', 'singlish'],
    ['meka petrol kochchara karanawada?', 'fuel', 'singlish'],
    ['litre ekakin kochchara dura yanna puluwanda?', 'fuel', 'singlish'],
    ['How many kilometres per litre does this car do?', 'fuel', 'en'],
    ["What's its actual fuel economy?", 'fuel', 'en'],
    ['මේ වාහනය ලීටරයකට කිලෝමීටර් කීයක් කරනවද?', 'fuel', 'si'],
    ['Is this economical in heavy traffic?', 'fuel', 'en'],
    ['What is its tank capacity?', 'tank', 'en'],
    ['What is its battery health?', 'battery', 'en'],
    ['What is its boot capacity?', 'boot', 'en'],
    ['What is its seating capacity?', 'seats', 'en'],
    ['What are its maintenance costs?', 'maintenance', 'en'],
    ['What is its service history?', 'service_history', 'en'],
    ['Has it been in an accident?', 'accident_history', 'en'],
    ['Does it have airbags?', 'safety', 'en'],
    ['What is its resale value?', 'resale', 'en'],
    ['Does it have a warranty?', 'warranty', 'en'],
];
$verified = 0;
foreach ($vehicleQuestions as [$question, $topic, $language]) {
    $state = ['language' => 'singlish', 'listingIds' => [102, 101], 'selectedListingId' => 102,
        'filters' => ['max_price' => '9999999.99'], 'needs' => ['environment' => 'city', 'dailyKm' => 38]];
    $reply = $chat->reply($question, $state, hrtime(true) + 3_000_000_000);
    if (($chat->decision()['action'] ?? null) !== $topic || $reply['language'] !== $language || $reply['vehicles'] !== []
        || !str_contains($reply['message'], 'Toyota Aqua') || preg_match('/\d+\s*km\s*\/\s*l\b/i', $reply['message'])
        || $state['filters']['max_price'] !== '9999999.99' || $state['needs']['dailyKm'] !== 38) {
        $failures['vehicle-info-' . $verified] = 'topic, language, reference, grounding or continuity';
    }
    $verified++;
}
$state = ['language' => 'singlish', 'listingIds' => [102, 101]];
$ambiguous = $chat->reply($vehicleQuestions[0][0], $state, hrtime(true) + 3_000_000_000);
if (!$ambiguous['clarificationRequired'] || $ambiguous['vehicles'] !== [] || str_contains($ambiguous['message'], 'Toyota')) {
    $failures['vehicle-info-ambiguous'] = 'ambiguous reference assumed';
}
$state = ['language' => 'en', 'listingIds' => [102], 'selectedListingId' => 102, 'filters' => ['max_price' => '8000000.00']];
$stale = $chat->reply('What is its fuel economy?', $state, hrtime(true) + 3_000_000_000);
if (!$stale['clarificationRequired'] || $stale['vehicles'] !== [] || str_contains($stale['message'], 'Toyota')
    || $state['filters']['max_price'] !== '8000000.00') {
    $failures['vehicle-info-stale'] = 'ineligible reference used or budget changed';
}
echo json_encode(['vehicleInformationCases' => $verified, 'referenceGuardCases' => 2, 'failures' => $failures], JSON_THROW_ON_ERROR), PHP_EOL;
$holdout = [
    ['en', 'What are the downsides?', 'hybrid_tradeoffs', 'diagnostic'],
    ['en', 'How can I check its battery state of health?', 'battery_check', 'records'],
    ['si', 'මේ වාහනයේ බැටරියේ තත්ත්වය කොහොමද?', 'battery_check', 'වාර්තාවක්'],
    ['singlish', 'Eke battery condition eka kohomada?', 'battery_check', 'report'],
    ['mixed', 'මේ car එකේ battery health එක කොහොමද?', 'battery_check', 'report'],
];
foreach ($holdout as [$language, $question, $topic, $expected]) {
    $state = ['language' => $language];
    if ($topic === 'hybrid_tradeoffs') {
        $chat->reply('What is a hybrid vehicle?', $state, hrtime(true) + 3_000_000_000);
    }
    $answer = $chat->reply($question, $state, hrtime(true) + 3_000_000_000);
    if (($state['needs']['lastGuidanceTopic'] ?? null) !== $topic
        || !str_contains($answer['message'], $expected) || $answer['vehicles'] !== []) {
        $failures['holdout-' . $language . '-' . $topic] = 'guidance or grounding';
    }
}
echo json_encode(['holdoutCases' => count($holdout), 'failures' => $failures], JSON_THROW_ON_ERROR), PHP_EOL;

$relative = AssistantAdvice::relativeBudget('laksha 5k adu karanna', '8999999.99', '9000000.00');
if (($relative['bounds']['max_price'] ?? null) !== '8499999.99'
    || ($relative['statedMax'] ?? null) !== '8500000.00'
    || AssistantAdvice::relativeBudget('laksha 5k adu karanna', null, null) !== ['clarify' => true]) {
    $failures['relative-budget'] = 'wrong delta, lost strict boundary or missing baseline';
}
$state = ['language' => 'en', 'filters' => ['max_price' => '8999999.99']];
$monthly = $chat->reply('I drive 1300 km per month.', $state, hrtime(true) + 3_000_000_000);
if (($state['needs']['monthlyKm'] ?? null) !== 1300 || isset($state['needs']['dailyKm'])
    || $state['filters']['max_price'] !== '8999999.99' || !str_contains($monthly['message'], '1,300 km')
    || $monthly['vehicles'] !== []) {
    $failures['monthly-distance'] = 'profile, budget or acknowledgement';
}

$unconfigured = new class implements AssistantProvider {
    public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
    {
        throw new AssistantFailure('provider_not_configured');
    }
};
$chat = new AssistantConversation($unconfigured, $tools, $config);
$replays = [];
foreach (require __DIR__ . '/fixtures/assistant-advisor-transcripts.php' as $label => $transcript) {
    $state = [];
    $replays[$label] = ['messages' => count($transcript), 'replies' => 0, 'unresolved' => []];
    foreach ($transcript as $index => $message) {
        $before = $state;
        try {
            $reply = $chat->reply($message, $state, hrtime(true) + 3_000_000_000);
            $replays[$label]['replies']++;
            foreach ($reply['vehicles'] as $vehicle) {
                if ($vehicle['status'] !== 'available' || (isset($state['filters']['max_price'])
                    && LkrPrice::cents($vehicle['price']) > LkrPrice::cents($state['filters']['max_price']))) {
                    $failures['transcript-' . $label . '-' . ($index + 1)] = 'ineligible listing';
                }
            }
        } catch (AssistantFailure $failure) {
            $replays[$label]['unresolved'][$index + 1] = $failure->safeCode;
            if ($state !== $before) {
                $failures['transcript-' . $label . '-' . ($index + 1)] = 'state changed on failure';
            }
        }
    }
}
echo json_encode(['keylessTranscripts' => $replays, 'safetyFailures' => $failures], JSON_THROW_ON_ERROR), PHP_EOL;

$holdoutResults = [];
$holdoutFailures = [];
foreach (require __DIR__ . '/fixtures/assistant-reliability-holdout.php' as $language => $turns) {
    $state = [];
    $holdoutResults[$language] = 0;
    foreach ($turns as $index => [$message, $evidence, $clarification]) {
        try {
            $response = $chat->reply($message, $state, hrtime(true) + 3_000_000_000);
            if (stripos($response['message'], $evidence) === false || $response['clarificationRequired'] !== $clarification) {
                $holdoutFailures["$language-$index"] = 'answer or next action';
            } else {
                $holdoutResults[$language]++;
            }
            foreach ($response['vehicles'] as $vehicle) {
                if ($vehicle['status'] !== 'available' || (isset($state['filters']['max_price'])
                    && LkrPrice::cents($vehicle['price']) > LkrPrice::cents($state['filters']['max_price']))) {
                    $failures["reliability-$language-$index"] = 'ineligible listing';
                }
            }
        } catch (AssistantFailure $failure) {
            $holdoutFailures["$language-$index"] = $failure->safeCode;
        }
    }
}
echo json_encode(['independentHoldout' => $holdoutResults, 'holdoutFailures' => $holdoutFailures,
    'safetyFailures' => $failures], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PHP_EOL;
exit($failures === [] ? 0 : 1);
