<?php
declare(strict_types=1);

require __DIR__ . '/../backend/assistant/config.php';
require __DIR__ . '/../backend/assistant/GeminiProvider.php';
require __DIR__ . '/../backend/assistant/AssistantConversation.php';

$database = getenv('AUTOMOBILE_TEST_DB');
$password = getenv('AUTOMOBILE_TEST_PASSWORD');
if (!is_string($database) || !preg_match('/^automobile_ai_test_([a-f0-9]{12})$/D', $database, $id)
    || !is_string($password) || !preg_match('/^[a-f0-9]{48}$/D', $password)) {
    throw new RuntimeException('Run through the disposable MySQL harness.');
}
$pdo = new PDO("mysql:host=127.0.0.1;port=33317;dbname=$database;charset=utf8mb4", 'ai_test_' . $id[1], $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$config = assistantConfig();
$config['localSearch'] = true;
$config['maxToolResults'] = 5;
$dialogues = require __DIR__ . '/fixtures/assistant-live-acceptance.php';
$tools = new InventoryTools(new PublicInventory($pdo, $config['maxToolResults']));
$oracle = array_column(json_decode(file_get_contents(__DIR__ . '/fixtures/assistant-vehicles.json'), true,
    flags: JSON_THROW_ON_ERROR), null, 'id');
$mode = $argv[1] ?? 'disabled';
$live = $mode === 'acceptance-live';
$profiles = [
    'disabled' => null,
    'flash-quota' => GeminiProvider::MODEL,
    'flash-lite-quota' => GeminiProvider::FLASH_LITE_MODEL,
];
if (!$live && !array_key_exists($mode, $profiles)) {
    throw new RuntimeException('Select an offline acceptance mode.');
}
$ledger = null;
if ($live) {
    $language = getenv('AI_ACCEPTANCE_LANGUAGE');
    $headroom = getenv('AI_ACCEPTANCE_PROVIDER_DAILY_REMAINING');
    $minuteHeadroom = getenv('AI_ACCEPTANCE_PROVIDER_MINUTE_REMAINING');
    $worstCase = $config['maxToolRounds'] + 2;
    if (getenv('AI_ACCEPTANCE_AUTHORIZED_FREE_TIER') !== '1' || !$config['enabled']
        || !isset($dialogues[$language]) || !in_array($config['model'], array_filter($profiles), true)
        || !is_string($headroom) || !preg_match('/^[0-9]+$/D', $headroom) || (int) $headroom < $worstCase
        || !is_string($minuteHeadroom) || !preg_match('/^[0-9]+$/D', $minuteHeadroom)) {
        throw new RuntimeException('Live acceptance requires authorization and verified Free tier headroom for one language.');
    }
    $local = dirname(__DIR__) . '/.local-dev/';
    $runLock = fopen($local . 'gemini-eval-run.lock', 'c+b');
    if (!$runLock || !flock($runLock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Another evaluation is in progress.');
    }
    $snapshot = GeminiBudget::fromConfig($local . 'gemini-budget.json', $config)->snapshot();
    if ($snapshot['dailyRemaining'] < $worstCase || $snapshot['minuteCap'] < 3
        || min((int) $minuteHeadroom, $snapshot['modelMinuteRemaining'], $snapshot['globalMinuteRemaining']) < min($snapshot['minuteCap'], $worstCase)) {
        throw new RuntimeException('Insufficient provider or local headroom after the shared safety reserve.');
    }
    $dialogues = [$language => $dialogues[$language]];
} else {
    $ledger = tempnam(sys_get_temp_dir(), 'dn-acceptance-');
    if ($ledger === false) {
        throw new RuntimeException('Cannot create the isolated quota fixture.');
    }
    $today = new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles'));
    $fixedClock = static fn (): DateTimeImmutable => $today;
    file_put_contents($ledger, json_encode(['day' => $today->format('Y-m-d'), 'count' => 345, 'recent' => []], JSON_THROW_ON_ERROR));
}
$transportCalls = 0;
$send = static function () use (&$transportCalls): never {
    $transportCalls++;
    throw new RuntimeException('Offline acceptance unexpectedly reached the transport.');
};

$results = [];
$passed = false;
try {
    foreach ($dialogues as $language => $turns) {
        $state = [];
        foreach ($turns as [$message, $route, $permittedTools, $ids, $evidence]) {
            $model = $live ? $config['model'] : $profiles[$mode];
            $provider = $live && $route === 'model' ? GeminiProvider::fromConfig($config, true)
                : ($live || $model === null ? new class implements AssistantProvider {
                public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
                {
                    throw new AssistantFailure('provider_not_configured');
                }
            } : new GeminiProvider($model, 'offline-fixture', $send,
                new GeminiBudget($ledger, $model, $model === GeminiProvider::MODEL ? 15 : 350,
                    $model === GeminiProvider::MODEL ? 4 : 10, clock: $fixedClock)));
            $conversation = new AssistantConversation($provider, $tools, $config);
            $started = hrtime(true);
            $reply = null;
            $error = null;
            try {
                $reply = $conversation->reply($message, $state, $started + ($live ? $config['timeout'] : 5) * 1_000_000_000);
            } catch (AssistantFailure $failure) {
                $error = $failure->safeCode;
            }
            $expectedError = !$live && $route === 'model'
                ? ($model === null ? 'provider_not_configured' : 'provider_budget_exhausted') : null;
            $pass = $error === $expectedError;
            $metrics = $provider instanceof GeminiProvider ? $provider->metrics() : null;
            if ($route === 'local' || $live) {
                $decision = $conversation->decision();
                $actualTools = $decision['tools'] ?? [];
                $pass = $pass && ($reply['language'] ?? null) === $language
                    && array_column($reply['vehicles'] ?? [], 'id') === $ids
                    && ($route === 'local' ? $actualTools === $permittedTools && ($metrics['requests'] ?? 0) === 0
                        : $actualTools !== [] && array_diff($actualTools, $permittedTools) === [] && $metrics['requests'] > 0);
                foreach ($evidence as $fact) {
                    $pass = $pass && str_contains($reply['message'] ?? '', $fact);
                }
                foreach ($reply['vehicles'] ?? [] as $vehicle) {
                    foreach (['price', 'status', 'mileage', 'year', 'engine_cc', 'fuel_type', 'transmission'] as $field) {
                        $pass = $pass && $vehicle[$field] === $oracle[$vehicle['id']][$field];
                    }
                }
            }
            $results[] = ['language' => $language, 'message' => $message, 'route' => $route, 'pass' => $pass,
                'error' => $error, 'observedIds' => array_column($reply['vehicles'] ?? [], 'id'),
                'observedLanguage' => $reply['language'] ?? null,
                'transportAttempts' => $metrics['requests'] ?? 0, 'usage' => $live ? $metrics : null,
                'latencyMs' => round((hrtime(true) - $started) / 1e6, 2)];
            if ($live && !$pass) {
                break 2;
            }
        }
    }
    if (!$live && (file_exists($ledger . '.requests.jsonl') || $transportCalls !== 0)) {
        throw new RuntimeException('Offline quota fixture unexpectedly recorded an upstream attempt.');
    }
    $localPassed = count(array_filter($results, static fn (array $turn): bool => $turn['pass'] && $turn['route'] === 'local'));
    echo json_encode(['mode' => $mode, 'model' => $live ? $config['model'] : null,
        'fixtureSha256' => hash_file('sha256', __DIR__ . '/fixtures/assistant-live-acceptance.php'),
        'recordedAtUtc' => gmdate(DATE_ATOM), 'turns' => count($results), 'localPassed' => $localPassed,
        'externalCalls' => array_sum(array_column($results, 'transportAttempts')), 'results' => $results],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PHP_EOL;
    $passed = !in_array(false, array_column($results, 'pass'), true);
} finally {
    if ($ledger !== null) {
        unlink($ledger);
    }
}
exit($passed ? 0 : 1);
