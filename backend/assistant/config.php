<?php
declare(strict_types=1);

function assistantInt(string $key, int $default, int $min, int $max): int
{
    $value = getenv($key);
    if ($value === false) {
        return $default;
    }
    $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($parsed === false) {
        throw new RuntimeException('Invalid assistant configuration');
    }
    return $parsed;
}

function assistantConfig(): array
{
    return [
        'enabled' => getenv('AI_ASSISTANT_ENABLED') === '1',
        'provider' => getenv('AI_PROVIDER') ?: null,
        'model' => getenv('AI_MODEL') ?: null,
        'apiKey' => getenv('AI_API_KEY') ?: null,
        'timeout' => assistantInt('AI_REQUEST_TIMEOUT', 8, 1, 30),
        'connectTimeout' => assistantInt('AI_CONNECT_TIMEOUT', 3, 1, 10),
        'maxToolCalls' => assistantInt('AI_MAX_TOOL_CALLS', 6, 1, 6),
        'maxToolRounds' => assistantInt('AI_MAX_TOOL_ROUNDS', 3, 0, 3),
        'geminiApiKey' => getenv('GEMINI_API_KEY') ?: null,
        'geminiSyntheticOnly' => getenv('AI_GEMINI_SYNTHETIC_ONLY') === '1',
        'geminiDailyRequests' => assistantInt('AI_GEMINI_DAILY_REQUESTS', 0, 0, 1000),
        'geminiRequestsPerMinute' => assistantInt('AI_GEMINI_REQUESTS_PER_MINUTE', 5, 1, 60),
        'geminiCaFile' => getenv('AI_GEMINI_CA_FILE') ?: null,
        'maxInputLength' => assistantInt('AI_MAX_INPUT_LENGTH', 1000, 1, 2000),
        'maxConversationTurns' => assistantInt('AI_MAX_CONVERSATION_TURNS', 6, 1, 20),
        'maxToolResults' => assistantInt('AI_MAX_TOOL_RESULTS', 5, 1, 25),
        'maxOutputTokens' => assistantInt('AI_MAX_OUTPUT_TOKENS', 640, 100, 1200),
        'sessionRequestsPerMinute' => assistantInt('AI_SESSION_REQUESTS_PER_MINUTE', 10, 1, 30),
    ];
}

function assistantRuntimeFingerprint(): string
{
    $files = [...glob(__DIR__ . '/*.php'), dirname(__DIR__) . '/api/assistant.php'];
    sort($files, SORT_STRING);
    return hash('sha256', implode('', array_map(static fn (string $file): string => hash_file('sha256', $file), $files)));
}

function assistantPdo(): PDO
{
    $user = 'automobile_ai_reader';
    if (getenv('AUTOMOBILE_LOCAL_API') === '1') {
        $file = dirname(__DIR__, 2) . '/.local-dev/ai-db-password.txt';
        $password = is_readable($file) ? trim(file_get_contents($file)) : '';
        $dsn = 'mysql:host=127.0.0.1;port=33317;dbname=automobile_local;charset=utf8mb4';
    } else {
        $password = getenv('AI_DB_PASSWORD');
        $host = getenv('AI_DB_HOST');
        $database = getenv('AI_DB_NAME');
        if (!is_string($host) || !preg_match('/^[a-zA-Z0-9.-]+$/D', $host)
            || !is_string($database) || !preg_match('/^[a-zA-Z0-9_]+$/D', $database)) {
            throw new RuntimeException('Assistant DB configuration required');
        }
        $port = assistantInt('AI_DB_PORT', 3306, 1, 65535);
        $dsn = "mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4";
    }
    if (!is_string($password) || $password === '') {
        throw new RuntimeException('Assistant DB configuration required');
    }
    return new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 3,
    ]);
}

function assistantIsLocalRequest(): bool
{
    return PHP_SAPI === 'cli-server' && getenv('AUTOMOBILE_LOCAL_API') === '1'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}
