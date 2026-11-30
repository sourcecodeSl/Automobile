<?php
declare(strict_types=1);

require __DIR__ . '/../backend/assistant/GeminiProvider.php';
require __DIR__ . '/../backend/assistant/LkrPrice.php';
require __DIR__ . '/../backend/assistant/InventoryTools.php';

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

function wire(array $parts, string $finish = 'STOP'): array
{
    return ['status' => 200, 'body' => json_encode([
        'candidates' => [['finishReason' => $finish, 'content' => ['role' => 'model', 'parts' => $parts]]],
        'responseId' => 'test-response-1',
        'usageMetadata' => ['promptTokenCount' => 22, 'candidatesTokenCount' => 3, 'thoughtsTokenCount' => 4, 'totalTokenCount' => 29],
    ], JSON_THROW_ON_ERROR)];
}

function fails(string $code, Closure $operation): AssistantFailure
{
    try {
        $operation();
    } catch (AssistantFailure $error) {
        check($error->safeCode === $code, 'Unexpected failure ' . $error->safeCode);
        check(!str_contains($error->getMessage(), 'test-key'), 'Credential in error');
        return $error;
    }
    throw new RuntimeException('Expected ' . $code);
}

$db = new PDO('sqlite::memory:');
$tools = new InventoryTools(new PublicInventory($db, 5));
$request = [
    'system' => 'System test', 'message' => 'ලක්ෂ 100ට අඩු hybrid එකක්?',
    'context' => ['filters' => ['make' => 'Toyota'], 'listingIds' => [101]],
    'tools' => array_values($tools->contracts()), 'toolRounds' => [],
];
$firstParts = [
    ['functionCall' => ['name' => 'search_vehicles', 'args' => ['max_price' => '9999999.99', 'dropFilters' => ['make']], 'id' => 'fn-a'],
        'thoughtSignature' => 'opaque-signature'],
    ['functionCall' => ['name' => 'get_vehicle_availability', 'args' => ['id' => 101], 'id' => 'fn-b']],
];
$secondParts = [
    ['functionCall' => ['name' => 'get_vehicle_details', 'args' => ['id' => 101]], 'thoughtSignature' => 'opaque-next'],
];
$calls = [];
$provider = new GeminiProvider(GeminiProvider::MODEL, 'test-key', static function ($url, $headers, $body, $time) use (&$calls, $firstParts, $secondParts) {
    check($url === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent', 'Fixed URL');
    check(in_array('x-goog-api-key: test-key', $headers, true) && !str_contains($body, 'test-key'), 'Credential only in header');
    check($time > 0 && $time <= 8000, 'Bounded timeout');
    $calls[] = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    return match (count($calls)) {
        1 => wire($firstParts),
        2 => wire($secondParts),
        3 => wire([['text' => 'READY']]),
        4 => wire([['text' => '{"language":"mixed","kind":"inventory","resultIds":["call_1"]}']]),
    };
}, observe: true);
$batch = $provider->complete($request, 8000, 300);
check(count($batch['calls']) === 2 && $batch['dropFilters'] === ['make'], 'Parallel calls and filter metadata');
check($batch['calls'][0]['arguments'] === ['max_price' => '9999999.99'], 'Exact decimal string');
check(count($calls[0]['tools'][0]['functionDeclarations']) === 9, 'Nine only');
$schema = $calls[0]['tools'][0]['functionDeclarations'][0]['parametersJsonSchema'];
check($schema['additionalProperties'] === false && $schema['properties']['max_price']['type'] === 'string'
    && $schema['properties']['limit']['maximum'] === 5 && !in_array('max_price', $schema['required'], true), 'Mapped function schema');
check($calls[0]['generationConfig']['maxOutputTokens'] === 300 && str_contains($calls[0]['systemInstruction']['parts'][0]['text'], 'System test'),
    'System instruction and token cap');
check(str_contains($calls[0]['contents'][0]['parts'][0]['text'], 'ලක්ෂ'), 'Unicode intact');
$request['toolRounds'][] = [
    ['id' => 'call_1', 'name' => 'search_vehicles', 'data' => [['id' => 101, 'price' => '9000000.01']]],
    ['id' => 'call_2', 'name' => 'get_vehicle_availability', 'data' => ['id' => 101, 'status' => 'available']],
];
check($provider->complete($request, 8000, 300)['calls'][0]['name'] === 'get_vehicle_details', 'Second model tool round');
$replayed = $calls[1]['contents'];
check($replayed[1]['parts'] === $firstParts, 'Opaque signatures, call IDs and content unchanged');
check($replayed[2]['parts'][0]['functionResponse'] === [
    'name' => 'search_vehicles', 'response' => ['resultId' => 'call_1', 'data' => [['id' => 101, 'price' => '9000000.01']]], 'id' => 'fn-a',
], 'Ordered native function response');
$request['toolRounds'][] = [['id' => 'call_3', 'name' => 'get_vehicle_details', 'data' => ['id' => 101]]];
$result = $provider->complete($request, 8000, 300);
check($result === ['type' => 'final', 'language' => 'mixed', 'kind' => 'inventory', 'resultIds' => ['call_1']], 'Structured final');
check($calls[2]['contents'][3]['parts'] === $secondParts
    && !isset($calls[2]['contents'][4]['parts'][0]['functionResponse']['id']), 'Signature replay and optional call ID');
check(!isset($calls[3]['tools']) && $calls[3]['generationConfig']['responseMimeType'] === 'application/json'
    && $calls[3]['generationConfig']['responseJsonSchema']['additionalProperties'] === false, 'Final stage has no tools');
check($calls[3]['generationConfig']['responseJsonSchema']['properties']['resultIds']['items']['enum']
    === ['call_1', 'call_2', 'call_3'], 'Final schema restricts exact server-issued IDs');
check(json_decode($calls[3]['contents'][0]['parts'][0]['text'], true)['availableResultIds']
    === ['call_1', 'call_2', 'call_3'], 'Final input lists allowed IDs explicitly');
$metrics = $provider->metrics();
check($metrics['requests'] === 4 && $metrics['toolRequests'] === 3 && $metrics['totalTokens'] === 116
    && $metrics['thinkingTokens'] === 16 && $metrics['responseId'] === 'test-response-1', 'Usage and upstream ID');
echo "PASS: Gemini wire format, nine declarations, two tool rounds, signature and ID replay, structured final and token metrics\n";

$finalCall = static function (array $final) use ($request): array {
    $step = 0;
    $provider = new GeminiProvider(GeminiProvider::FLASH_LITE_MODEL, 'synthetic-key', static function () use (&$step, $final) {
        return ++$step === 1 ? wire([['text' => 'READY']]) : $final;
    });
    return $provider->complete(array_replace($request, ['toolRounds' => []]), 8000, 300);
};
$split = $finalCall(wire([
    ['text' => 'ignored internal thought', 'thought' => true],
    ['thoughtSignature' => 'opaque-signature'],
    ['text' => '{"language":"si",'], ['text' => '"kind":"clarify_budget","resultIds":[]}'],
]));
check($split === ['type' => 'final', 'language' => 'si', 'kind' => 'clarify_budget', 'resultIds' => []],
    'Visible JSON fragments join while thought and signature parts are ignored');
foreach ([
    [wire([['text' => '{"language":"en","kind":"greeting" }']]), 'final_schema', 'missing_required_field'],
    [wire([['text' => '{"language":"en","kind":"greeting","resultIds":[],"extra":null}']]), 'final_schema', 'additional_property'],
    [wire([['text' => '{"language":"en","kind":"greeting","resultIds":null}']]), 'final_schema', 'invalid_field_type'],
    [wire([['text' => '{"language":"en","kind":"greeting","resultIds":{}}']]), 'final_schema', 'invalid_field_type'],
    [wire([['text' => '{"language":"en"']]), 'final_json', 'invalid_json'],
    [wire([['text' => '{"language":"en"']], 'MAX_TOKENS'), 'final_envelope', 'truncated_at_token_limit'],
    [wire([['text' => 'text']], 'OTHER'), 'final_envelope', 'invalid_finish_reason'],
    [['status' => 200, 'body' => '{"candidates":[]}'], 'final_envelope', 'empty_candidates'],
    [['status' => 200, 'body' => '{"candidates":{}}'], 'final_envelope', 'invalid_candidates_type'],
    [wire([['functionCall' => ['name' => 'read_file']]]), 'final_parts', 'unexpected_response_part'],
] as [$response, $stage, $reason]) {
    $failure = fails('invalid_provider_response', static fn () => $finalCall($response));
    check($failure->validationStage === $stage && $failure->validationReason === $reason, 'Exact sanitized validation category');
}
echo "PASS: structured output parts, schema violations, empty candidates and truncation\n";

foreach ([
    [401, '', 'provider_authentication'], [403, 'test-key', 'provider_authentication'],
    [400, '{"error":{"details":[{"reason":"API_KEY_INVALID"}]}}', 'provider_authentication'],
    [400, '{}', 'provider_request_rejected'], [404, '{}', 'provider_model_unavailable'],
    [429, '{}', 'provider_rate_limited'], [503, '{}', 'provider_unavailable'],
    [200, '', 'invalid_provider_response'], [200, '{', 'invalid_provider_response'],
    [200, '{"promptFeedback":{"blockReason":"SAFETY"}}', 'provider_blocked'],
    [200, wire([['text' => '...']], 'MAX_TOKENS')['body'], 'invalid_provider_response'],
    [200, wire([['functionCall' => ['name' => 'read_file', 'args' => (object) []]]])['body'], 'invalid_tool_call'],
    [200, wire([['functionCall' => ['name' => 'search_vehicles', 'args' => []]]])['body'], 'invalid_tool_call'],
] as [$status, $body, $code]) {
    $attempts = 0;
    $provider = new GeminiProvider(GeminiProvider::MODEL, 'test-key', static function () use (&$attempts, $status, $body) {
        $attempts++;
        return ['status' => $status, 'body' => $body, 'retryAfter' => 19];
    });
    $failure = fails($code, fn () => $provider->complete($request + [], 8000, 300));
    check($attempts === 1, 'No automatic retry');
    if ($status !== 200) {
        $category = match ($code) {
            'provider_authentication' => 'authentication',
            'provider_rate_limited' => 'rate_limit',
            default => 'upstream_http',
        };
        check($failure->diagnostic === ['category' => $category, 'upstreamStatus' => $status], 'Sanitized upstream category');
    }
    if ($status === 429) {
        check($failure->retryAfter === 19 && $provider->metrics()['rateLimits'] === 1, 'Quota limit and Retry-After');
    }
}
$malformedDiscovery = new GeminiProvider(GeminiProvider::MODEL, 'test-key', static fn () => wire([]));
$failure = fails('invalid_provider_response', fn () => $malformedDiscovery->complete($request, 8000, 300));
check($failure->validationStage === 'discovery_envelope' && $failure->validationReason === 'invalid_content_parts',
    'Malformed discovery parts rejected and classified');
foreach (['provider_timeout', 'provider_unavailable'] as $code) {
    $provider = new GeminiProvider(GeminiProvider::MODEL, 'test-key', static fn () => throw new AssistantFailure($code));
    fails($code, fn () => $provider->complete($request, 8000, 300));
}
fails('provider_not_configured', fn () => new GeminiProvider('gemini-other', 'test-key', static fn () => []));
$lite = new GeminiProvider(GeminiProvider::FLASH_LITE_MODEL, 'test-key', static function ($url): array {
    check(str_ends_with($url, '/gemini-3.5-flash-lite:generateContent'), 'Explicit Flash-Lite endpoint');
    return wire([['functionCall' => ['name' => 'get_vehicle_availability', 'args' => ['id' => 101]]]]);
});
check($lite->complete($request, 8000, 300)['type'] === 'tools', 'Flash-Lite uses the same function parser');
fails('provider_not_configured', fn () => new GeminiProvider(GeminiProvider::MODEL, '', static fn () => []));
fails('provider_not_configured', fn () => new GeminiProvider(GeminiProvider::MODEL, "test-key\r\nInjected: yes", static fn () => []));
fails('provider_not_configured', fn () => new GeminiProvider(GeminiProvider::MODEL, 'test.key', static fn () => []));
$authorizationKey = new GeminiProvider(GeminiProvider::MODEL, 'AQ.' . str_repeat('x', 50), static function ($url, $headers) {
    check(in_array('x-goog-api-key: AQ.' . str_repeat('x', 50), $headers, true), 'Authorization key stays in the header');
    return wire([['functionCall' => ['name' => 'get_vehicle_availability', 'args' => ['id' => 101]]]]);
});
check($authorizationKey->complete($request, 8000, 300)['type'] === 'tools', 'Dotted Google authorization key accepted');
echo "PASS: safe auth, model, rate, TLS/transport simulation, empty, malformed, safety and invalid tool handling\n";

$file = tempnam(sys_get_temp_dir(), 'gemini-test-');
try {
    $budget = new GeminiBudget($file, 2, 1);
    $budget->reserve();
    fails('provider_rate_limited', fn () => $budget->reserve());
    $budget = new GeminiBudget($file, 2, 5);
    $budget->reserve();
    check(fails('provider_budget_exhausted', fn () => $budget->reserve())->retryAfter > 0, 'Daily limit persisted');
} finally {
    unlink($file);
}
foreach (['ලක්ෂ සියයක්' => '10000000.00', 'Laksha siyak' => '10000000.00', 'One crore' => '10000000.00',
    'කෝටි එකහමාරක්' => '15000000.00', '1.5 crore' => '15000000.00'] as $input => $value) {
    check(LkrPrice::normalize($input) === $value, 'Exact word amount');
}
echo "PASS: persistent development request budget, minute throttle and exact new word amounts\n";
