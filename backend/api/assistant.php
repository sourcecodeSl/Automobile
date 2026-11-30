<?php
declare(strict_types=1);

require_once __DIR__ . '/../assistant/config.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$requestId = bin2hex(random_bytes(16));
header('X-Request-Id: ' . $requestId);

function assistantError(int $status, string $code, string $message): never
{
    global $requestId;
    http_response_code($status);
    echo json_encode(['error' => ['code' => $code, 'message' => $message], 'requestId' => $requestId],
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        assistantError(405, 'method_not_allowed', 'Use POST.');
    }
    $config = assistantConfig();
    if (!$config['enabled']) {
        assistantError(503, 'assistant_disabled', 'The vehicle assistant is unavailable.');
    }
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
    if ($type !== 'application/json') {
        assistantError(415, 'unsupported_media_type', 'Send application/json.');
    }
    $maxBytes = 8192;
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $maxBytes) {
        assistantError(413, 'request_too_large', 'The request is too large.');
    }
    $body = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($body === false) {
        throw new RuntimeException('Could not read request');
    }
    if (strlen($body) > $maxBytes) {
        assistantError(413, 'request_too_large', 'The request is too large.');
    }
    try {
        $input = json_decode($body, false, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        assistantError(400, 'invalid_json', 'Send valid UTF-8 JSON.');
    }
    if (!$input instanceof stdClass || array_keys(get_object_vars($input)) !== ['message']
        || !is_string($input->message) || preg_match('/[^\s\p{C}]/u', $input->message) !== 1
        || mb_strlen($input->message, 'UTF-8') > $config['maxInputLength']) {
        assistantError(422, 'invalid_message', 'Send a non-empty message within the configured length limit.');
    }
    assistantError(501, 'chat_not_implemented', 'Chat is unavailable in this release.');
} catch (Throwable $error) {
    error_log('Assistant request failed ' . $requestId . ' (' . get_class($error) . ')');
    assistantError(503, 'assistant_unavailable', 'The vehicle assistant is temporarily unavailable.');
}
