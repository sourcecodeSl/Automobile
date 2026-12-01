<?php
declare(strict_types=1);

require_once __DIR__ . '/../assistant/config.php';
require_once __DIR__ . '/../assistant/AssistantConversation.php';
require_once __DIR__ . '/../assistant/GeminiProvider.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$requestId = bin2hex(random_bytes(16));
header('X-Request-Id: ' . $requestId);

function assistantError(int $status, string $code, string $message, ?string $language = null): never
{
    global $requestId;
    http_response_code($status);
    if ($language !== null) {
        header('X-Assistant-Response-Language: ' . $language);
    }
    echo json_encode(['error' => ['code' => $code, 'message' => $message], 'requestId' => $requestId],
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

try {
    $started = hrtime(true);
    if (assistantIsLocalRequest()) {
        header('X-Assistant-Runtime-Fingerprint: ' . assistantRuntimeFingerprint());
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        assistantError(405, 'method_not_allowed', 'Use POST.');
    }
    $config = assistantConfig();
    if (!$config['enabled']) {
        assistantError(503, 'assistant_disabled', 'The vehicle assistant is unavailable.');
    }
    // The deployment build remains closed to non-local requests, including behind a proxy.
    if (!assistantIsLocalRequest()) {
        assistantError(501, 'chat_not_implemented', 'Chat is unavailable in this environment.');
    }
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site'
        || ($origin !== null && preg_match('~^https?://(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$~D', $origin) !== 1)) {
        assistantError(403, 'assistant_origin_forbidden', 'This website cannot send requests to the assistant.');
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
    $reset = $input instanceof stdClass && get_object_vars($input) === ['action' => 'reset'];
    if (!$reset && (!$input instanceof stdClass || array_keys(get_object_vars($input)) !== ['message']
        || !is_string($input->message) || preg_match('/[^\s\p{C}]/u', $input->message) !== 1
        || mb_strlen($input->message, 'UTF-8') > $config['maxInputLength'])) {
        assistantError(422, 'invalid_message', 'Send a non-empty message within the configured length limit.');
    }
    // A private local test router may inject an adapter in PHP scope. HTTP inputs cannot.
    if (!$reset && !(($assistantProvider ?? null) instanceof AssistantProvider) && $config['provider'] === 'gemini') {
        if (!$config['geminiSyntheticOnly'] || getenv('AUTOMOBILE_LOCAL_API') !== '1') {
            throw new AssistantFailure('provider_not_configured');
        }
        $assistantProvider = new class($config) implements AssistantToolFinalizer {
            private ?GeminiProvider $provider = null;

            public function __construct(private array $config) {}

            public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
            {
                $this->provider ??= GeminiProvider::fromConfig($this->config, getenv('AI_GEMINI_TRACE_TOOLS') === '1');
                return $this->provider->complete($request, $remainingMs, $maxOutputTokens);
            }

            public function gemini(): ?GeminiProvider
            {
                return $this->provider;
            }

            public function finalizeTools(array $request, int $remainingMs, int $maxOutputTokens): array
            {
                if ($this->provider === null) {
                    throw new AssistantFailure('provider_not_configured');
                }
                return $this->provider->finalizeTools($request, $remainingMs, $maxOutputTokens);
            }
        };
    }
    if (!$reset && !(($assistantProvider ?? null) instanceof AssistantProvider)) {
        assistantError(501, 'chat_not_implemented', 'Chat is unavailable in this release.');
    }
    $deadline = $started + $config['timeout'] * 1_000_000_000;
    session_name('dn_assistant');
    session_cache_limiter('');
    if (!session_start([
        'use_strict_mode' => 1, 'use_only_cookies' => 1, 'use_trans_sid' => 0,
        'cookie_httponly' => true, 'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_path' => '/backend/api/assistant.php', 'gc_maxlifetime' => 900,
    ])) {
        throw new AssistantFailure('provider_unavailable');
    }
    try {
        $now = time();
        if ($reset) {
            unset($_SESSION['assistantState'], $_SESSION['assistantTouchedAt']);
            session_write_close();
            http_response_code(204);
            exit;
        }
        if (($_SESSION['assistantTouchedAt'] ?? 0) <= $now - 900) {
            if (isset($_SESSION['assistantState'])) {
                header('X-Assistant-Session-Reset: expired');
            }
            unset($_SESSION['assistantState']);
        }
        $state = $_SESSION['assistantState'] ?? [];
        $languageHint = AssistantTurn::language($input->message, $state['language'] ?? null);
        $failureLanguage = $languageHint ?? ($state['language'] ?? 'en');
        $requests = array_values(array_filter($_SESSION['assistantRequests'] ?? [], fn (int $time) => $time > $now - 60));
        if (count($requests) >= $config['sessionRequestsPerMinute']) {
            header('Retry-After: ' . max(1, $requests[0] + 60 - $now));
            throw new AssistantFailure('conversation_rate_limited');
        }
        $requests[] = $now;
        $_SESSION['assistantRequests'] = $requests;
        AssistantConversation::remaining($deadline);
        $conversation = new AssistantConversation(
            $assistantProvider, new InventoryTools(new PublicInventory($assistantFixturePdo ?? assistantPdo(), $config['maxToolResults'])),
            $config + ['localSearch' => true]
        );
        $reply = $conversation->reply($input->message, $state, $deadline);
        $_SESSION['assistantState'] = $state;
        $_SESSION['assistantTouchedAt'] = $now;
    } finally {
        session_write_close();
        $gemini = $assistantProvider instanceof GeminiProvider ? $assistantProvider
            : (is_callable([$assistantProvider, 'gemini']) ? $assistantProvider->gemini() : null);
        if (getenv('AI_GEMINI_DIAGNOSTICS') === '1' && getenv('AUTOMOBILE_LOCAL_API') === '1'
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
            $observedDecision = isset($conversation) ? $conversation->decision() : null;
            error_log('Assistant turn ' . $requestId . ' ' . json_encode([
                'fingerprint' => assistantRuntimeFingerprint(),
                'route' => !isset($reply) ? 'failure' : ($gemini === null ? 'local_or_scripted' : 'gemini'),
                'model' => $gemini === null ? null : $gemini->modelName(),
                'intent' => $observedDecision['primaryIntent'] ?? $observedDecision['kind'] ?? null,
                'action' => $observedDecision['action'] ?? null,
                'language' => $reply['language'] ?? $languageHint ?? null,
                'latencyMs' => (int) ((hrtime(true) - $started) / 1_000_000),
            ] + ($gemini?->upstreamOutcome() ?? [])));
        }
        if ($gemini !== null) {
            $metrics = $gemini->metrics();
            if (isset($reply) && isset($conversation->decision()['providerFailure'])) {
                $metrics['recoveredFailure'] = $conversation->decision()['providerFailure'];
            }
            if (getenv('AI_GEMINI_TRACE_TOOLS') === '1') {
                $observations = $gemini->observations();
                $metrics['tools'] = array_column($observations['tools'], 'name');
                if ($config['geminiSyntheticOnly'] && isset($reply)) {
                    $metrics['attributes'] = $observations['decision']['attributes'] ?? [];
                    $metrics['arguments'] = array_map(static function (array $tool): array {
                        $public = [];
                        foreach ($tool['generatedArguments'] as $field => $value) {
                            if (is_int($value) || (is_array($value) && array_is_list($value)
                                && $field === 'ids' && count(array_filter($value, 'is_int')) === count($value))
                                || (is_string($value) && (($field === 'sort' && in_array($value, PublicInventory::sortNames(), true))
                                    || (in_array($field, ['min_price', 'max_price'], true) && preg_match('~' . LkrPrice::DECIMAL . '~D', $value))))) {
                                $public[$field] = $value;
                            } else {
                                $rows = $tool['data'];
                                $matches = is_string($value) && is_array($rows) && array_is_list($rows)
                                    && count(array_filter($rows, static fn ($row): bool => is_array($row)
                                        && is_string($row[$field] ?? null) && strcasecmp($row[$field], $value) === 0)) > 0;
                                $public[$field] = $matches ? $value : '[redacted]';
                            }
                        }
                        return ['name' => $tool['name'], 'generated' => $public];
                    }, $observations['tools']);
                }
            }
            error_log('Gemini usage ' . $requestId . ' ' . json_encode($metrics));
        } elseif (isset($reply) && getenv('AI_GEMINI_DIAGNOSTICS') === '1' && $config['geminiSyntheticOnly']) {
            error_log('Gemini usage ' . $requestId . ' ' . json_encode([
                'requests' => 0, 'inputTokens' => 0, 'outputTokens' => 0, 'thinkingTokens' => 0,
                'latencyMs' => (int) ((hrtime(true) - $started) / 1_000_000), 'route' => 'local',
                'action' => $conversation->decision()['action'] ?? $conversation->decision()['kind'] ?? null,
            ]));
        }
    }
    echo json_encode(['requestId' => $requestId] + $reply, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (AssistantFailure $error) {
    if (getenv('AI_GEMINI_DIAGNOSTICS') === '1' && getenv('AUTOMOBILE_LOCAL_API') === '1'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && ($error->validationStage !== null || $error->diagnostic !== [] || $error->safeCode === 'invalid_tool_call')) {
        error_log('Assistant validation ' . $requestId . ' ' . json_encode([
            'stage' => $error->validationStage, 'reason' => $error->validationReason,
        ] + $error->diagnostic));
    }
    if ($error->retryAfter !== null && $error->retryAfter > 0) {
        header('Retry-After: ' . $error->retryAfter);
    }
    if ($error->safeCode !== 'conversation_rate_limited') {
        error_log('Assistant request failed ' . $requestId . ' (' . $error->safeCode . ') HTTP ' . $error->httpStatus);
    }
    assistantError($error->httpStatus, $error->safeCode, AssistantReply::failureMessage($failureLanguage ?? 'en', $error),
        $failureLanguage ?? null);
} catch (Throwable $error) {
    error_log('Assistant request failed ' . $requestId . ' (' . get_class($error) . ')');
    assistantError(503, 'assistant_unavailable',
        AssistantReply::failureMessage($failureLanguage ?? 'en', new AssistantFailure('provider_unavailable')),
        $failureLanguage ?? null);
}
