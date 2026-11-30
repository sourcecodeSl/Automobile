<?php
declare(strict_types=1);

require_once __DIR__ . '/AssistantProvider.php';
require_once __DIR__ . '/InventoryTools.php';
require_once __DIR__ . '/AssistantReply.php';

final class AssistantConversation
{
    private const SEARCH_TOOLS = ['search_vehicles', 'get_lowest_priced_vehicles'];
    private const MAX_ROUNDS = 4;
    private const MAX_CALLS = 6; // A separate budget of up to three read-only refreshes follows.
    private const MAX_PROVIDER_BYTES = 8192;
    private const MAX_TOOL_BYTES = 65536;

    public function __construct(
        private AssistantProvider $provider,
        private InventoryTools $tools,
        private array $config,
    ) {
    }

    public function reply(string $message, array &$state, int $deadline): array
    {
        $contracts = $this->tools->contracts();
        $searchFields = array_diff_key($contracts['search_vehicles']['inputSchema']['properties'], ['limit' => true, 'sort' => true]);
        $filters = $state['filters'] ?? [];
        $history = $state['history'] ?? [];
        $context = [
            'priorTurns' => $history,
            'filters' => $filters,
            'listingIds' => $state['listingIds'] ?? [],
        ];
        $prompt = require __DIR__ . '/system-prompt.php';
        $approved = [];
        $toolRounds = [];
        $maxRounds = ($this->config['maxToolRounds'] ?? self::MAX_ROUNDS - 1) + 1;
        $maxCalls = $this->config['maxToolCalls'] ?? self::MAX_CALLS;
        for ($round = 0; $round < $maxRounds; $round++) {
            $response = $this->provider->complete([
                'system' => $prompt, 'message' => $message, 'context' => $context,
                'tools' => array_values($contracts), 'toolRounds' => $toolRounds,
            ], self::remaining($deadline), $this->config['maxOutputTokens']);
            self::remaining($deadline);
            try {
                $wire = json_encode($response, JSON_THROW_ON_ERROR, 16);
            } catch (JsonException) {
                throw AssistantFailure::invalidResponse('normalized_response', 'invalid_json');
            }
            if (strlen($wire) > self::MAX_PROVIDER_BYTES) {
                throw AssistantFailure::invalidResponse('normalized_response', 'response_size_limit');
            }
            if (($response['type'] ?? null) === 'final') {
                [$language, $kind, $ids, $attributes] = $this->validateFinal($response, $approved);
                $fresh = [];
                $nextFilters = $state['filters'] ?? [];
                $listingIds = $state['listingIds'] ?? [];
                $replacesListings = false;
                foreach ($ids as $id) {
                    [$name, $arguments] = $approved[$id];
                    $data = $this->query($name, $arguments, $deadline);
                    $fresh[] = [$name, $data];
                    if (in_array($name, self::SEARCH_TOOLS, true)) {
                        $nextFilters = array_intersect_key($arguments, $searchFields);
                    }
                    if (in_array($name, [...self::SEARCH_TOOLS, 'get_vehicle_details', 'compare_vehicles'], true)) {
                        $replacesListings = true;
                    } elseif ($name === 'get_vehicle_availability') {
                        $listingIds = array_values(array_diff($listingIds, [$data['id']]));
                        if ($data['status'] === 'available') {
                            array_unshift($listingIds, $data['id']);
                        }
                    }
                }
                $output = AssistantReply::render($language, $kind, $fresh, $this->config['maxToolResults'], $attributes);
                $history[] = ['message' => $message, 'outcome' => $kind];
                $history = array_slice($history, -$this->config['maxConversationTurns']);
                while (strlen(json_encode($history, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 12000) {
                    array_shift($history);
                }
                $state = [
                    'history' => $history, 'filters' => $nextFilters,
                    'listingIds' => $replacesListings ? array_column($output['vehicles'], 'id')
                        : array_slice($listingIds, 0, $this->config['maxToolResults']),
                ];
                return $output;
            }
            $calls = $response['calls'] ?? null;
            if (($response['type'] ?? null) !== 'tools' || array_diff_key($response, ['type' => true, 'calls' => true, 'dropFilters' => true])
                || !is_array($calls) || !array_is_list($calls) || $calls === []) {
                throw AssistantFailure::invalidResponse('normalized_response', 'invalid_tool_batch');
            }
            if ($round === $maxRounds - 1 || count($approved) + count($calls) > $maxCalls) {
                throw new AssistantFailure('tool_limit');
            }
            $drop = $response['dropFilters'] ?? [];
            if (!is_array($drop) || !array_is_list($drop) || ($round > 0 && $drop !== [])) {
                throw new AssistantFailure('invalid_tool_call');
            }
            foreach ($drop as $field) {
                if (!is_string($field) || !isset($searchFields[$field])) {
                    throw new AssistantFailure('invalid_tool_call');
                }
                unset($filters[$field]);
            }
            $results = [];
            $roundFilters = $filters;
            foreach ($calls as $call) {
                if (!is_array($call) || count($call) !== 2 || !is_string($call['name'] ?? null)
                    || !isset($contracts[$call['name']]) || !is_array($call['arguments'] ?? null)) {
                    throw new AssistantFailure('invalid_tool_call');
                }
                $name = $call['name'];
                $args = $call['arguments'];
                foreach (['min_price', 'max_price'] as $field) {
                    if (in_array($name, self::SEARCH_TOOLS, true) && is_string($args[$field] ?? null)
                        && preg_match('~' . LkrPrice::DECIMAL . '~D', $args[$field]) !== 1) {
                        try {
                            $args[$field] = LkrPrice::normalize($args[$field]);
                        } catch (InvalidArgumentException) {
                            throw new AssistantFailure('invalid_tool_call');
                        }
                    }
                }
                if (in_array($name, self::SEARCH_TOOLS, true)) {
                    $args += $roundFilters;
                    $filters = array_intersect_key($args, $searchFields);
                }
                $data = $this->query($name, $args, $deadline);
                $id = 'call_' . (count($approved) + 1);
                $approved[$id] = [$name, $args];
                $results[] = ['id' => $id, 'name' => $name, 'arguments' => $args, 'data' => $data,
                    'generatedArguments' => $call['arguments']];
            }
            $toolRounds[] = $results;
            if (strlen(json_encode($toolRounds, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > self::MAX_TOOL_BYTES) {
                throw new AssistantFailure('tool_limit');
            }
        }
        throw new AssistantFailure('tool_limit');
    }

    private function query(string $name, array $arguments, int $deadline): mixed
    {
        self::remaining($deadline);
        $result = $this->tools->execute($name, $arguments);
        self::remaining($deadline);
        if (isset($result['error'])) {
            throw new AssistantFailure($result['error']['code'] === 'inventory_unavailable' ? 'inventory_unavailable' : 'invalid_tool_call');
        }
        return $result['data'];
    }

    private function validateFinal(array $response, array $approved): array
    {
        $language = $response['language'] ?? null;
        $kind = $response['kind'] ?? null;
        $ids = $response['resultIds'] ?? null;
        $attributes = array_key_exists('attributes', $response) ? $response['attributes'] : [];
        if (array_diff_key($response, array_fill_keys(['type', 'language', 'kind', 'resultIds', 'attributes'], true))
            || !is_string($language) || !is_string($kind)
            || !is_array($ids) || !array_is_list($ids)) {
            throw AssistantFailure::invalidResponse('final_decision', 'final_decision_schema_mismatch');
        }
        if (!in_array($language, AssistantReply::LANGUAGES, true)) {
            throw AssistantFailure::invalidResponse('final_decision', 'unsupported_language');
        }
        if (!in_array($kind, AssistantReply::KINDS, true)) {
            throw AssistantFailure::invalidResponse('final_decision', 'invalid_response_intent');
        }
        if (count($ids) > 3 || ($kind === 'inventory') !== ($ids !== [])) {
            throw AssistantFailure::invalidResponse('final_decision', 'result_count_mismatch');
        }
        if (!is_array($attributes) || !array_is_list($attributes) || count($attributes) > count(AssistantReply::ATTRIBUTES)
            || ($kind !== 'inventory' && $attributes !== [])) {
            throw AssistantFailure::invalidResponse('final_decision', 'invalid_attributes');
        }
        $seenAttributes = [];
        foreach ($attributes as $attribute) {
            if (!is_string($attribute) || !in_array($attribute, AssistantReply::ATTRIBUTES, true)
                || isset($seenAttributes[$attribute])) {
                throw AssistantFailure::invalidResponse('final_decision', 'invalid_attributes');
            }
            $seenAttributes[$attribute] = true;
        }
        $seen = [];
        foreach ($ids as $id) {
            if (!is_string($id)) {
                throw AssistantFailure::invalidResponse('final_decision', 'invalid_result_id_type');
            }
            if (!isset($approved[$id])) {
                throw AssistantFailure::invalidResponse('final_decision', 'unknown_result_id');
            }
            if (isset($seen[$id])) {
                throw AssistantFailure::invalidResponse('final_decision', 'duplicate_result_id');
            }
            $seen[$id] = true;
        }
        return [$language, $kind, $ids, $attributes];
    }

    public static function remaining(int $deadline): int
    {
        $milliseconds = intdiv($deadline - hrtime(true), 1_000_000);
        if ($milliseconds < 1) {
            throw new AssistantFailure('provider_timeout');
        }
        return $milliseconds;
    }
}
