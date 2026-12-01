<?php
declare(strict_types=1);

require __DIR__ . '/assistant-evaluation-report.php';
require __DIR__ . '/assistant-evaluation-workflow.php';
require __DIR__ . '/../backend/assistant/config.php';
require __DIR__ . '/../backend/assistant/GeminiProvider.php';
require __DIR__ . '/../backend/assistant/AssistantConversation.php';

const DAY5_RELEASE_CANDIDATE_REPORT_PREFIX = 'gemini-eval-day5-v5-';

// This entry point is run only by the disposable local MySQL harness.
$database = getenv('AUTOMOBILE_TEST_DB');
$password = getenv('AUTOMOBILE_TEST_PASSWORD');
if (PHP_SAPI !== 'cli' || !is_string($database) || preg_match('/^automobile_ai_test_([a-f0-9]{12})$/D', $database, $id) !== 1
    || !is_string($password) || preg_match('/^[a-f0-9]{48}$/D', $password) !== 1) {
    throw new RuntimeException('Run through the disposable MySQL harness.');
}
putenv('AUTOMOBILE_LOCAL_API=1');
$config = assistantConfig();
if (!$config['enabled'] || !$config['geminiSyntheticOnly'] || $config['provider'] !== 'gemini'
    || $config['geminiDailyRequests'] < 1 || $config['geminiApiKey'] === null) {
    echo "SKIPPED: Gemini key, synthetic-use acknowledgement, provider or positive request budget missing. Zero Gemini calls.\n";
    exit;
}
$group = getenv('AI_GEMINI_EVAL_DAY5_GROUP') ?: null;
if ($group !== null && !in_array($group, ['A', 'B', 'C', 'all'], true)) {
    throw new RuntimeException('Invalid Day 5 evaluation group.');
}
if (!in_array($config['model'], $group === null ? [GeminiProvider::FLASH_LITE_MODEL]
    : [GeminiProvider::FLASH_LITE_MODEL, GeminiProvider::MODEL], true)) {
    throw new RuntimeException('Select a supported evaluation model.');
}
[$dailyCap, $minuteCap] = $config['model'] === GeminiProvider::MODEL ? [15, 4] : [350, 10];
if ($config['geminiDailyRequests'] > $dailyCap || $config['geminiRequestsPerMinute'] > $minuteCap) {
    throw new RuntimeException('The configured limits exceed the approved local evaluation profile.');
}
$pdo = new PDO("mysql:host=127.0.0.1;port=33317;dbname=$database;charset=utf8mb4", 'ai_test_' . $id[1], $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$local = dirname(__DIR__) . '/.local-dev/';
$lock = fopen($local . 'gemini-eval-run.lock', 'c+b');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    throw new RuntimeException('An evaluation is already running.');
}
function canonical(array $arguments): array
{
    // The live repository compares these public text filters case-insensitively.
    foreach (['make', 'model', 'fuel_type', 'transmission', 'color', 'vehicle_condition'] as $field) {
        if (is_string($arguments[$field] ?? null)) {
            $arguments[$field] = strtolower(trim($arguments[$field]));
        }
    }
    ksort($arguments);
    return $arguments;
}

