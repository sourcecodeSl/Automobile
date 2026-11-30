<?php
declare(strict_types=1);

require __DIR__ . '/assistant-evaluation-report.php';
require __DIR__ . '/assistant-evaluation-workflow.php';

function verify(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

$completed = [];
$checkpoints = [];
$attempts = [];
$budgetLeft = 2;
$groups = ['A' => ['en-2'], 'B' => ['en-1', 'en-2'], 'C' => ['challenge-1']];
$runGroup = static function (string $group) use (&$completed, &$checkpoints, &$attempts, &$budgetLeft, $groups): array {
    $attempts[] = $group;
    $status = 'complete';
    foreach ($groups[$group] as $id) {
        if (isset($checkpoints[$group][$id])) {
            continue;
        }
        if ($budgetLeft === 0) {
            $status = 'evaluation_budget_margin';
            break;
        }
        $budgetLeft--;
        $completed[] = "$group/$id";
        $checkpoints[$group][$id] = ['passed' => $id !== 'en-1', 'latencyMs' => $id === 'en-1' ? 1000 : 250];
    }
    $seen = $checkpoints[$group] ?? [];
    $count = count($seen);
    $passed = count(array_filter($seen, static fn ($row) => $row['passed']));
    return [[
        'status' => $status, 'completed' => $count, 'passed' => $passed,
        'strictAccuracyPercent' => $count ? 100 * $passed / $count : null,
        'functionalPasses' => $passed, 'functionalAccuracyPercent' => $count ? 100 * $passed / $count : null,
        'recordedUsage' => ['requests' => $count * 2, 'totalTokens' => $count * 500],
        'nextCase' => array_values(array_diff($groups[$group], array_keys($seen)))[0] ?? null,
    ], $seen, false];
};
$baseline = [
    'en-1' => ['passed' => true, 'language' => 'en'],
    'en-2' => ['passed' => false, 'language' => 'en'],
];

$partial = runEvaluationWorkflow($runGroup);
verify($attempts === ['A', 'B'], 'Budget stop must skip C');
verify($partial['nextGroup'] === 'B' && $partial['status'] === 'evaluation_budget_margin', 'Report the interrupted group');
$partialReport = consolidatedEvaluation($partial, $baseline, 'gemini-3.5-flash-lite', ['used' => 340, 'recent' => []]);
verify($partialReport['nextCase'] === 'en-2', 'Report the pending case');
verify($partialReport['strict95PercentTargetAchieved'] === null, 'Do not infer a target from partial results');
verify($partialReport['challengeStrictAccuracyPercent'] === null, 'An unrun challenge group has no accuracy');
verify($partialReport['budget'] === ['used' => 340], 'Omit request timestamps');

$budgetLeft = 2;
$attempts = [];
$finished = runEvaluationWorkflow($runGroup);
verify($finished['status'] === 'complete' && $finished['nextGroup'] === null, 'Finish after resuming');
verify($attempts === ['A', 'B', 'C'], 'Groups advance in order');
verify($completed === ['A/en-2', 'B/en-1', 'B/en-2', 'C/challenge-1'], 'Reuse saved cases within each group');
$report = consolidatedEvaluation($finished, $baseline, 'gemini-3.5-flash-lite', null);
verify($report['newRegressionFailures'] === ['en-1'], 'Identify newly failed baseline passes');
verify($report['originalFailureRecovery']['strictRecovered'] === 1, 'Measure recovery from A');
verify($report['strictComparison']['differencePercentagePoints'] === 0.0, 'Compare the full regression and baseline');
verify($report['challengeStrictAccuracyPercent'] === 100 && $report['strict95PercentTargetAchieved'] === false,
    'Evaluate the threshold from B only');
verify($report['recordedUsage']['requests'] === 8 && $report['recordedUsage']['totalTokens'] === 2000, 'Sum each group once');
verify($report['latencyAcrossScoredCasesMs'] === ['count' => 4, 'average' => 437.5, 'p95' => 1000, 'max' => 1000],
    'Combine case latencies, not group percentiles');

$failure = runEvaluationWorkflow(static fn () => throw new RuntimeException('untrusted diagnostic details'));
verify($failure['critical'] && $failure['nextGroup'] === 'A' && $failure['errorType'] === RuntimeException::class,
    'Critical errors stop the workflow and expose only the exception class');
$stopped = runEvaluationWorkflow(static fn () => [['status' => 'provider_unavailable'], [], false]);
verify($stopped['status'] === 'provider_unavailable' && array_keys($stopped['groups']) === ['A'],
    'Provider interruption stops without retry or advancement');

echo "PASS: 17 unified workflow assertions (ordered progression, resume, safe stops and consolidation)\n";
