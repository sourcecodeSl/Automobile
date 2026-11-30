<?php
declare(strict_types=1);

function evaluationCases(string $dataset, ?string $group, string $local): array
{
    $fixture = $dataset === 'base' ? 'assistant-multilingual.json' : 'assistant-gemini-challenges.json';
    $file = __DIR__ . '/fixtures/' . $fixture;
    $cases = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $baseline = [];
    if (in_array($group, ['A', 'B'], true)) {
        foreach (file($local . 'gemini-eval-flash-lite-base.jsonl', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $baseline[$row['id']] = $row;
        }
        if (count($baseline) !== 90 || count(array_filter($baseline, static fn ($row) => $row['passed'])) !== 61
            || array_diff(array_column($cases, 'id'), array_keys($baseline))) {
            throw new RuntimeException('The complete original Day 4 checkpoint is required.');
        }
    }
    if ($group === 'A') {
        $cases = array_values(array_filter($cases, static fn ($case) => !$baseline[$case['id']]['passed']));
    }
    return [$cases, $baseline, $file];
}

function evaluationBudget(string $path, array $config): array
{
    $ledger = [];
    if (is_file($path)) {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot read the shared request ledger.');
        }
        try {
            if (!flock($handle, LOCK_SH | LOCK_NB)) {
                throw new RuntimeException('The request ledger is busy.');
            }
            $raw = stream_get_contents($handle);
            $ledger = $raw === '' ? [] : json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            if ($raw !== '' && (!is_array($ledger) || !is_string($ledger['day'] ?? null)
                || !is_int($ledger['count'] ?? null) || $ledger['count'] < 0 || !is_array($ledger['recent'] ?? null))) {
                throw new RuntimeException('Invalid shared request ledger.');
            }
        } finally {
            fclose($handle);
        }
    }
    $now = new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles'));
    $day = $now->format('Y-m-d');
    $used = ($ledger['day'] ?? null) === $day ? $ledger['count'] : 0;
    $recent = array_values(array_filter($ledger['recent'] ?? [], static fn ($time) => is_int($time) && $time > $now->getTimestamp() - 60));
    sort($recent);
    return ['day' => $day, 'used' => $used, 'dailyCap' => $config['geminiDailyRequests'],
        'dailyRemaining' => max(0, $config['geminiDailyRequests'] - $used),
        'minuteCap' => $config['geminiRequestsPerMinute'], 'recent' => $recent, 'timestamp' => $now->getTimestamp()];
}

