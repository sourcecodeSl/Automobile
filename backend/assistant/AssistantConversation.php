<?php
declare(strict_types=1);

require_once __DIR__ . '/AssistantProvider.php';
require_once __DIR__ . '/InventoryTools.php';
require_once __DIR__ . '/AssistantReply.php';
require_once __DIR__ . '/AssistantTurn.php';

final class AssistantConversation
{
    private const SEARCH_TOOLS = ['search_vehicles', 'get_lowest_priced_vehicles'];
    private const PRICE_FIELDS = ['min_price' => true, 'max_price' => true];
    private const MAX_ROUNDS = 4;
    private const MAX_CALLS = 6; // A separate budget of up to three read-only refreshes follows.
    private const MAX_PROVIDER_BYTES = 8192;
    private const MAX_TOOL_BYTES = 65536;
    private ?array $decision = null;

    public function decision(): ?array
    {
        return $this->decision;
    }

    public function __construct(
        private AssistantProvider $provider,
        private InventoryTools $tools,
        private array $config,
    ) {
    }

    public function reply(string $message, array &$state, int $deadline): array
    {
        $this->decision = null;
        self::remaining($deadline);
        $languageHint = AssistantTurn::language($message, $state['language'] ?? null);
        $unitReply = isset($state['pendingBudgetMessage']) ? AssistantTurn::statedUnit($message) : null;
        if ($unitReply !== null) {
            $languageHint ??= $state['language'] ?? null;
        }
        $budgetMessage = $unitReply === null ? $message : $state['pendingBudgetMessage'];
        $priceRemovals = array_fill_keys(AssistantTurn::priceRemovals($message), true);
        $previousUnit = count($priceRemovals) === 2 ? null : ($state['budgetUnit'] ?? null);
        $budget = AssistantTurn::budget($budgetMessage, $unitReply ?? $previousUnit,
            $state['awaitingBudgetUnit'] ?? false);
        $savedFilters = AssistantTurn::startsNewSearch($message) ? [] : ($state['filters'] ?? []);
        $prices = ($budget['bounds'] ?? []) + array_diff_key(array_intersect_key($savedFilters, self::PRICE_FIELDS), $priceRemovals);
        $localKind = AssistantTurn::localKind($message);
        if ($localKind === null && (($budget['clarify'] ?? false)
            || (isset($prices['min_price'], $prices['max_price'])
                && LkrPrice::cents($prices['min_price']) > LkrPrice::cents($prices['max_price'])))) {
            $localKind = 'clarify_budget';
        }
        if ($localKind !== null) {
            $language = $languageHint ?? 'en';
            $state['language'] = $language;
            $state['awaitingBudgetUnit'] = $localKind === 'clarify_budget';
            if ($localKind === 'clarify_budget') {
                $state['pendingBudgetMessage'] = $budgetMessage;
            } else {
                unset($state['pendingBudgetMessage']);
            }
            $this->decision = ['language' => $language, 'kind' => $localKind, 'resultIds' => [], 'attributes' => []];
            return AssistantReply::render($language, $localKind, [], $this->config['maxToolResults']);
        }
        $contracts = $this->tools->contracts();
        $searchFields = array_diff_key($contracts['search_vehicles']['inputSchema']['properties'], ['limit' => true, 'sort' => true]);
        $filters = array_diff_key($savedFilters, self::PRICE_FIELDS);
        $history = $state['history'] ?? [];
        $context = [
            'priorTurns' => $history,
            'filters' => $savedFilters,
            'listingIds' => $state['listingIds'] ?? [],
            'responseLanguage' => $languageHint,
            'verifiedPriceBounds' => $budget['bounds'] ?? [],
            'budgetFollowUp' => $unitReply === null ? null : $budgetMessage,
        ];
        $prompt = require __DIR__ . '/system-prompt.php';
        $approved = [];
        $toolRounds = [];
        $turnResults = [];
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
                $language = $languageHint ?? $language;
                $fresh = [];
                $nextFilters = array_diff_key($savedFilters, self::PRICE_FIELDS) + $prices;
                $listingIds = $state['listingIds'] ?? [];
                $replacesListings = false;
                foreach ($ids as $id) {
                    [$name, $arguments] = $approved[$id];
                    $data = $this->query($name, $arguments, $deadline, $prices);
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
                $includePrice = preg_match('/\b(?:recommend|show|find|any|looking for)\b|වාහන\s+තියෙනවා|\bekak\s+(?:one|thiyenawada)\b/iu',
                    $message) === 1;
                $output = AssistantReply::render($language, $kind, $fresh, $this->config['maxToolResults'], $attributes, $includePrice);
                $history[] = ['message' => $message, 'outcome' => $kind];
                $history = array_slice($history, -$this->config['maxConversationTurns']);
                while (strlen(json_encode($history, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 12000) {
                    array_shift($history);
                }
                $state = [
                    'history' => $history, 'filters' => $nextFilters,
                    'listingIds' => $replacesListings ? array_column($output['vehicles'], 'id')
                        : array_slice($listingIds, 0, $this->config['maxToolResults']),
                    'language' => $language,
                    'budgetUnit' => $budget['unit'] ?? $previousUnit,
                    'awaitingBudgetUnit' => $kind === 'clarify_budget',
                ];
                $this->decision = ['language' => $language, 'kind' => $kind, 'resultIds' => $ids, 'attributes' => $attributes];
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
                if (isset(self::PRICE_FIELDS[$field])) {
                    continue; // Customer text already resolved price removal; disregard the provider's proposal.
                }
                if (isset($filters[$field]) && !AssistantTurn::allowsFilterRemoval($message, $field, $filters[$field])) {
                    throw new AssistantFailure('invalid_tool_call', validationStage: 'inventory_arguments',
                        validationReason: 'unrequested_filter_removal');
                }
                unset($filters[$field]);
            }
            $results = [];
            $inheritedForRound = $filters;
            foreach ($calls as $call) {
                if (!is_array($call) || count($call) !== 2 || !is_string($call['name'] ?? null)
                    || !isset($contracts[$call['name']]) || !is_array($call['arguments'] ?? null)) {
                    throw new AssistantFailure('invalid_tool_call');
                }
                $name = $call['name'];
                $args = $call['arguments'];
                $roundFilters = $inheritedForRound;
                $defaultLimit = $this->tools->discoveryLimit($name);
                if ($defaultLimit !== null) {
                    $args += ['limit' => $defaultLimit];
                }
                if (in_array($name, self::SEARCH_TOOLS, true)) {
                    // Preserve argument ordering for existing callers while replacing or discarding every price proposal.
                    $args = array_replace(array_diff_key($args, array_diff_key(self::PRICE_FIELDS, $prices)), $prices);
                    if (array_intersect_key($args, ['year' => true, 'min_year' => true, 'max_year' => true])
                        && preg_match('/\bregistration year\b|ලියාපදිංචි\s+වසර/iu', $message)
                        && !preg_match('/\bmanufactur(?:e|ed|ing)\b|නිෂ්පාදන/iu', $message)) {
                        throw new AssistantFailure('invalid_tool_call', validationStage: 'inventory_arguments',
                            validationReason: 'unsupported_registration_year_filter');
                    }
                    foreach (array_intersect_key($args, array_diff_key($searchFields, self::PRICE_FIELDS)) as $field => $value) {
                        if (($roundFilters[$field] ?? null) !== $value && !AssistantTurn::supportsFilter($budgetMessage, $field, $value)) {
                            unset($args[$field]);
                        }
                    }
                    if (isset($args['make'], $roundFilters['make']) && is_string($args['make'])
                        && strcasecmp($args['make'], $roundFilters['make']) !== 0) {
                        if (isset($args['model'], $roundFilters['model']) && $args['model'] === $roundFilters['model']
                            && stripos($message, $args['model']) === false) {
                            unset($args['model']);
                        }
                        unset($roundFilters['model']);
                    }
                    if (isset($args['year'])) {
                        unset($roundFilters['min_year'], $roundFilters['max_year']);
                    } elseif (isset($args['min_year']) || isset($args['max_year'])) {
                        unset($roundFilters['year']);
                    }
                } elseif (isset($args['make']) && !AssistantTurn::supportsFilter($message, 'make', $args['make'])) {
                    unset($args['make']);
                }
                if (in_array($name, self::SEARCH_TOOLS, true)) {
                    $args += $roundFilters;
                }
                $keyArgs = $args;
                ksort($keyArgs);
                $key = $name . json_encode($keyArgs, JSON_THROW_ON_ERROR);
                $cached = array_key_exists($key, $turnResults);
                $data = $cached ? $turnResults[$key]['data'] : $this->query($name, $args, $deadline, $prices);
                if ($cached) {
                    $args = $turnResults[$key]['arguments'];
                }
                if (in_array($name, self::SEARCH_TOOLS, true)) {
                    if (!$cached && $data === []) {
                        $corrected = $args;
                        foreach (['make', 'model'] as $field) {
                            $value = $args[$field] ?? null;
                            if (is_string($value) && preg_match('/(?<![a-z0-9])' . preg_quote($value, '/') . '(?![a-z0-9])/i', $message)) {
                                $canonical = $this->tools->correctRepeatedLetter($field, $value,
                                    $field === 'model' ? ($corrected['make'] ?? null) : null);
                                if ($canonical !== null) {
                                    $corrected[$field] = $canonical;
                                }
                            }
                        }
                        if ($corrected !== $args) {
                            $args = $corrected;
                            $data = $this->query($name, $args, $deadline);
                        }
                    }
                    $filters = array_diff_key(array_intersect_key($args, $searchFields), self::PRICE_FIELDS);
                }
                $turnResults[$key] = ['data' => $data, 'arguments' => $args];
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

    private function query(string $name, array $arguments, int $deadline, array $prices = []): mixed
    {
        self::remaining($deadline);
        $result = $this->tools->execute($name, $arguments);
        self::remaining($deadline);
        if (isset($result['error'])) {
            throw new AssistantFailure($result['error']['code'] === 'inventory_unavailable' ? 'inventory_unavailable' : 'invalid_tool_call');
        }
        $data = $result['data'];
        if ($prices !== []) {
            $cards = match ($name) {
                'get_vehicle_details' => [$data],
                'compare_vehicles' => array_column($data['listings'], 'vehicle'),
                default => [],
            };
            foreach ($cards as $card) {
                if ($card === null) {
                    continue;
                }
                $price = LkrPrice::cents($card['price']);
                if ((isset($prices['min_price']) && $price < LkrPrice::cents($prices['min_price']))
                    || (isset($prices['max_price']) && $price > LkrPrice::cents($prices['max_price']))) {
                    throw new AssistantFailure('invalid_tool_call', validationStage: 'inventory_arguments',
                        validationReason: 'listing_outside_customer_budget');
                }
            }
        }
        return $data;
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
