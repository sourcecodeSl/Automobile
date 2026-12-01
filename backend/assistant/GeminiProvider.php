<?php
declare(strict_types=1);

require_once __DIR__ . '/GeminiHttpTransport.php';
require_once __DIR__ . '/GeminiBudget.php';
require_once __DIR__ . '/AssistantReply.php';
require_once __DIR__ . '/AssistantNeeds.php';
require_once __DIR__ . '/AssistantSemanticDecision.php';

final class GeminiProvider implements AssistantToolFinalizer
{
    public const MODEL = GeminiBudget::FLASH;
    public const FLASH_LITE_MODEL = GeminiBudget::FLASH_LITE;
    private array $contents = [];
    private array $pending = [];
    private array $usage = [
        'requests' => 0, 'toolRequests' => 0, 'inputTokens' => 0, 'outputTokens' => 0, 'thinkingTokens' => 0,
        'totalTokens' => 0, 'latencyMs' => 0, 'maxLatencyMs' => 0, 'rateLimits' => 0, 'failedRequests' => 0, 'truncations' => 0,
    ];
    private ?string $responseId = null;
    private ?string $finishReason = null;
    private ?int $upstreamStatus = null;
    private array $observed = [];
    private ?array $decision = null;
    private bool $retriedTruncation = false;
    private const RETRY_MIN_MS = 3000;

