<?php
declare(strict_types=1);

require __DIR__ . '/../backend/assistant/GeminiBudget.php';

function checkBudget(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function rejected(GeminiBudget $budget, string $code): void
{
    try {
        $budget->reserve();
    } catch (AssistantFailure $failure) {
        checkBudget($failure->safeCode === $code, 'Expected ' . $code . ', got ' . $failure->safeCode);
        return;
    }
    throw new RuntimeException('Reservation unexpectedly succeeded');
}

function reserveAt(string $path, string $model, DateTimeImmutable $now): GeminiBudget
{
    [$daily, $minute] = $model === GeminiBudget::FLASH ? [15, 4] : [350, 10];
    return new GeminiBudget($path, $model, $daily, $minute, clock: static fn () => $now);
}

if (($argv[1] ?? null) === 'worker') {
    $budget = reserveAt($argv[2], $argv[3], new DateTimeImmutable($argv[4]));
    echo "ready\n";
    fgets(STDIN);
    try {
        $budget->reserve();
        echo "reserved\n";
    } catch (AssistantFailure $failure) {
        echo $failure->safeCode, "\n";
    }
    exit;
}

$file = tempnam(sys_get_temp_dir(), 'gemini-budget-');
$journal = $file . '.requests.jsonl';
try {
    $late = new DateTimeImmutable('2026-06-02T06:59:59Z');
    $early = $late->modify('+1 second');
    $legacy = json_encode(['day' => '2026-06-01', 'count' => 341, 'recent' => [$late->getTimestamp()]]);
    file_put_contents($file, $legacy);
    $flash = reserveAt($file, GeminiBudget::FLASH, $late);
    $lite = reserveAt($file, GeminiBudget::FLASH_LITE, $late);
    $state = $flash->snapshot();
    checkBudget($state['modelUsed'][GeminiBudget::FLASH] === 0 && $state['unattributedUsed'] === 341
        && $state['globalUsed'] === 341 && $state['globalDailyRemaining'] === 4, 'Legacy stays unattributed');
    rejected($flash, 'provider_budget_exhausted');
    checkBudget(!is_file($journal), 'Read and denial leave the legacy file alone');
    $lite->reserve();

    $flash = reserveAt($file, GeminiBudget::FLASH, $early);
    $lite = reserveAt($file, GeminiBudget::FLASH_LITE, $early);
    $state = $flash->snapshot();
    checkBudget($state['day'] === '2026-06-02' && $state['globalUsed'] === 0 && $state['dailyRemaining'] === 10
        && $state['modelMinuteRemaining'] === 3 && $state['globalMinuteRemaining'] === 8,
        'Pacific rollover resets daily allowance and preserves the rolling minute');
    $lite->reserve();
    $flash->reserve();
    $state = $flash->snapshot();
    checkBudget($state['modelUsed'] === [GeminiBudget::FLASH => 1, GeminiBudget::FLASH_LITE => 1]
        && $state['modelDailyRemaining'] === 9 && $state['globalUsed'] === 2
        && $state['globalDailyRemaining'] === 343, 'Model switching keeps separate and shared counts');

    $lock = fopen($file, 'c+b');
    checkBudget(flock($lock, LOCK_EX | LOCK_NB), 'Acquire shared ledger lock');
    try {
        $child = proc_open([PHP_BINARY, '-n', __FILE__, 'worker', $file, GeminiBudget::FLASH, $early->format(DATE_ATOM)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
        checkBudget(is_resource($child), 'Start concurrent process');
        checkBudget(trim(fgets($pipes[1])) === 'ready', 'Concurrent process ready');
        fwrite($pipes[0], "go\n");
        fclose($pipes[0]);
        $result = trim(stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        checkBudget(proc_close($child) === 0 && $result === 'provider_rate_limited', 'Concurrent reservation respects the lock');
    } finally {
        fclose($lock);
    }
    checkBudget($flash->snapshot()['globalUsed'] === 2, 'Contention did not add a reservation');
    $lite->reserve();
    $flash->reserve();
    checkBudget($flash->snapshot()['globalUsed'] === 4 && file_get_contents($file) === $legacy
        && count(file($journal)) === 5, 'Both models persist and rollover retains all available history');

    $later = $early->modify('+61 seconds');
    $flash = reserveAt($file, GeminiBudget::FLASH, $later);
    foreach (range(1, 4) as $i) {
        $flash->reserve();
    }
    rejected($flash, 'provider_rate_limited');
    $lite = reserveAt($file, GeminiBudget::FLASH_LITE, $later);
    foreach (range(1, 6) as $i) {
        $lite->reserve();
    }
    rejected($lite, 'provider_rate_limited');
    checkBudget($lite->snapshot()['modelMinuteRemaining'] === 4 && $lite->snapshot()['globalMinuteRemaining'] === 0,
        'Global minute cap applies across models');

    $other = $later->modify('+61 seconds');
    $flash = reserveAt($file, GeminiBudget::FLASH, $other);
    foreach (range(1, 4) as $i) {
        $flash->reserve();
    }
    rejected($flash, 'provider_budget_exhausted');
    checkBudget($flash->snapshot()['modelUsed'][GeminiBudget::FLASH] === 10, 'Five Flash requests remain reserved');

    $nearGlobalLimit = tempnam(sys_get_temp_dir(), 'gemini-budget-global-');
    try {
        file_put_contents($nearGlobalLimit, json_encode(['day' => '2026-06-02', 'count' => 344, 'recent' => []]));
        $lite = reserveAt($nearGlobalLimit, GeminiBudget::FLASH_LITE, $other);
        $lite->reserve();
        rejected($lite, 'provider_budget_exhausted');
        checkBudget($lite->snapshot()['globalUsed'] === 345, 'Five global requests remain reserved');
    } finally {
        unlink($nearGlobalLimit . '.requests.jsonl');
        unlink($nearGlobalLimit);
    }

    file_put_contents($journal, '{"timestamp":', FILE_APPEND);
    rejected($flash, 'provider_not_configured');
    echo "PASS: model switching, legacy usage, Pacific rollover, cross-process locking, shared limits, reserves and partial writes\n";
} finally {
    if (is_file($journal)) {
        unlink($journal);
    }
    unlink($file);
}
