<?php
declare(strict_types=1);

require_once __DIR__ . '/GeminiHttpTransport.php';
require_once __DIR__ . '/GeminiBudget.php';
require_once __DIR__ . '/AssistantReply.php';

final class GeminiProvider implements AssistantProvider
{
    public const MODEL = 'gemini-3.8-flash';
    public const FLASH_LITE_MODEL = 'gemini-3.5-flash-lite';
    private array $contents = [];
    private array $pending = [];
    private array $usage = [
        'requests' => 0, 'toolRequests' => 0, 'inputTokens' => 0, 'outputTokens' => 0, 'thinkingTokens' => 0,
        'totalTokens' => 0, 'latencyMs' => 0, 'maxLatencyMs' => 0, 'rateLimits' => 0, 'failedRequests' => 0,
    ];
    private ?string $responseId = null;
    private array $observed = [];
    private ?array $decision = null;

    public function __construct(
        private string $model,
        private string $key,
        private Closure $send,
        private ?GeminiBudget $budget = null,
        private bool $observe = false,
    ) {
        if (!in_array($model, [self::MODEL, self::FLASH_LITE_MODEL], true) || strlen($key) > 256
            || preg_match('/^(?:AQ\.)?[A-Za-z0-9_-]+$/D', $key) !== 1) {
            throw new AssistantFailure('provider_not_configured');
        }
    }

    public static function fromConfig(array $config, bool $observe = false): self
    {
        if ($config['provider'] !== 'gemini' || !$config['geminiSyntheticOnly']
            || getenv('AUTOMOBILE_LOCAL_API') !== '1' || !extension_loaded('curl')
            || $config['geminiDailyRequests'] < 1 || !is_string($config['geminiApiKey'])) {
            throw new AssistantFailure('provider_not_configured');
        }
        $transport = new GeminiHttpTransport($config['connectTimeout'] * 1000, $config['geminiCaFile']);
        return new self($config['model'] ?? self::MODEL, $config['geminiApiKey'], $transport(...),
            new GeminiBudget(dirname(__DIR__, 2) . '/.local-dev/gemini-budget.json',
                $config['geminiDailyRequests'], $config['geminiRequestsPerMinute']), $observe);
    }