    public function __construct(
        private string $model,
        private string $key,
        private Closure $send,
        private ?GeminiBudget $budget = null,
        private bool $observe = false,
        private int $maxRequests = 5,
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
            GeminiBudget::fromConfig(dirname(__DIR__, 2) . '/.local-dev/gemini-budget.json', $config), $observe,
            $config['maxToolRounds'] + 2);
    }

    public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
    {
        $deadline = hrtime(true) + $remainingMs * 1_000_000;
        if ($this->observe) {
            $this->observed = array_merge([], ...$request['toolRounds']);
        }
        $input = self::customerInput($request);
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
        if ($allowDrop) {
            $semantic = AssistantSemanticDecision::declaration();
            $declarations[$semantic['name']] = $semantic;
        }
        $base = [
            'systemInstruction' => ['parts' => [['text' => $request['system']
            . "\nStart with resolve_conversation for ordinary conversation, guidance or clarification. Use tools only for needed inventory facts. Once evidence is sufficient, output READY. Never repeat the same lookup."]]],
            'generationConfig' => ['maxOutputTokens' => min($maxOutputTokens, $this->model === self::FLASH_LITE_MODEL ? 384 : 512),
                'thinkingConfig' => ['thinkingLevel' => $this->model === self::FLASH_LITE_MODEL ? 'MINIMAL' : 'LOW']],
        ];
        $content = $this->generateWithRecovery($base + [
            'contents' => $this->contents, 'tools' => [['functionDeclarations' => array_values($declarations)]],
            'toolConfig' => ['functionCallingConfig' => ['mode' => 'AUTO']],
        ], $deadline, true, $maxOutputTokens);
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
            if ($call->name === 'resolve_conversation') {
                if (count(array_filter($content->parts, static fn (stdClass $item): bool => property_exists($item, 'functionCall'))) !== 1) {
                    throw AssistantFailure::invalidResponse('semantic_decision', 'mixed_inventory_and_conversation');
                }
                $decision = AssistantSemanticDecision::fromWire($args);
                if ($this->observe) {
                    $this->decision = $decision;
                }
                return ['type' => 'conversation', 'decision' => $decision];
            }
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
        return $this->finalize($request, $deadline, $maxOutputTokens);
    }

    private static function customerInput(array $request): array
    {
        $context = $request['context'];
        if (isset($context['priorTurns'])) {
            $context['priorTurns'] = array_slice($context['priorTurns'], -3);
        }
        return ['customerMessage' => $request['message'], 'context' => $context];
    }

    public function finalizeTools(array $request, int $remainingMs, int $maxOutputTokens): array
    {
        return $this->finalize($request, hrtime(true) + $remainingMs * 1_000_000, $maxOutputTokens);
    }

    private function finalize(array $request, int $deadline, int $maxOutputTokens): array
    {
        if ($this->observe) {
            $this->observed = array_merge([], ...$request['toolRounds']);
        }
        // A separate no-tools request uses stable structured-output behavior. Discovery prose is discarded.
        $resultIds = array_column(array_merge([], ...$request['toolRounds']), 'id');
        $base = ['generationConfig' => [
            'thinkingConfig' => ['thinkingLevel' => $this->model === self::FLASH_LITE_MODEL ? 'MINIMAL' : 'LOW'],
        ]];
        $base['systemInstruction']['parts'][0]['text'] = $request['system']
            . "\nReturn only a JSON decision. For inventory, copy one to three IDs from availableResultIds, even for an empty result."
            . ' Use requested attributes only. Browse uses []; cheapest uses price; lowest mileage uses mileage.'
            . ' Select registration_year or features when requested even if unverified.'
            . ' Other kinds use no result IDs or attributes. Use guidanceTopic for guidance, handover for dealership arrangements,'
            . ' and an approved preferenceFocus with clarify_preferences to confirm a soft preference.';
        $base['generationConfig']['responseMimeType'] = 'application/json';
        $base['generationConfig']['maxOutputTokens'] = min($maxOutputTokens, $this->model === self::FLASH_LITE_MODEL ? 256 : 384);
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
                'guidanceTopic' => ['type' => 'string', 'enum' => AssistantReply::GUIDANCE_TOPICS],
                'preferenceFocus' => ['type' => 'string', 'enum' => AssistantNeeds::SOFT_FOCUS],
            ], 'required' => ['language', 'kind', 'resultIds', 'attributes'], 'additionalProperties' => false,
        ];
        $publicResults = array_map(static fn (array $round): array => array_map(
            static fn (array $row): array => array_diff_key($row, ['generatedArguments' => true]), $round
        ), $request['toolRounds']);
        $final = $this->generateWithRecovery($base + ['contents' => [self::user(self::customerInput($request) + [
            'availableResultIds' => $resultIds, 'results' => $publicResults,
        ])]],
            $deadline, false, $maxOutputTokens);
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
        if (array_diff_key($decision, $required + ['attributes' => true, 'guidanceTopic' => true, 'preferenceFocus' => true])) {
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

    public function upstreamOutcome(): array
    {
        return ['upstreamStatus' => $this->upstreamStatus, 'finishReason' => $this->finishReason];
    }

    public function modelName(): string
    {
        return $this->model;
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

    private function generateWithRecovery(array $payload, int $deadline, bool $tools, int $configuredCap): stdClass
    {
        try {
            return $this->generate($payload, $deadline, $tools);
        } catch (AssistantFailure $failure) {
            $currentCap = $payload['generationConfig']['maxOutputTokens'];
            $retryCap = min($configuredCap, 640, 2 * $currentCap);
            if ($failure->validationReason !== 'truncated_at_token_limit' || $this->retriedTruncation
                || $this->budget === null || $retryCap <= $currentCap
                || $this->usage['requests'] >= $this->maxRequests
                || $deadline - hrtime(true) < self::RETRY_MIN_MS * 1_000_000) {
                throw $failure;
            }
            $this->retriedTruncation = true;
            $payload['generationConfig']['maxOutputTokens'] = $retryCap;
            try {
                return $this->generate($payload, $deadline, $tools);
            } catch (AssistantFailure $retryFailure) {
                if (in_array($retryFailure->safeCode, ['provider_rate_limited', 'provider_budget_exhausted'], true)
                    && $retryFailure->diagnostic === []) {
                    throw $failure;
                }
                throw $retryFailure;
            }
        }
    }

    private function generate(array $payload, int $deadline, bool $tools): stdClass
    {
        if ($this->usage['requests'] >= $this->maxRequests) {
            throw new AssistantFailure('tool_limit', validationStage: 'provider_requests', validationReason: 'turn_request_cap');
        }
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
        $this->finishReason = $this->upstreamStatus = null;
        $start = hrtime(true);
        try {
            $response = ($this->send)(
                'https://generativelanguage.googleapis.com/v1beta/models/' . $this->model . ':generateContent',
                ['Content-Type: application/json', 'x-goog-api-key: ' . $this->key], $json, $remaining
            );
            $status = $response['status'];
            $this->upstreamStatus = $status;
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
            $this->finishReason = in_array($reason, ['STOP', 'MAX_TOKENS', 'SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT',
                'SPII', 'RECITATION', 'MALFORMED_FUNCTION_CALL', 'UNEXPECTED_TOOL_CALL', 'OTHER'], true)
                ? $reason : ($reason === null ? null : 'unrecognized');
            if (isset($data->promptFeedback->blockReason)
                || in_array($reason, ['SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'RECITATION'], true)) {
                throw new AssistantFailure('provider_blocked');
            }
            $content = $candidate->content ?? null;
            if (!$candidate instanceof stdClass) {
                throw AssistantFailure::invalidResponse($stage, 'empty_candidates');
            }
            if ($reason !== 'STOP') {
                $this->usage['truncations'] += (int) ($reason === 'MAX_TOKENS');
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
