<?php
declare(strict_types=1);

function runEvaluationWorkflow(callable $runGroup): array
{
    $groups = [];
    foreach (['A', 'B', 'C'] as $group) {
        try {
            [$summary, $seen, $critical] = $runGroup($group);
        } catch (Throwable $error) {
            return ['groups' => $groups, 'nextGroup' => $group, 'status' => 'critical_error', 'critical' => true,
                'errorType' => get_class($error)];
        }
        $groups[$group] = ['summary' => $summary, 'cases' => $seen];
        if ($critical || $summary['status'] !== 'complete') {
            return ['groups' => $groups, 'nextGroup' => $group,
                'status' => $critical ? 'critical_error' : $summary['status'], 'critical' => $critical];
        }
    }
    return ['groups' => $groups, 'nextGroup' => null, 'status' => 'complete', 'critical' => false];
}

function consolidatedEvaluation(array $workflow, array $baseline, string $model, ?array $budget): array
{
    $groups = [];
    $latencies = [];
    $usage = array_fill_keys(['requests', 'toolRequests', 'inputTokens', 'outputTokens', 'thinkingTokens',
        'totalTokens', 'rateLimits', 'failedRequests'], 0);
    $usageComplete = !$workflow['critical'];
    foreach (['A' => 29, 'B' => 90, 'C' => 60] as $group => $target) {
        $record = $workflow['groups'][$group] ?? null;
        if ($record === null) {
            $groups[$group] = ['target' => $target, 'status' => 'pending', 'completed' => 0,
                'strictAccuracyPercent' => null, 'functionalAccuracyPercent' => null];
            continue;
        }
        $summary = $record['summary'];
        $groups[$group] = ['target' => $target] + array_diff_key($summary, array_flip(['failedCases', 'batchCaseIds',
            'batchUsage', 'batchPassed', 'batchFailed', 'day5Recommendations', 'day4Comparison']));
        $latencies = array_merge($latencies, array_column($record['cases'], 'latencyMs'));
        $usageComplete = $usageComplete && isset($summary['recordedUsage']);
        foreach ($usage as $metric => $total) {
            $usage[$metric] = $total + ($summary['recordedUsage'][$metric] ?? $summary['completedUsage'][$metric] ?? 0);
        }
    }

    $regressionCases = $workflow['groups']['B']['cases'] ?? [];
    $regressions = array_keys(array_filter($regressionCases, static fn ($row, $id) =>
        ($baseline[$id]['passed'] ?? false) && !$row['passed'], ARRAY_FILTER_USE_BOTH));
    $day4Passed = count(array_filter($baseline, static fn ($row) => $row['passed']));
    $day4Languages = [];
    foreach ($baseline as $row) {
        $language = $row['language'];
        $day4Languages[$language]['completed'] = ($day4Languages[$language]['completed'] ?? 0) + 1;
        $day4Languages[$language]['passed'] = ($day4Languages[$language]['passed'] ?? 0) + (int) $row['passed'];
    }
    foreach ($day4Languages as &$result) {
        $result['strictAccuracyPercent'] = round(100 * $result['passed'] / $result['completed'], 2);
    }
    unset($result);
    $day4Accuracy = count($baseline) ? round(100 * $day4Passed / count($baseline), 2) : null;
    $fullRegression = $groups['B']['status'] === 'complete';
    $day5Accuracy = $fullRegression ? $groups['B']['strictAccuracyPercent'] : null;
    $targetMet = $fullRegression ? $day5Accuracy >= 95 : null;
    sort($latencies, SORT_NUMERIC);
    $count = count($latencies);
    if ($budget !== null) {
        unset($budget['recent'], $budget['timestamp']);
    }
    $limitations = [
        'Strict scoring uses the original checks. Functional equivalence currently covers verified optional brand/model limit variations.',
        'The synthetic inventory and language labels do not measure production coverage or native-speaker naturalness.',
        'Recorded usage includes interruptions with saved metrics. The shared ledger can also include other calls or attempts without saved metrics.',
        'A stronger-model upgrade requires separate matched evidence of quality, cost and latency.',
    ];

    return [
        'model' => $model, 'status' => $workflow['status'], 'nextGroup' => $workflow['nextGroup'],
        'nextCase' => $groups[$workflow['nextGroup'] ?? '']['nextCase'] ?? null,
        'errorType' => $workflow['errorType'] ?? null, 'groups' => $groups,
        'strictComparison' => [
            'day4' => ['passed' => $day4Passed, 'total' => count($baseline), 'accuracyPercent' => $day4Accuracy,
                'languages' => $day4Languages],
            'day5GroupBAccuracyPercent' => $day5Accuracy,
            'differencePercentagePoints' => $day5Accuracy === null || $day4Accuracy === null
                ? null : round($day5Accuracy - $day4Accuracy, 2),
        ],
        'originalFailureRecovery' => [
            'tested' => $groups['A']['completed'], 'target' => $groups['A']['target'],
            'strictRecovered' => $groups['A']['passed'] ?? 0, 'strictPercentOfTested' => $groups['A']['strictAccuracyPercent'],
            'functionalRecovered' => $groups['A']['functionalPasses'] ?? 0,
            'functionalPercentOfTested' => $groups['A']['functionalAccuracyPercent'],
        ],
        'newRegressionFailures' => $regressions,
        'challengeStrictAccuracyPercent' => $groups['C']['status'] === 'complete' ? $groups['C']['strictAccuracyPercent'] : null,
        'recordedUsage' => $usage, 'usageHistoryReadable' => $usageComplete, 'budget' => $budget,
        'latencyAcrossScoredCasesMs' => [
            'count' => $count, 'average' => $count ? array_sum($latencies) / $count : null,
            'p95' => $count ? $latencies[(int) ceil($count * 0.95) - 1] : null, 'max' => $count ? max($latencies) : null,
        ],
        'strict95PercentTargetAchieved' => $targetMet,
        'strongerModelUpgrade' => match ($targetMet) {
            true => 'No upgrade is indicated by the overall strict target alone. Review language and security checks separately.',
            false => 'An upgrade is unproven. Review application defects and compare both models on the same cases before deciding.',
            null => 'Pending a complete Group B result. No upgrade decision yet.',
        },
        'limitations' => $limitations,
    ];
}
