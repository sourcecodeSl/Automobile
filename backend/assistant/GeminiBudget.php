<?php
declare(strict_types=1);

require_once __DIR__ . '/AssistantProvider.php';

final class GeminiBudget
{
    public const FLASH = 'gemini-3.8-flash';
    public const FLASH_LITE = 'gemini-3.5-flash-lite';
    public const GLOBAL_DAILY = 350;
    public const GLOBAL_MINUTE = 10;
    public const DAILY_RESERVE = 5;

    public function __construct(
        private string $path,
        private string $model,
        private int $daily,
        private int $perMinute,
        private int $reserve = self::DAILY_RESERVE,
        private ?Closure $clock = null,
    ) {
        if (!in_array($model, [self::FLASH, self::FLASH_LITE], true)) {
            throw new AssistantFailure('provider_not_configured');
        }
    }

    public static function fromConfig(string $path, array $config): self
    {
        $model = $config['model'] ?? self::FLASH;
        [$daily, $minute] = $model === self::FLASH ? [15, 4] : [350, 10];
        return new self($path, $model, min($daily, $config['geminiDailyRequests']),
            min($minute, $config['geminiRequestsPerMinute']));
    }

    public function reserve(): void
    {
        $this->access(true);
    }

    public function snapshot(): array
    {
        return $this->access(false);
    }

    private function access(bool $reserve): array
    {
        $journal = $this->path . '.requests.jsonl';
        if (!$reserve && !is_file($this->path) && !is_file($journal)) {
            return $this->summarize([], [], $this->now());
        }
        // Keep the legacy file intact and use its lock for both ledger formats.
        $file = @fopen($this->path, $reserve && !is_file($journal) ? 'c+b' : 'rb');
        if ($file === false) {
            throw new AssistantFailure('provider_not_configured');
        }
        try {
            if (!flock($file, ($reserve ? LOCK_EX : LOCK_SH) | LOCK_NB)) {
                throw new AssistantFailure('provider_rate_limited', 1);
            }
            $raw = stream_get_contents($file);
            $legacy = $raw === '' ? [] : json_decode((string) $raw, true);
            if (!is_array($legacy) || ($raw !== '' && (!is_string($legacy['day'] ?? null)
                || !is_int($legacy['count'] ?? null) || $legacy['count'] < 0
                || !is_array($legacy['recent'] ?? null) || $legacy['recent'] !== array_filter($legacy['recent'], 'is_int')))) {
                throw new AssistantFailure('provider_not_configured');
            }
            $now = $this->now();
            $budget = $this->summarize($legacy, $this->readJournal($journal), $now);
            if ($reserve) {
                if ($budget['dailyRemaining'] === 0) {
                    throw new AssistantFailure('provider_budget_exhausted',
                        $now->modify('tomorrow')->setTime(0, 0)->getTimestamp() - $budget['timestamp']);
                }
                $wait = max(
                    self::minuteWait($budget['recent'], $this->perMinute, 1, $budget['timestamp']),
                    self::minuteWait($budget['globalRecent'], self::GLOBAL_MINUTE, 1, $budget['timestamp']),
                );
                if ($wait > 0) {
                    throw new AssistantFailure('provider_rate_limited', $wait);
                }
                $this->append($journal, $budget['timestamp']);
            }
            return $budget;
        } finally {
            fclose($file);
        }
    }

    private function readJournal(string $path): iterable
    {
        if (!is_file($path)) {
            return;
        }
        $file = @fopen($path, 'rb');
        if ($file === false) {
            throw new AssistantFailure('provider_not_configured');
        }
        try {
            while (($line = fgets($file)) !== false) {
                $row = json_decode($line, true);
                if (!str_ends_with($line, "\n") || !is_int($row['timestamp'] ?? null)
                    || !in_array($row['model'] ?? null, [self::FLASH, self::FLASH_LITE], true)) {
                    throw new AssistantFailure('provider_not_configured');
                }
                yield $row;
            }
            if (!feof($file)) {
                throw new AssistantFailure('provider_not_configured');
            }
        } finally {
            fclose($file);
        }
    }

    private function append(string $path, int $timestamp): void
    {
        $file = @fopen($path, 'ab');
        if ($file === false) {
            throw new AssistantFailure('provider_not_configured');
        }
        try {
            $line = json_encode(['timestamp' => $timestamp, 'model' => $this->model], JSON_THROW_ON_ERROR) . "\n";
            if (fwrite($file, $line) !== strlen($line) || !fflush($file) || !fsync($file)) {
                throw new AssistantFailure('provider_not_configured');
            }
        } finally {
            fclose($file);
        }
    }

    private function now(): DateTimeImmutable
    {
        $timezone = new DateTimeZone('America/Los_Angeles');
        return $this->clock === null
            ? new DateTimeImmutable('now', $timezone)
            : ($this->clock)()->setTimezone($timezone);
    }

    private function summarize(array $legacy, iterable $requests, DateTimeImmutable $now): array
    {
        $day = $now->format('Y-m-d');
        $timestamp = $now->getTimestamp();
        $dayStart = $now->setTime(0, 0)->getTimestamp();
        $unattributed = ($legacy['day'] ?? '') >= $day ? $legacy['count'] : 0;
        $recent = $globalRecent = array_values(array_filter($legacy['recent'] ?? [],
            static fn (int $time): bool => $time > $timestamp - 60));
        $used = array_fill_keys([self::FLASH, self::FLASH_LITE], 0);
        foreach ($requests as $request) {
            $time = $request['timestamp'];
            $model = $request['model'];
            // Future timestamps also consume allowance if the local clock moves backwards.
            if ($time >= $dayStart) {
                $used[$model]++;
            }
            if ($time > $timestamp - 60) {
                $globalRecent[] = $time;
                if ($model === $this->model) {
                    $recent[] = $time;
                }
            }
        }
        sort($recent);
        sort($globalRecent);
        $globalUsed = array_sum($used) + $unattributed;
        $modelRemaining = max(0, $this->daily - $used[$this->model] - $unattributed - $this->reserve);
        $globalRemaining = max(0, self::GLOBAL_DAILY - $globalUsed - $this->reserve);
        return [
            'day' => $day, 'model' => $this->model, 'modelUsed' => $used, 'unattributedUsed' => $unattributed,
            'dailyCap' => $this->daily, 'minuteCap' => $this->perMinute, 'dailyReserve' => $this->reserve,
            'modelDailyRemaining' => $modelRemaining, 'modelMinuteRemaining' => max(0, $this->perMinute - count($recent)),
            'globalUsed' => $globalUsed, 'globalDailyCap' => self::GLOBAL_DAILY, 'globalMinuteCap' => self::GLOBAL_MINUTE,
            'globalDailyRemaining' => $globalRemaining, 'globalMinuteRemaining' => max(0, self::GLOBAL_MINUTE - count($globalRecent)),
            'dailyRemaining' => min($modelRemaining, $globalRemaining),
            'recent' => $recent, 'globalRecent' => $globalRecent, 'timestamp' => $timestamp,
        ];
    }

    public static function minuteWait(array $recent, int $cap, int $needed, int $timestamp): int
    {
        $index = count($recent) - ($cap - $needed) - 1;
        return $index < 0 ? 0 : max(1, $recent[$index] + 60 - $timestamp);
    }
}
