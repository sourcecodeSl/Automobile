<?php
declare(strict_types=1);

require_once __DIR__ . '/AssistantProvider.php';

final class GeminiBudget
{
    public function __construct(private string $path, private int $daily, private int $perMinute)
    {
    }

    public function reserve(): void
    {
        $file = @fopen($this->path, 'c+b');
        if ($file === false) {
            throw new AssistantFailure('provider_not_configured');
        }
        try {
            if (!flock($file, LOCK_EX | LOCK_NB)) {
                throw new AssistantFailure('provider_rate_limited', 1);
            }
            $raw = stream_get_contents($file);
            $state = $raw === '' ? [] : json_decode($raw, true);
            if (!is_array($state) || ($raw !== '' && (!is_string($state['day'] ?? null)
                || !is_int($state['count'] ?? null) || $state['count'] < 0 || !is_array($state['recent'] ?? null)))) {
                throw new AssistantFailure('provider_not_configured');
            }
            $now = new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles'));
            $day = $now->format('Y-m-d');
            $time = $now->getTimestamp();
            $count = ($state['day'] ?? null) === $day ? $state['count'] : 0;
            $recent = array_values(array_filter($state['recent'] ?? [], static fn ($item) => is_int($item) && $item > $time - 60));
            if ($count >= $this->daily) {
                throw new AssistantFailure('provider_budget_exhausted', $now->modify('tomorrow')->setTime(0, 0)->getTimestamp() - $time);
            }
            if (count($recent) >= $this->perMinute) {
                throw new AssistantFailure('provider_rate_limited', max(1, min($recent) + 60 - $time));
            }
            $recent[] = $time;
            $next = json_encode(['day' => $day, 'count' => $count + 1, 'recent' => $recent], JSON_THROW_ON_ERROR);
            if (!rewind($file) || fwrite($file, $next) !== strlen($next)
                || !ftruncate($file, strlen($next)) || !fflush($file)) {
                throw new AssistantFailure('provider_not_configured');
            }
        } finally {
            fclose($file);
        }
    }
}