    public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
    {
        $deadline = hrtime(true) + $remainingMs * 1_000_000;
        $input = ['customerMessage' => $request['message'], 'context' => $request['context']];
        if ($this->contents === []) {
            $this->contents[] = self::user($input);
        } else {
            $results = $request['toolRounds'][array_key_last($request['toolRounds'])] ?? [];
            if ($this->pending === [] || count($results) !== count($this->pending)) {
                throw AssistantFailure::invalidResponse('tool_replay', 'result_count_mismatch');
            }
            $parts = [];
            foreach ($this->pending as $i => $call) {
                $result = $results[$i];
                if ($result['name'] !== $call['name']) {
                    throw AssistantFailure::invalidResponse('tool_replay', 'function_name_mismatch');
                }
                $fields = ['name' => $call['name'], 'response' => ['resultId' => $result['id'], 'data' => $result['data']]];
                if ($call['id'] !== null) {
                    $fields['id'] = $call['id'];
                }
                $parts[] = ['functionResponse' => $fields];
            }
            $this->contents[] = ['role' => 'user', 'parts' => $parts];
            $this->pending = [];
        }

        $declarations = [];
        $allowDrop = $request['toolRounds'] === [];
        foreach ($request['tools'] as $tool) {
            $schema = $tool['inputSchema'];
            if ($allowDrop && in_array($tool['name'], ['search_vehicles', 'get_lowest_priced_vehicles'], true)) {
                $filterKeys = array_keys(array_diff_key($schema['properties'], ['sort' => true, 'limit' => true]));
                $schema['properties']['dropFilters'] = [
                    'type' => 'array', 'items' => ['type' => 'string', 'enum' => $filterKeys],
                    'maxItems' => count($filterKeys), 'description' => 'Remove prior filters only when explicitly requested.',
                ];
            }
            $declarations[$tool['name']] = [
                'name' => $tool['name'], 'description' => $tool['description'], 'parametersJsonSchema' => $schema,
            ];
        }
        $base = [
            'systemInstruction' => ['parts' => [['text' => $request['system']
                . "\nUse native function calls during discovery. If no call is needed, output READY."]]],
            'generationConfig' => ['maxOutputTokens' => $maxOutputTokens, 'thinkingConfig' => ['thinkingLevel' => 'LOW']],
        ];
        $content = $this->generate($base + [
            'contents' => $this->contents, 'tools' => [['functionDeclarations' => array_values($declarations)]],
            'toolConfig' => ['functionCallingConfig' => ['mode' => 'AUTO']],
        ], $deadline, true);
        $calls = [];
        $drop = [];
        $usedIds = [];
        foreach ($content->parts as $part) {
            if (!property_exists($part, 'functionCall')) {
                continue;
            }
            $call = $part->functionCall;
            if (!$call instanceof stdClass || !is_string($call->name ?? null) || !isset($declarations[$call->name])
                || (property_exists($call, 'args') && !$call->args instanceof stdClass)
                || (property_exists($call, 'id') && (!is_string($call->id) || $call->id === ''
                    || strlen($call->id) > 256 || isset($usedIds[$call->id])))) {
                throw new AssistantFailure('invalid_tool_call');
            }
            $args = isset($call->args) ? get_object_vars($call->args) : [];
            if (array_key_exists('dropFilters', $args)) {
                if (!isset($declarations[$call->name]['parametersJsonSchema']['properties']['dropFilters'])
                    || !is_array($args['dropFilters']) || !array_is_list($args['dropFilters'])) {
                    throw new AssistantFailure('invalid_tool_call');
                }
                $drop = [...$drop, ...$args['dropFilters']];
                unset($args['dropFilters']);
            }
            $calls[] = ['name' => $call->name, 'arguments' => $args];
            $this->pending[] = ['name' => $call->name, 'id' => $call->id ?? null];
            if (isset($call->id)) {
                $usedIds[$call->id] = true;
            }
        }
        if ($calls !== []) {
            // Reuse the complete provider content, including opaque thought signatures, without rebuilding its parts.
            $this->contents[] = $content;
            return ['type' => 'tools', 'calls' => $calls, 'dropFilters' => $drop];
        }
        if (self::text($content) === '') {
            throw AssistantFailure::invalidResponse('discovery', 'missing_visible_text');
        }
        if ($this->observe) {
            $this->observed = array_merge([], ...$request['toolRounds']);
        }
        // A separate no-tools request uses stable structured-output behavior. Discovery prose is discarded.
        $resultIds = array_column(array_merge([], ...$request['toolRounds']), 'id');
        $base['systemInstruction']['parts'][0]['text'] = $request['system']
            . "\nFINAL STAGE ONLY. Do not call tools. Return a JSON object with language, kind and resultIds."
            . ' For an inventory answer, use kind inventory and copy one to three exact strings from availableResultIds.'
            . ' Select the result even when its inventory data is empty. Never use vehicle IDs or Gemini function-call IDs.'
            . ' For a greeting, clarification, unsupported question or private request, select the corresponding kind and return resultIds as [].'
            . ' Set attributes to all the fields the customer asked about. For "eke mileage eka keeyada?" use ["mileage"],'
            . ' "price ekai mileage ekai" uses ["price","mileage"], and "Meeka automatic da?" uses ["transmission"].'
            . ' For browsing use attributes []. For cheapest use price; for lowest mileage use mileage.'
            . ' Use registration_year and features for those questions even if data is unavailable.'
            . ' Choose mixed for Sinhala script combined with substantive English words such as price and mileage.'
            . ' Choose singlish for Sinhala transliterated into Latin script. A question written partly in Sinhala script is never singlish'
            . ' unless the customer explicitly asks for a Singlish reply. A brand name alone does not make Sinhala mixed.'
            . ' Respect the requested response language. Do not include any answer text or vehicle facts.';
        $base['generationConfig']['responseMimeType'] = 'application/json';
        $idSchema = ['type' => 'string'];
        if ($resultIds !== []) {
            $idSchema['enum'] = $resultIds;
        }
        $base['generationConfig']['responseJsonSchema'] = [
            'type' => 'object', 'properties' => [
                'language' => ['type' => 'string', 'enum' => AssistantReply::LANGUAGES],
                'kind' => ['type' => 'string', 'enum' => AssistantReply::KINDS],
                'resultIds' => ['type' => 'array', 'items' => $idSchema, 'maxItems' => min(3, count($resultIds))],
                'attributes' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => AssistantReply::ATTRIBUTES]],
            ], 'required' => ['language', 'kind', 'resultIds', 'attributes'], 'additionalProperties' => false,
        ];
        $publicResults = array_map(static fn (array $round): array => array_map(
            static fn (array $row): array => array_diff_key($row, ['generatedArguments' => true]), $round
        ), $request['toolRounds']);
        $final = $this->generate($base + ['contents' => [self::user($input + [
            'availableResultIds' => $resultIds, 'results' => $publicResults,
        ])]],
            $deadline, false);
        foreach ($final->parts as $part) {
            $fields = get_object_vars($part);
            if (array_diff_key($fields, ['text' => true, 'thought' => true, 'thoughtSignature' => true])
                || (array_key_exists('thought', $fields) && !is_bool($part->thought))
                || (array_key_exists('thoughtSignature', $fields) && !is_string($part->thoughtSignature))
                || (array_key_exists('text', $fields) ? !is_string($part->text) : !isset($part->thoughtSignature))) {
                throw AssistantFailure::invalidResponse('final_parts', 'unexpected_response_part');
            }
        }
        try {
            $decision = json_decode(self::text($final), false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw AssistantFailure::invalidResponse('final_json', 'invalid_json');
        }
        if (!$decision instanceof stdClass) {
            throw AssistantFailure::invalidResponse('final_schema', 'expected_object');
        }
        $decision = get_object_vars($decision);
        $required = ['language' => true, 'kind' => true, 'resultIds' => true];
        if (array_diff_key($required, $decision)) {
            throw AssistantFailure::invalidResponse('final_schema', 'missing_required_field');
        }
        if (array_diff_key($decision, $required + ['attributes' => true])) {
            throw AssistantFailure::invalidResponse('final_schema', 'additional_property');
        }
        if (!is_string($decision['language']) || !is_string($decision['kind']) || !is_array($decision['resultIds'])
            || (array_key_exists('attributes', $decision) && !is_array($decision['attributes']))) {
            throw AssistantFailure::invalidResponse('final_schema', 'invalid_field_type');
        }
        if ($this->observe) {
            $this->decision = $decision;
        }
        return ['type' => 'final'] + $decision;
    }

    public function metrics(): array
    {
        return $this->usage + ['responseId' => $this->responseId];
    }

    public function observations(): array
    {
        return ['tools' => $this->observed, 'decision' => $this->decision];
    }

    private static function user(array $data): array
    {
        return ['role' => 'user', 'parts' => [['text' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]]];
    }

    private static function text(stdClass $content): string
    {
        $text = '';
        foreach ($content->parts as $part) {
            if (($part->thought ?? false) !== true && is_string($part->text ?? null)) {
                $text .= $part->text;
            }
        }
        return trim($text);
    }

    private function generate(array $payload, int $deadline, bool $tools): stdClass
    {
        $stage = $tools ? 'discovery_envelope' : 'final_envelope';
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $remaining = intdiv($deadline - hrtime(true), 1_000_000);
        if ($remaining < 1) {
            throw new AssistantFailure('provider_timeout');
        }
        if (strlen($json) > 196608) {
            throw new AssistantFailure('tool_limit');
        }
        $this->budget?->reserve();
        $this->usage['requests']++;
        $this->usage['toolRequests'] += (int) $tools;
        $start = hrtime(true);
        try {
            $response = ($this->send)(
                'https://generativelanguage.googleapis.com/v1beta/models/' . $this->model . ':generateContent',
                ['Content-Type: application/json', 'x-goog-api-key: ' . $this->key], $json, $remaining
            );
            $status = $response['status'];
            if ($status !== 200) {
                if ($status === 429) {
                    $this->usage['rateLimits']++;
                }
                $code = match ($status) {
                    401, 403 => 'provider_authentication', 404 => 'provider_model_unavailable',
                    429 => 'provider_rate_limited', 400 => 'provider_request_rejected', default => 'provider_unavailable',
                };
                if ($status === 400) {
                    $error = json_decode($response['body']);
                    foreach ((array) ($error->error->details ?? []) as $detail) {
                        if (($detail->reason ?? null) === 'API_KEY_INVALID') {
                            $code = 'provider_authentication';
                        }
                    }
                }
                $category = match ($code) {
                    'provider_authentication' => 'authentication',
                    'provider_rate_limited' => 'rate_limit',
                    default => 'upstream_http',
                };
                throw new AssistantFailure($code, $response['retryAfter'] ?? null,
                    diagnostic: ['category' => $category, 'upstreamStatus' => $status]);
            }
            try {
                $data = json_decode($response['body'], false, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw AssistantFailure::invalidResponse($stage, 'invalid_json');
            }
            if (!$data instanceof stdClass) {
                throw AssistantFailure::invalidResponse($stage, 'expected_object');
            }
            foreach (['promptTokenCount' => 'inputTokens', 'candidatesTokenCount' => 'outputTokens',
                'thoughtsTokenCount' => 'thinkingTokens', 'totalTokenCount' => 'totalTokens'] as $key => $metric) {
                $value = $data->usageMetadata->$key ?? null;
                if (is_int($value) && $value >= 0) {
                    $this->usage[$metric] += $value;
                }
            }
            if (is_string($data->responseId ?? null) && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $data->responseId)) {
                $this->responseId = $data->responseId;
            }
            $candidates = $data->candidates ?? [];
            if (!is_array($candidates) || !array_is_list($candidates)) {
                throw AssistantFailure::invalidResponse($stage, 'invalid_candidates_type');
            }
            $candidate = $candidates[0] ?? null;
            $reason = $candidate->finishReason ?? null;
            if (isset($data->promptFeedback->blockReason)
                || in_array($reason, ['SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'RECITATION'], true)) {
                throw new AssistantFailure('provider_blocked');
            }
            $content = $candidate->content ?? null;
            if (!$candidate instanceof stdClass) {
                throw AssistantFailure::invalidResponse($stage, 'empty_candidates');
            }
            if ($reason !== 'STOP') {
                throw AssistantFailure::invalidResponse($stage, $reason === 'MAX_TOKENS' ? 'truncated_at_token_limit' : 'invalid_finish_reason');
            }
            if (!$content instanceof stdClass) {
                throw AssistantFailure::invalidResponse($stage, 'missing_content');
            }
            if (($content->role ?? null) !== 'model') {
                throw AssistantFailure::invalidResponse($stage, 'invalid_content_role');
            }
            if (!is_array($content->parts ?? null) || $content->parts === []
                || count(array_filter($content->parts, static fn ($part) => $part instanceof stdClass)) !== count($content->parts)) {
                throw AssistantFailure::invalidResponse($stage, 'invalid_content_parts');
            }
            return $content;
        } catch (AssistantFailure $failure) {
            $this->usage['failedRequests']++;
            throw $failure;
        } finally {
            $elapsed = intdiv(hrtime(true) - $start, 1_000_000);
            $this->usage['latencyMs'] += $elapsed;
            $this->usage['maxLatencyMs'] = max($this->usage['maxLatencyMs'], $elapsed);
        }
    }
}