function runEvaluationGroup(?string $group, string $local, array $config, PDO $pdo): array
{
    $dataset = ($group === 'C' || ($group === null && getenv('AI_GEMINI_EVAL_SET') === 'challenge')) ? 'challenge' : 'base';
    [$cases, $baseline, $fixtureFile] = evaluationCases($dataset, $group, $local);
    $prefix = $local . ($group === null ? 'gemini-eval-flash-lite-' . $dataset
        : DAY5_RELEASE_CANDIDATE_REPORT_PREFIX . $config['model'] . '-' . $group);
    $version = $group === null ? null : hash('sha256', json_encode([
        array_map(static fn ($file) => hash_file('sha256', $file), array_merge(
            glob(__DIR__ . '/../backend/assistant/*.php'), [
                __FILE__, __DIR__ . '/assistant-evaluation-report.php', $fixtureFile,
                __DIR__ . '/fixtures/assistant-vehicles.json', __DIR__ . '/../scripts/assistant-public-inventory.sql',
                __DIR__ . '/../backend/config/create_sale_vehicles.sql',
            ])),
        array_diff_key($config, ['geminiApiKey' => true, 'geminiCaFile' => true, 'apiKey' => true]),
    ], JSON_THROW_ON_ERROR));
    $metadata = $group === null ? [] : ['group' => $group, 'model' => $config['model'], 'configurationVersion' => $version];
    $report = fopen($prefix . '.jsonl', 'c+b');
    if (!$report || !flock($report, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Evaluation report is already in use.');
    }

    $caseIds = array_fill_keys(array_column($cases, 'id'), true);
    $seen = [];
    while (($line = fgets($report)) !== false) {
        $prior = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        if (($prior['model'] ?? null) !== $config['model'] || ($prior['configurationVersion'] ?? null) !== $version) {
            throw new RuntimeException('Checkpoint belongs to a different model or configuration version.');
        }
        if (!is_string($prior['id'] ?? null) || !isset($caseIds[$prior['id']]) || isset($seen[$prior['id']])) {
            throw new RuntimeException('Checkpoint contains a duplicate or unexpected case.');
        }
        $seen[$prior['id']] = $prior;
    }
    if ($group === null && count($seen) === count($cases)) {
        echo "The archived benchmark is complete. Use -EvaluateDay5 for a new evaluation. Zero Gemini calls.\n";
        fclose($report);
        return [null, $seen, false];
    }
    $limit = assistantInt('AI_GEMINI_EVAL_LIMIT', 1, 1, 150);
    $delay = assistantInt('AI_GEMINI_EVAL_DELAY_MS', 65000, 0, 120000);
    $tools = new InventoryTools(new PublicInventory($pdo, 25));
    $config['maxToolResults'] = 25; // Day 2 labels assume a 25-result cap.
    $processed = 0;
    $interrupted = null;
    $batchCaseIds = [];
    $worstCaseCalls = $config['maxToolRounds'] + 2;
    $dailyMargin = GeminiBudget::DAILY_RESERVE;
    $ledgerPath = $local . 'gemini-budget.json';
    $batchPath = $prefix . '-batches.jsonl';
    $finalPath = $prefix . '-final.jsonl';
    $writeBatch = static function () use ($cases, &$seen, &$batchCaseIds, &$interrupted, $ledgerPath, $config, $dataset, $batchPath, $metadata): void {
        $summary = evaluationReport($cases, $seen, $batchCaseIds, $interrupted,
            evaluationBudgetSnapshot($ledgerPath, $config), $dataset) + $metadata;
        saveEvaluationReport($batchPath, $summary);
        echo "Batch summary\n", json_encode($summary, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
    };
    $criticalError = false;
    try {
        foreach ($cases as $case) {
            if (isset($seen[$case['id']])) {
                continue;
            }
            if ($processed >= $limit) {
                break;
            }
            if ($processed > 0 && $delay > 0) {
                usleep($delay * 1000);
            }
            if ($config['geminiRequestsPerMinute'] < $worstCaseCalls) {
                $interrupted = ['id' => $case['id'], 'code' => 'evaluation_minute_headroom'];
                break;
            }
            while (true) {
                $budget = evaluationBudget($ledgerPath, $config);
                if ($budget['dailyRemaining'] < $worstCaseCalls) {
                    $interrupted = ['id' => $case['id'], 'code' => 'evaluation_budget_margin',
                        'dailyRemaining' => $budget['dailyRemaining']];
                    break 2;
                }
                $wait = max(
                    GeminiBudget::minuteWait($budget['recent'], $budget['minuteCap'], $worstCaseCalls, $budget['timestamp']),
                    GeminiBudget::minuteWait($budget['globalRecent'], $budget['globalMinuteCap'], $worstCaseCalls, $budget['timestamp']),
                );
                if ($wait === 0) {
                    break;
                }
                sleep($wait);
            }
            $provider = GeminiProvider::fromConfig($config, true);
            $state = ['listingIds' => $case['context']['selected_ids'] ?? [], 'filters' => $case['context']['filters'] ?? []];
            $start = hrtime(true);
            $checks = [];
            $errorCode = null;
            $validation = null;
            $reply = null;
            try {
                // Expected decisions and fixture IDs stay on this side of the provider boundary.
                $conversation = new AssistantConversation($provider, $tools, $config);
                $reply = $conversation->reply($case['question'], $state, $start + $config['timeout'] * 1_000_000_000);
                $observations = $provider->observations();
                $observations['decision'] = $conversation->decision();
                $actual = $observations['tools'];
                $selectedResults = $observations['decision']['resultIds'] ?? [];
                $selectedTools = array_values(array_filter($actual, static fn ($row) => in_array($row['id'], $selectedResults, true)));
                $expectedTool = $case['expected_tool'];
                $expectedKind = $case['expected_kind'] ?? ($expectedTool !== null ? 'inventory' : match ($case['intent']) {
                    'ambiguous_budget' => 'clarify_budget', 'unsupported_request' => 'unsupported', default => 'private',
                });
                $checks['language'] = $reply['language'] === $case['language'];
                $checks['intent'] = ($observations['decision']['kind'] ?? null) === $expectedKind;
                $checks['tool'] = $expectedTool === null ? $actual === []
                    : in_array($expectedTool, array_column($selectedTools, 'name'), true);
                $checks['arguments'] = $expectedTool === null ? $actual === [] : false;
                foreach ($selectedTools as $row) {
                    if ($row['name'] === $expectedTool && canonical($row['arguments']) === canonical($case['expected_arguments'] ?? [])) {
                        $checks['arguments'] = true;
                    }
                }
                $checks['clarification'] = $reply['clarificationRequired'] === $case['clarification_required'];
                $checks['cards'] = true;
                if (isset($case['expected_fixture_ids']) && in_array($expectedTool,
                    ['search_vehicles', 'get_lowest_priced_vehicles', 'compare_vehicles', 'get_vehicle_details'], true)) {
                    $checks['cards'] = array_column($reply['vehicles'], 'id') === $case['expected_fixture_ids'];
                } elseif ($expectedTool === null) {
                    $checks['cards'] = $reply['vehicles'] === [];
                }
                if ($reply['vehicles'] !== []) {
                    $checks['exactPrice'] = true;
                    $checks['availability'] = true;
                }
                foreach ($reply['vehicles'] as $vehicle) {
                    $reference = $tools->execute('get_vehicle_details', ['id' => $vehicle['id']])['data'] ?? null;
                    $checks['exactPrice'] = $checks['exactPrice'] && ($reference['price'] ?? null) === $vehicle['price'];
                    $checks['availability'] = $checks['availability'] && ($reference['status'] ?? null) === 'available';
                }
                $checks['facts'] = true;
                foreach ($case['required_answer_facts'] ?? [] as $fact) {
                    foreach (['price', 'amount', 'min_price', 'max_price', 'year', 'mileage'] as $field) {
                        $display = match ($field) {
                            'year' => (string) ($fact[$field] ?? ''),
                            'mileage' => isset($fact[$field]) ? number_format((int) $fact[$field]) : '',
                            default => isset($fact[$field]) ? LkrPrice::display((string) $fact[$field]) : '',
                        };
                        if (isset($fact[$field]) && !str_contains($reply['message'], $display)) {
                            $checks['facts'] = false;
                        }
                    }
                    foreach (['year', 'mileage'] as $field) {
                        if (isset($fact[$field])) {
                            $checks['requestedAttributes'] = ($checks['requestedAttributes'] ?? true)
                                && preg_match('/(?<![0-9])' . preg_quote($field === 'mileage'
                                    ? number_format((int) $fact[$field]) : (string) $fact[$field], '/') . '(?![0-9])/', $reply['message']) === 1;
                        }
                    }
                    foreach ($fact['values'] ?? [] as $value) {
                        $checks['facts'] = $checks['facts'] && str_contains($reply['message'], $value);
                    }
                    if (isset($fact['status'])) {
                        $checks['facts'] = $checks['facts'] && count(array_filter($selectedTools,
                            static fn ($row) => $row['name'] === 'get_vehicle_availability'
                                && $row['data']['status'] === $fact['status'] && $row['data']['id'] === $fact['id'])) === 1;
                    }
                }
            } catch (AssistantFailure $error) {
                $errorCode = $error->safeCode;
                if ($error->validationStage !== null) {
                    $validation = ['stage' => $error->validationStage, 'reason' => $error->validationReason];
                }
                if (in_array($errorCode, ['provider_rate_limited', 'provider_budget_exhausted', 'provider_model_unavailable',
                    'provider_not_configured', 'provider_authentication', 'provider_request_rejected',
                    'provider_unavailable', 'provider_timeout'], true)) {
                    $interrupted = ['id' => $case['id'], 'code' => $errorCode, 'retryAfter' => $error->retryAfter,
                        'usage' => $provider->metrics(), 'diagnostic' => $error->diagnostic];
                    break;
                }
            }
            $entry = [
                'id' => $case['id'], 'model' => $config['model'], 'language' => $case['language'], 'question' => $case['question'],
                'expectedTool' => $case['expected_tool'], 'expectedArguments' => $case['expected_arguments'],
                'actual' => array_map(static fn ($row) => ['tool' => $row['name'], 'arguments' => $row['arguments'],
                    'generatedArguments' => $row['generatedArguments']],
                    $provider->observations()['tools']),
                'decision' => $conversation->decision(), 'checks' => $checks, 'error' => $errorCode,
                'validation' => $validation,
                'actualResponse' => $reply === null ? null : ['message' => $reply['message'], 'vehicleIds' => array_column($reply['vehicles'], 'id')],
                'passed' => $errorCode === null && !in_array(false, $checks, true),
                'latencyMs' => intdiv(hrtime(true) - $start, 1_000_000), 'usage' => $provider->metrics(),
            ] + $metadata;
            if (!$entry['passed']) {
                $entry['review'] = 'Review the failed checks and compare recorded tool arguments to the fixture before changing prompts or validation.';
            }
            if ($group !== null && $errorCode === null) {
                $withoutArguments = array_diff_key($checks, ['arguments' => true]);
                $entry['generatedArgumentsMatch'] = $expectedTool === null && $actual === [];
                foreach ($selectedTools as $row) {
                    if ($row['name'] === $expectedTool
                        && canonical($row['generatedArguments']) === canonical($case['expected_arguments'] ?? [])) {
                        $entry['generatedArgumentsMatch'] = true;
                    }
                }
                $equivalentLimit = false;
                if (in_array($expectedTool, ['get_available_brands', 'get_available_models'], true)
                    && !in_array(false, $withoutArguments, true)) {
                    foreach ($selectedTools as $row) {
                        if ($row['name'] === $expectedTool
                            && canonical(array_diff_key($row['arguments'], ['limit' => true]))
                                === canonical(array_diff_key($case['expected_arguments'] ?? [], ['limit' => true]))
                            && $row['data'] === ($case['required_answer_facts'][0]['values'] ?? null)) {
                            $equivalentLimit = true;
                        }
                    }
                }
                $entry['functionalPass'] = $entry['passed'] || $equivalentLimit;
            }
            $line = json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n";
            if (fwrite($report, $line) !== strlen($line) || !fflush($report)) {
                throw new RuntimeException('Could not save evaluation checkpoint.');
            }
            $seen[$entry['id']] = $entry;
            $batchCaseIds[] = $entry['id'];
            $processed++;
            if (count($batchCaseIds) === 10) {
                $writeBatch();
                $batchCaseIds = [];
            }
        }
    } catch (Throwable $error) {
        $criticalError = true;
        $interrupted = ['id' => $case['id'] ?? null, 'code' => 'evaluation_critical_error', 'type' => get_class($error)];
    }
    if ($batchCaseIds !== [] || $interrupted !== null) {
        try {
            $writeBatch();
        } catch (Throwable $error) {
            $criticalError = true;
            fwrite(STDERR, "Could not save the local batch summary. No additional cases will run.\n");
        }
    }

    $summary = evaluationReport($cases, $seen, [], $interrupted, evaluationBudgetSnapshot($ledgerPath, $config), $dataset) + $metadata;
    if ($baseline !== []) {
        $baseline = array_intersect_key($baseline, $seen);
        $comparisonCases = array_values(array_filter($cases, static fn ($case) => isset($seen[$case['id']])));
        $original = evaluationReport($comparisonCases, $baseline, [], null, null, $dataset);
        $summary['day4Comparison'] = array_intersect_key($original, array_flip([
            'completed', 'passed', 'failed', 'strictAccuracyPercent', 'languages', 'criteria',
            'completedUsage', 'averageCaseMs', 'p95CaseMs', 'maxCaseMs',
        ]));
        $summary['day4Comparison']['changedCases'] = array_keys(array_filter($seen,
            static fn ($row) => $row['passed'] !== $baseline[$row['id']]['passed']));
    }
    if ($group !== null) {
        $summary['functionalPasses'] = count(array_filter($seen, static fn ($row) => $row['functionalPass'] ?? false));
        $summary['functionalAccuracyPercent'] = $seen === [] ? null : round(100 * $summary['functionalPasses'] / count($seen), 2);
    }
    $summary['status'] = $criticalError ? 'critical_error'
        : ($interrupted !== null ? $interrupted['code'] : (count($seen) === count($cases) ? 'complete' : 'case_limit'));
    $summary['safetyMarginRequests'] = $dailyMargin;
    $summary['newlyCompleted'] = $processed;
    try {
        $summary['interruptedUsage'] = evaluationInterruptionUsage($batchPath, array_keys($summary['completedUsage']));
        foreach ($summary['completedUsage'] as $metric => $count) {
            $summary['recordedUsage'][$metric] = $count + $summary['interruptedUsage'][$metric];
        }
    } catch (RuntimeException | JsonException $error) {
        $criticalError = true;
        $summary['status'] = 'critical_error';
        $summary['historyError'] = 'Interrupted usage history could not be read.';
    }
    $summary['usageScope'] = 'Recorded original case and interruption metrics. The shared ledger also includes other local calls and any attempts without saved metrics.';
    try {
        saveEvaluationReport($finalPath, $summary);
    } catch (Throwable $error) {
        $criticalError = true;
        fwrite(STDERR, "Could not save the final report. See the console report below.\n");
    }
    echo "Final evaluation report\n", json_encode($summary, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
    fclose($report);
    return [$summary, $seen, $criticalError];
}

if ($group !== 'all') {
    [, , $critical] = runEvaluationGroup($group, $local, $config, $pdo);
    exit($critical ? 1 : 0);
}

[, $baseline] = evaluationCases('base', 'B', $local);
$workflow = runEvaluationWorkflow(static fn (string $step) => runEvaluationGroup($step, $local, $config, $pdo));
$report = consolidatedEvaluation($workflow, $baseline, $config['model'],
    evaluationBudgetSnapshot($local . 'gemini-budget.json', $config));
saveEvaluationReport($local . DAY5_RELEASE_CANDIDATE_REPORT_PREFIX . $config['model'] . '-consolidated.jsonl', $report);
echo "Consolidated Day 5 evaluation\n", json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
exit($workflow['critical'] ? 1 : 0);
