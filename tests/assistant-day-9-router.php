<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || getenv('AUTOMOBILE_LOCAL_API') !== '1'
    || getenv('AI_PROVIDER') !== 'offline' || ($_SERVER['REMOTE_ADDR'] ?? null) !== '127.0.0.1') {
    http_response_code(404);
    return;
}
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/backend/api/assistant.php') {
    require __DIR__ . '/../scripts/local-router.php';
    return;
}
require __DIR__ . '/assistant-day-9-fixture.php';
require __DIR__ . '/../backend/assistant/AssistantProvider.php';
$assistantFixturePdo = day9FixturePdo();
header('X-Assistant-Test-Provider: day9-fixture');
$assistantProvider = new class implements AssistantProvider {
    public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
    {
        throw new AssistantFailure('provider_unavailable');
    }
};
require __DIR__ . '/../backend/api/assistant.php';
