<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/assistant/AssistantProvider.php';

final class MockAssistantProvider implements AssistantProvider
{
    private int $index = 0;

    public function __construct(private array $steps)
    {
    }

    public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
    {
        $step = $this->steps[$this->index++] ?? null;
        if ($step === null || $remainingMs < 1 || $maxOutputTokens < 1) {
            throw new RuntimeException('Unexpected mock provider call');
        }
        return $step instanceof Closure ? $step($request) : $step;
    }

    public static function tools(array $calls, array $drop = []): array
    {
        return ['type' => 'tools', 'calls' => $calls, 'dropFilters' => $drop];
    }

    public static function call(string $name, array $arguments): array
    {
        return ['name' => $name, 'arguments' => $arguments];
    }

    public static function final(string $language, string $kind = 'inventory', array $ids = ['call_1']): array
    {
        return ['type' => 'final', 'language' => $language, 'kind' => $kind, 'resultIds' => $ids];
    }
}