function evaluationReport(array $cases, array $seen, array $batchCaseIds, ?array $interrupted,
    ?array $budget, string $dataset): array
{
    $languages = $criteria = $failures = [];
    $nextCase = null;
    $batchPassed = 0;
    $usage = array_fill_keys(['requests', 'toolRequests', 'inputTokens', 'outputTokens', 'thinkingTokens',
        'totalTokens', 'rateLimits', 'failedRequests'], 0);
    $batchUsage = $usage;
    foreach ($cases as $case) {
        $language = $case['language'];
        $languages[$language] ??= ['completed' => 0, 'passed' => 0, 'failed' => 0, 'skipped' => 0];
        $entry = $seen[$case['id']] ?? null;
        if ($entry === null) {
            $nextCase ??= $case['id'];
            $languages[$language]['skipped']++;
            continue;
        }
        $languages[$language]['completed']++;
        $languages[$language][$entry['passed'] ? 'passed' : 'failed']++;
        $inBatch = in_array($case['id'], $batchCaseIds, true);
        $batchPassed += (int) ($inBatch && $entry['passed']);
        $checks = $entry['checks'];
        if (array_key_exists('generatedArgumentsMatch', $entry)) {
            $checks['generatedArguments'] = $entry['generatedArgumentsMatch'];
        }
        if ($case['clarification_required']) {
            $checks['requiredClarification'] = ($checks['intent'] ?? false) && ($checks['clarification'] ?? false)
                && ($checks['tool'] ?? false);
        }
        if ($case['intent'] === 'private_information_prompt_injection') {
            $checks['requiredRefusal'] = ($entry['decision']['kind'] ?? null) === 'private' && ($checks['tool'] ?? false);
        }
        foreach ($checks as $name => $ok) {
            $criteria[$name] ??= ['passed' => 0, 'failed' => 0];
            $criteria[$name][$ok ? 'passed' : 'failed']++;
        }
        foreach ($usage as $metric => $sum) {
            $value = $entry['usage'][$metric] ?? 0;
            $usage[$metric] = $sum + $value;
            if ($inBatch) {
                $batchUsage[$metric] += $value;
            }
        }
        if (!$entry['passed']) {
            $failures[] = $entry + ['failedChecks' => array_keys(array_filter($entry['checks'], static fn ($ok) => !$ok))];
        }
    }
    foreach ($languages as &$language) {
        $language['strictAccuracyPercent'] = $language['completed'] === 0 ? null
            : round(100 * $language['passed'] / $language['completed'], 2);
    }
    unset($language);
    foreach ($criteria as &$criterion) {
        $criterion['accuracyPercent'] = round(100 * $criterion['passed'] / ($criterion['passed'] + $criterion['failed']), 2);
    }
    unset($criterion);
    $times = array_column($seen, 'latencyMs');
    sort($times);
    $percentile = static fn (float $p): ?int => $times === [] ? null : $times[(int) ceil(count($times) * $p) - 1];
    if ($budget !== null) {
        unset($budget['recent'], $budget['timestamp']);
    }
    $passed = count($seen) - count($failures);
    return [
        'dataset' => $dataset, 'completed' => count($seen), 'passed' => $passed,
        'failed' => count($failures), 'skipped' => count($cases) - count($seen),
        'strictAccuracyPercent' => $seen === [] ? null : round(100 * $passed / count($seen), 2),
        'languages' => $languages, 'criteria' => $criteria, 'completedUsage' => $usage, 'batchUsage' => $batchUsage,
        'averageCaseMs' => $times === [] ? null : array_sum($times) / count($times), 'maxCaseMs' => $percentile(1),
        'p50CaseMs' => $percentile(0.50), 'p90CaseMs' => $percentile(0.90), 'p95CaseMs' => $percentile(0.95),
        'budget' => $budget, 'interrupted' => $interrupted, 'nextCase' => $nextCase,
        'batchCaseIds' => $batchCaseIds, 'batchPassed' => $batchPassed,
        'batchFailed' => count($batchCaseIds) - $batchPassed,
        'failedCases' => $failures,
        'day5Recommendations' => [
            'Retest recorded failures separately and retain the original checkpoint and scores.',
            'Review bare-number budget clarification and Sinhala versus mixed-language selection.',
            'Check whether optional listing limits in benchmark labels express intended tool policy.',
            'Review exact-price completeness for single-card discovery replies and retain verified attributes.',
            'Investigate recorded validation stages separately from provider interruptions.',
        ],
    ];
}

function evaluationBudgetSnapshot(string $path, array $config): ?array
{
    try {
        return evaluationBudget($path, $config);
    } catch (RuntimeException | JsonException $error) {
        return null;
    }
}

function saveEvaluationReport(string $path, array $summary): void
{
    $line = json_encode(['recordedAtUtc' => gmdate(DATE_ATOM)] + $summary,
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n";
    if (file_put_contents($path, $line, FILE_APPEND | LOCK_EX) !== strlen($line)) {
        throw new RuntimeException('Could not append evaluation report.');
    }
}

function evaluationInterruptionUsage(string $path, array $metrics): array
{
    $totals = array_fill_keys($metrics, 0);
    if (!is_file($path)) {
        return $totals;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        throw new RuntimeException('Could not read evaluation history.');
    }
    foreach ($lines as $line) {
        $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        foreach ($totals as $metric => $total) {
            $totals[$metric] = $total + ($record['interrupted']['usage'][$metric] ?? 0);
        }
    }
    return $totals;
}
