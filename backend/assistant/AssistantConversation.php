<?php
declare(strict_types=1);

require_once __DIR__ . '/AssistantProvider.php';
require_once __DIR__ . '/InventoryTools.php';
require_once __DIR__ . '/AssistantReply.php';
require_once __DIR__ . '/AssistantTurn.php';
require_once __DIR__ . '/AssistantAdvice.php';
require_once __DIR__ . '/AssistantLocalSearch.php';
require_once __DIR__ . '/AssistantNeeds.php';
require_once __DIR__ . '/AssistantNextAction.php';
require_once __DIR__ . '/AssistantSemanticDecision.php';
require_once __DIR__ . '/AssistantVehicleInformation.php';
require_once __DIR__ . '/AssistantPreferenceChange.php';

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
        $shown = $state['shownPrices'] ?? [];
        $previousIds = $state['listingIds'] ?? [];
        $previousSelection = $state['selectedListingId'] ?? null;
        $previousState = $state;
        try {
            $reply = $this->resolve($message, $state, $deadline);
        } catch (AssistantFailure $error) {
            $state = $previousState;
            if (!in_array($error->safeCode, ['provider_timeout', 'provider_unavailable', 'provider_rate_limited',
                'provider_budget_exhausted', 'invalid_provider_response', 'tool_limit'], true)
                || ($error->safeCode === 'invalid_provider_response'
                    && !in_array($error->validationStage, ['discovery_envelope', 'final_envelope'], true))
                || AssistantFuelIntent::assess($message) !== 'uncertain' || AssistantFuelIntent::hasExplicitFilter($message)
                || AssistantTurn::budget($message, null) !== [] || AssistantTurn::localKind($message) !== null) {
                throw $error;
            }
            $language = AssistantTurn::language($message, $state['language'] ?? null) ?? ($state['language'] ?? 'en');
            $this->decision = ['language' => $language, 'kind' => 'guidance', 'action' => 'fuel_guidance_fallback',
                'providerFailure' => $error->safeCode, 'tools' => [], 'resultIds' => [], 'attributes' => []];
            $reply = ['language' => $language, 'vehicles' => [], 'clarificationRequired' => true,
                'message' => AssistantAdvice::copy($language, 'fuel_fallback') . ' ' . AssistantAdvice::generalGuidance($language, 'fuel')
                    . ' ' . AssistantAdvice::copy($language, 'fuel_scope')];
        } catch (Throwable $error) {
            $state = $previousState;
            throw $error;
        }
        if (($state['needs']['budgetApproximate'] ?? false) && in_array($previousSelection, array_column($reply['vehicles'], 'id'), true)) {
            $state['selectedListingId'] = $previousSelection;
        }
        if (isset($state['needs']) && ($this->decision['action'] ?? null) !== 'profile_answer') {
            $state['needs']['language'] = $reply['language'];
            $state['needs']['awaitingClarification'] = $reply['clarificationRequired'];
        }
        unset($state['needs']['constraints'], $state['needs']['statedBudget']);
        $focus = count($reply['vehicles']) === 1 && ($this->decision['attributes'] ?? []) !== []
            && in_array('get_vehicle_details', $this->decision['tools'] ?? [], true)
            && in_array($reply['vehicles'][0]['id'], $previousIds, true);
        if ($focus) {
            $state['selectedListingId'] = $reply['vehicles'][0]['id'];
            $state['listingIds'] = $previousIds;
        }
        $repeat = $reply['repeatAdvice'] ?? false;
        unset($reply['repeatAdvice']);
        if ($focus || $repeat) {
            $unchanged = true;
            foreach ($reply['vehicles'] as $vehicle) {
                $previous = $shown[$vehicle['id']] ?? null;
                $unchanged = $unchanged && ($previous === $vehicle['price'] || ($focus && $previous === null));
            }
            if ($unchanged) {
                $reply['showVehicleCards'] = false;
            }
        }
        if (($reply['showVehicleCards'] ?? true) && $reply['vehicles'] !== []) {
            $state['shownPrices'] = array_slice(array_column($reply['vehicles'], 'price', 'id') + $shown, 0, 25, true);
        } elseif ($shown !== []) {
            $state['shownPrices'] = $shown;
        }
        return $reply;
    }

    private function resolve(string $message, array &$state, int $deadline): array
    {
        $this->decision = null;
        self::remaining($deadline);
        $acceptedState = $state;
        $languageHint = AssistantTurn::language($message, $state['language'] ?? null);
        $recallLanguage = $languageHint ?? $state['language'] ?? 'en';
        $estimateInputs = $state['hypotheticalFuel'] ?? [];
        if (($this->config['localSearch'] ?? false) && AssistantTurn::localKind($message) === null
            && ($earlyReply = AssistantAdvice::monthlyFuelEstimate($message, $recallLanguage, $state['needs'] ?? [], $estimateInputs)
                ?? AssistantAdvice::recall($message, $recallLanguage, $state)) !== null) {
            $state['language'] = $recallLanguage;
            if ($estimateInputs !== []) {
                $state['hypotheticalFuel'] = $estimateInputs;
            }
            $this->decision = ['kind' => 'conversation', 'action' => 'profile_answer', 'language' => $recallLanguage,
                'tools' => [], 'resultIds' => [], 'attributes' => []];
            return ['message' => $earlyReply, 'language' => $recallLanguage, 'vehicles' => [], 'clarificationRequired' => false];
        }
        if (($state['awaitingBudgetUnit'] ?? false) && isset($state['language'])) {
            try {
                LkrPrice::normalize(trim($message, " .!?\t\r\n"));
                $languageHint = $state['language'];
            } catch (InvalidArgumentException) {
                // A full sentence can explicitly switch languages.
            }
        }
        $unitReply = isset($state['pendingBudgetMessage']) ? AssistantTurn::statedUnit($message) : null;
        if ($unitReply !== null) {
            $languageHint ??= $state['language'] ?? null;
        }
        $budgetMessage = $unitReply === null ? $message : $state['pendingBudgetMessage'];
        $priceRemovals = array_fill_keys(AssistantTurn::priceRemovals($message), true);
        $previousUnit = count($priceRemovals) === 2 ? null : ($state['budgetUnit'] ?? null);
        $budget = AssistantTurn::budget($budgetMessage, $unitReply ?? $previousUnit,
            $state['awaitingBudgetUnit'] ?? false);
        $newSearch = AssistantTurn::startsNewSearch($message);
        if ($newSearch) {
            unset($state['makeScopeExpanded']);
        }
        $savedFilters = $newSearch ? [] : ($state['filters'] ?? []);
        $excluded = $newSearch ? [] : ($state['excluded'] ?? []);
        $relative = AssistantAdvice::relativeBudget($message, $savedFilters['max_price'] ?? null, $state['statedMax'] ?? null);
        if ($relative !== null) {
            $budget = $relative;
        }
        $prices = ($budget['bounds'] ?? []) + array_diff_key(array_intersect_key($savedFilters, self::PRICE_FIELDS), $priceRemovals);
        $localKind = AssistantTurn::localKind($message);
        if (($this->config['localSearch'] ?? false) && in_array($localKind, [null, 'unsupported'], true)
            && $budget === [] && AssistantNeeds::ownershipPriorities($message)) {
            $state['needs'] = array_replace($state['needs'] ?? [], AssistantNeeds::extract($message));
            $state['language'] = $recallLanguage;
            $this->decision = ['kind' => 'conversation', 'action' => 'ownership_priorities', 'language' => $recallLanguage,
                'tools' => [], 'resultIds' => [], 'attributes' => []];
            return ['message' => AssistantAdvice::copy($recallLanguage, 'ownership_priorities'),
                'language' => $recallLanguage, 'vehicles' => [], 'clarificationRequired' => false];
        }
        if (($this->config['localSearch'] ?? false) && $localKind === null && $budget === [] && !$newSearch
            && ($change = AssistantPreferenceChange::interpret($message, $savedFilters)) !== null) {
            if (AssistantTurn::requestedLanguage($message) === null && preg_match('/\p{Sinhala}/u', $message)
                && preg_match('/\b(?:preference|colou?r|brand|budget|transmission|hybrid|manual)\b/i', $message)) {
                $languageHint = 'mixed';
            }
            return $this->applyPreferenceChange($change, $languageHint ?? $state['language'] ?? 'en', $state);
        }
        $namedInquiry = ($this->config['localSearch'] ?? false) && $localKind === null && $budget === []
            ? AssistantLocalSearch::namedInquiry($message) : null;
        if ($namedInquiry !== null) {
            return $this->namedInventoryReply($namedInquiry, $languageHint ?? $state['language'] ?? 'en',
                $state, $savedFilters, $excluded, $deadline);
        }
        $updates = AssistantNeeds::extract($message);
        $drivingRouteReply = !$newSearch && ($state['needs']['pendingDrivingRoute'] ?? false)
            && preg_match('/^\s*(?:mostly\s+)?(?:city(?: traffic)?|town(?: traffic)?|highway|both|mixed|dekema|නගරය(?:ේ)?|අධිවේගී(?: මාර්ගය)?|දෙකම)[.!?\s]*$/iu', $message);
        if ($drivingRouteReply) {
            $updates['environment'] = AssistantNeeds::drivingEnvironment($message) ?? 'mixed';
        }
        if (isset($updates['environment'])) {
            unset($state['needs']['pendingDrivingRoute']);
        }
        $pendingFocus = $newSearch ? null : ($state['needs']['pendingFocus'] ?? null);
        unset($state['needs']['pendingFocus']);
        if ($localKind === null && isset(AssistantNeeds::FOCUS_FIELDS[$pendingFocus ?? ''])
            && preg_match('/^\s*(?:no(?: thanks)?|na|naha|epa|නෑ|එපා)[.!?\s]*$/iu', $message)) {
            $language = $state['language'] ?? $languageHint ?? 'en';
            return $this->conversationalReply(['language' => $language, 'action' => 'acknowledge',
                'primaryIntent' => 'preference', 'secondaryIntents' => [], 'needsClarification' => false,
                'needsInventory' => false], $language, $state, $prices, []);
        }
        if ($localKind === null && in_array($pendingFocus, AssistantNeeds::SOFT_FOCUS, true)
            && preg_match('/^\s*(?:yes|yes please|ow|hari|ඔව්|හරි)[.!?\s]*$/iu', $message)) {
            $language = $languageHint ?? ($state['language'] ?? 'en');
            $state['needs'][AssistantNeeds::FOCUS_FIELDS[$pendingFocus]] = true;
            $state['language'] = $language;
            if ($pendingFocus === 'fuel_economy') {
                return $this->fuelAdvice($message, $language, $state, $savedFilters, $excluded, $deadline);
            }
            $topic = match ($pendingFocus) {
                'maintenance_cost' => 'maintenance',
                'first_time_buyer' => 'first_purchase',
                default => null,
            };
            $this->decision = ['language' => $language, 'kind' => $topic === null ? 'conversation' : 'guidance', 'action' => 'confirm_preference',
                'resultIds' => [], 'attributes' => [], 'tools' => []];
            return ['language' => $language, 'vehicles' => [], 'clarificationRequired' => false,
                'message' => $topic === null ? AssistantAdvice::copy($language, 'plan_acknowledge')
                    : AssistantAdvice::generalGuidance($language, $topic)];
        }
        $needs = array_replace($newSearch ? [] : ($state['needs'] ?? []), $updates);
        $previousTopic = $newSearch ? null : ($state['needs']['lastGuidanceTopic'] ?? null);
        $explicitGuidance = AssistantNeeds::explicitGuidance($message, $previousTopic);
        $hasVehicle = !empty($state['listingIds']);
        if (($this->config['localSearch'] ?? false) && in_array($localKind, [null, 'unsupported'], true) && !$newSearch && $budget === []
            && (!($updates['fuelSaving'] ?? false) || preg_match('/[?]\s*$|^\s*(?:is|does|how|what|can)\b/iu', $message))
            && ($hasVehicle || $explicitGuidance === null)
            && ($vehicleTopic = AssistantVehicleInformation::contextualQuestion($message, $hasVehicle)) !== null
            && !($vehicleTopic === 'boot' && preg_match('/\b(?:enough|fit|athida)\b|ප්‍රමාණවත්|ඇතිද/iu', $message))) {
            return $this->vehicleInformationReply($vehicleTopic, $languageHint ?? $state['language'] ?? 'en',
                $state, $savedFilters, $prices, $excluded, $deadline);
        }
        $plan = null;
        if (($this->config['localSearch'] ?? false) && $localKind === null && !$newSearch && !($budget['clarify'] ?? false)) {
            $plan = AssistantFuelIntent::educational($message) ? null
                : AssistantNextAction::choose($message, $updates, $needs, isset($prices['max_price']), !$newSearch && !empty($state['listingIds']));
            if (!empty($budget['bounds']) && in_array($plan, ['acknowledge', 'commute_update'], true)) {
                $plan = 'recommend';
            }
            if ($plan !== null && $plan !== 'recommend') {
                $state['needs'] = $needs;
                $language = ($drivingRouteReply ? ($state['language'] ?? null) : null) ?? $languageHint ?? ($state['language'] ?? 'en');
                $state['language'] = $language;
                return $this->plannedReply($plan, $language, $updates, $state, $savedFilters, $excluded, $deadline);
            }
        }
        $topic = $explicitGuidance ?? (AssistantFuelIntent::educational($message) ? 'fuel' : AssistantNeeds::guidance($message, $updates));
        if ($localKind === null && $topic !== null && empty($budget['bounds']) && !($budget['clarify'] ?? false)) {
            $language = $languageHint ?? ($state['language'] ?? 'en');
            $state['needs'] = array_replace($newSearch ? [] : ($state['needs'] ?? []),
                AssistantFuelIntent::educational($message) ? [] : $updates);
            $state['needs']['lastGuidanceTopic'] = $topic;
            $state['language'] = $language;
            if ($topic === 'fuel' && ($updates['fuelSaving'] ?? false)) {
                return $this->fuelAdvice($message, $language, $state, $savedFilters, $excluded, $deadline);
            }
            $this->decision = ['language' => $language, 'kind' => 'guidance', 'resultIds' => [], 'attributes' => []];
            return ['message' => AssistantAdvice::generalGuidance($language, $topic) . ' ' . AssistantAdvice::profileContext($language, $state['needs']),
                'language' => $language, 'vehicles' => [], 'clarificationRequired' => false];
        }
        if ($localKind === null && !$newSearch && isset($state['lastLifestyleAdvice'])
            && preg_match('/^\s*(?:usually |there are )?([1-9]|1[0-5])\s*(?:people|passengers?|denek|දෙනෙක්)[.!?\s]*$/iu', $message, $party)) {
            $language = $languageHint ?? ($state['language'] ?? 'en');
            $state['passengerRequirement'] = (int) $party[1];
            $state['language'] = $language;
            $this->decision = ['language' => $language, 'kind' => 'handover', 'resultIds' => [], 'attributes' => []];
            return ['message' => sprintf(AssistantAdvice::copy($language, 'seating_handover'), $state['passengerRequirement']),
                'language' => $language, 'vehicles' => [], 'clarificationRequired' => false, 'handover' => true];
        }
        if ($localKind === null && (($budget['clarify'] ?? false)
            || (isset($prices['min_price'], $prices['max_price'])
                && LkrPrice::cents($prices['min_price']) > LkrPrice::cents($prices['max_price'])))) {
            $localKind = 'clarify_budget';
        }
        if ($localKind !== null) {
            $language = $languageHint ?? ($localKind === 'thanks' ? ($state['language'] ?? 'en') : 'en');
            $state['language'] = $language;
            if ($localKind === 'clarify_budget') {
                $state['awaitingBudgetUnit'] = true;
                $state['pendingBudgetMessage'] = $budgetMessage;
                $advice = AssistantAdvice::intent($budgetMessage);
                if (($advice['sort'] ?? null) !== null) {
                    $state['adviceSort'] = $advice['sort'];
                }
            }
            $this->decision = ['language' => $language, 'kind' => $localKind, 'resultIds' => [], 'attributes' => []];
            return AssistantReply::render($language, $localKind, [], $this->config['maxToolResults']);
        }
        $state['needs'] = array_replace($newSearch ? [] : ($state['needs'] ?? []), $updates);
        if (!$newSearch && AssistantNeeds::explanation($message)) {
            return $this->explainRecommendation($message, $languageHint ?? ($state['language'] ?? 'en'),
                $state, array_intersect_key($savedFilters, self::PRICE_FIELDS), $excluded, $deadline);
        }
        if (!$newSearch && $localKind === null && $budget === []
            && preg_match('/^\s*what are (?:the )?(?:disadvantages|drawbacks|downsides) of (?:this|that) (?:car|vehicle)[.!?\s]*$/iuD', $message)) {
            return $this->vehicleInformationReply('tradeoffs', $recallLanguage, $state, $savedFilters, $prices, $excluded, $deadline);
        }
        $advice = AssistantAdvice::lifestyle($budgetMessage) ?? AssistantAdvice::intent($budgetMessage);
        if ($advice === null && ($this->config['localSearch'] ?? false) && $localKind === null && $budget === []
            && isset($prices['max_price'])
            && preg_match('/\b(?:best|top|hondama) (?:options?|cars?|wahana) (?<count>dekak|thunak|[2-5])\b.{0,20}\b(?:kiyanna|pennanna|denna)\b/iu', $message, $shortlist)) {
            $advice = ['kind' => 'recommend', 'use' => 'profile', 'limit' => match ($shortlist['count']) {
                'dekak' => 2, 'thunak' => 3, default => (int) $shortlist['count'],
            }];
        }
        if ($advice === null && ($this->config['localSearch'] ?? false) && isset($prices['max_price'])
            && preg_match('/\b(?:my|mage|all these)\s+requirements\b.{0,42}\b(?:recommend|pennanna)\b|(?:අවශ්‍යතා|requirements).{0,35}නිර්දේශ|^show (?:me )?the most suitable available options[.!?]*$/iu', $message)
            && !AssistantFuelIntent::hasExplicitFilter(preg_replace('/\b(?:my|mage|all these)\s+requirements\b/iu', '', $message))
            && $budget === []) {
            $advice = ['kind' => 'recommend', 'use' => 'profile',
                'primary' => preg_match('/\bwhat (?:would|do) you recommend[.!?\s]*$/iu', $message) === 1];
        }
        if ($advice === null && ($plan === 'recommend' || (!$newSearch && isset($prices['max_price'], $budget['bounds']['max_price'])
            && ($needs['awaitingBudget'] ?? false) && AssistantLocalSearch::match($budgetMessage, $budget) !== null))) {
            $advice = ['kind' => 'recommend', 'use' => 'profile'];
            unset($state['needs']['awaitingBudget']);
        }
        if ($this->config['localSearch'] ?? false) {
            $advice ??= AssistantAdvice::listingQuestion($message);
        }
        if ($relative !== null) {
            $advice = ['kind' => 'recommend', 'newBudget' => true];
        }
        if ($advice === null && !$newSearch && ($state['awaitingAdviceBudget'] ?? false)
            && (AssistantAdvice::budgetPhrase($budgetMessage) || ($budget['standalone'] ?? false))) {
            $advice = ['kind' => 'recommend', 'newBudget' => true];
        }
        if ($advice !== null) {
            if (($advice['kind'] === 'recommend' || $advice['kind'] === 'discover') && isset($prices['max_price'])
                && !isset($advice['use']) && array_diff_key($advice, ['kind' => true, 'sort' => true, 'newBudget' => true]) === []
                && !empty(array_intersect_key($state['needs'], array_flip([
                    'firstTimeBuyer', 'familySize', 'passengers', 'dailyKm', 'monthlyKm', 'fuelSaving', 'maintenance', 'compact',
                ])))) {
                $advice['use'] = 'profile';
            }
            $adviceLanguage = preg_match('/\b(?:kiyanne mokakda|palaweni dekama|karanna puluwanda)\b/i', $message)
                && !preg_match('/\p{Sinhala}/u', $message) ? 'singlish' : $languageHint;
            if (preg_match('/^(?:hybrid කියන්නේ|test drive එකක්)/iu', $message)) {
                $adviceLanguage = 'mixed';
            }
            if (preg_match('/^compare the first two\b/i', $message)) {
                $adviceLanguage = 'en';
            }
            return $this->advise($advice, $advice['language'] ?? $adviceLanguage ?? ($state['language'] ?? 'en'), $state,
                array_diff_key($savedFilters, self::PRICE_FIELDS) + $prices, $budget, $previousUnit, $deadline, $excluded);
        }
        if (($this->config['localSearch'] ?? false) && empty($budget['bounds'])
            && ($opener = AssistantSemanticDecision::basicPurchaseOpener($message, $languageHint)) !== null) {
            return $this->conversationalReply($opener, $languageHint, $state, $prices, $updates);
        }
        $contracts = $this->tools->contracts();
        $searchFields = array_diff_key($contracts['search_vehicles']['inputSchema']['properties'], ['limit' => true, 'sort' => true]);
        $filters = array_diff_key($savedFilters, self::PRICE_FIELDS);
        $statedMax = $budget['statedMax'] ?? (!$newSearch && !isset($budget['bounds']['max_price'])
            && isset($prices['max_price']) && $prices['max_price'] === ($savedFilters['max_price'] ?? null)
            ? ($state['statedMax'] ?? null) : null);
        // Keep only server-owned conversation outcomes, including when reading older sessions.
        $history = array_map(static fn (array $turn): array => array_intersect_key($turn,
            ['outcome' => true, 'intent' => true]), $state['history'] ?? []);
        $hardFilterText = AssistantAdvice::hardFilterText($budgetMessage);
        $localCall = ($this->config['localSearch'] ?? false) ? AssistantLocalSearch::match($budgetMessage, $budget) : null;
        if ($localCall !== null && !$newSearch && isset($state['adviceSort'])) {
            $localCall['arguments'] += ['sort' => $state['adviceSort']];
        }
        $context = [
            'priorTurns' => $history,
            'filters' => $savedFilters,
            'listingIds' => $state['listingIds'] ?? [],
            'selectedListingId' => in_array($state['selectedListingId'] ?? null, $state['listingIds'] ?? [], true)
                ? $state['selectedListingId'] : null,
            'responseLanguage' => $languageHint,
            'verifiedPriceBounds' => $budget['bounds'] ?? [],
            'budgetFollowUp' => $unitReply === null ? null : $budgetMessage,
            'pendingBudget' => ($state['awaitingBudgetUnit'] ?? false) ? 'unit'
                : ((($state['needs']['awaitingBudget'] ?? false) || ($state['awaitingAdviceBudget'] ?? false)) ? 'amount' : null),
            'customerNeeds' => array_diff_key($state['needs'],
                ['recommendedIds' => true, 'constraints' => true, 'statedBudget' => true, 'awaitingBudget' => true]),
            'acceptedPreferences' => ($state['soft'] ?? []) + array_filter(['make' => $state['preferredMake'] ?? null]),
        ];
        $prompt = require __DIR__ . '/system-prompt.php';
        $approved = [];
        $authorizedIds = $state['listingIds'] ?? [];
        $toolRounds = [];
        $turnResults = [];
        $maxRounds = $localCall === null ? ($this->config['maxToolRounds'] ?? self::MAX_ROUNDS - 1) + 1 : 2;
        $maxCalls = $this->config['maxToolCalls'] ?? self::MAX_CALLS;
        $finalizeTools = false;
        for ($round = 0; $round < $maxRounds; $round++) {
            $request = [
                'system' => $prompt, 'message' => $message, 'context' => $context,
                'tools' => array_values($contracts), 'toolRounds' => $toolRounds,
            ];
            $response = $finalizeTools
                ? $this->provider->finalizeTools($request, self::remaining($deadline), $this->config['maxOutputTokens'])
                : ($localCall === null ? $this->provider->complete(
                    $request, self::remaining($deadline), $this->config['maxOutputTokens']) : ($round === 0
                ? ['type' => 'tools', 'calls' => [$localCall]]
                : ['type' => 'final', 'kind' => 'inventory', 'resultIds' => ['call_1'],
                    'language' => $languageHint ?? $state['language'] ?? 'en']));
            if ($finalizeTools && ($response['type'] ?? null) !== 'final') {
                throw AssistantFailure::invalidResponse('tool_finalization', 'expected_final_response');
            }
            self::remaining($deadline);
            try {
                $wire = json_encode($response, JSON_THROW_ON_ERROR, 16);
            } catch (JsonException) {
                throw AssistantFailure::invalidResponse('normalized_response', 'invalid_json');
            }
            if (strlen($wire) > self::MAX_PROVIDER_BYTES) {
                throw AssistantFailure::invalidResponse('normalized_response', 'response_size_limit');
            }
            if (($response['type'] ?? null) === 'conversation') {
                if ($round !== 0 || count($response) !== 2 || !is_array($response['decision'] ?? null)) {
                    throw AssistantFailure::invalidResponse('semantic_decision', 'unexpected_conversation_decision');
                }
                $decision = $response['decision'];
                AssistantSemanticDecision::validate($decision);
                $decisionLanguage = AssistantTurn::requestedLanguage($message) ?? $decision['language'];
                if ($decision['action'] === 'summarize_profile') {
                    $state = $acceptedState;
                    $this->decision = ['kind' => 'conversation', 'action' => 'profile_answer', 'language' => $decisionLanguage,
                        'tools' => [], 'resultIds' => [], 'attributes' => []];
                    return ['message' => AssistantAdvice::profileAnswer($decisionLanguage, $state), 'language' => $decisionLanguage,
                        'vehicles' => [], 'clarificationRequired' => false];
                }
                $decisionFilters = array_diff_key($savedFilters, self::PRICE_FIELDS) + $prices;
                if ($decision['action'] === 'explain_vehicle_attribute') {
                    $reply = $this->vehicleInformationReply($decision['vehicleAttribute'], $decisionLanguage,
                        $state, $decisionFilters, $prices, $excluded, $deadline);
                } elseif ($decision['action'] === 'explain_recommendation' && !$newSearch && empty($budget['bounds'])) {
                    $reply = $this->explainRecommendation($message, $decisionLanguage, $state, $prices, $excluded, $deadline);
                } elseif ($decision['action'] === 'ask_budget' && isset($prices['max_price'])
                    && (isset($updates['monthlyKm']) || isset($updates['weeklyKm']) || isset($updates['dailyKm']))) {
                    $state['language'] = $decisionLanguage;
                    $reply = $this->plannedReply('travel_update', $decisionLanguage, $updates, $state, $decisionFilters, $excluded, $deadline);
                } elseif ($decision['action'] === 'contact_sales') {
                    $state['language'] = $decisionLanguage;
                    $reply = $this->plannedReply($decision['primaryIntent'] === 'negotiation' ? 'negotiation' : 'arrangement',
                        $decisionLanguage, [], $state, $savedFilters, $excluded, $deadline);
                } elseif ($decision['action'] === 'explain_recommendation') {
                    $reply = AssistantReply::render($decisionLanguage, 'clarify_vehicle', [], $this->config['maxToolResults']);
                } else {
                    $reply = $this->conversationalReply($decision, $decisionLanguage, $state, $prices, $updates);
                }
                if (!empty($budget['bounds']) && !in_array($decision['action'],
                    ['contact_sales', 'explain_vehicle_attribute', 'explain_recommendation'], true)) {
                    $state['filters'] = array_diff_key($savedFilters, self::PRICE_FIELDS) + $prices;
                    $state['statedMax'] = $statedMax;
                    $state['budgetUnit'] = $budget['unit'] ?? $previousUnit;
                    $this->clearBudgetClarification($state);
                }
                return $reply;
            }
            if (($response['type'] ?? null) === 'final') {
                [$language, $kind, $ids, $attributes] = $this->validateFinal($response, $approved);
                $language = $languageHint ?? ($state['language'] ?? $language);
                if ($kind === 'handover') {
                    $state['language'] = $language;
                    return $this->plannedReply('arrangement', $language, [], $state, $savedFilters, $excluded, $deadline);
                }
                $fresh = [];
                $nextFilters = array_diff_key($savedFilters, self::PRICE_FIELDS) + $prices;
                $listingIds = $state['listingIds'] ?? [];
                $replacesListings = false;
                foreach ($ids as $id) {
                    [$name, $arguments, $verifiedData] = $approved[$id];
                    $data = $finalizeTools ? $verifiedData : $this->query($name, $arguments, $deadline, $prices, $excluded);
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
                $output = $kind === 'guidance' ? [
                    'message' => AssistantAdvice::generalGuidance($language, $response['guidanceTopic']),
                    'language' => $language, 'vehicles' => [], 'clarificationRequired' => false,
                ] : AssistantReply::render($language, $kind, $fresh, $this->config['maxToolResults'], $attributes, $includePrice);
                if (isset($response['preferenceFocus'])) {
                    $state['needs']['pendingFocus'] = $response['preferenceFocus'];
                    $output['message'] = AssistantAdvice::confirmation($language, $response['preferenceFocus']);
                }
                if ($kind === 'guidance') {
                    $state['needs']['lastGuidanceTopic'] = $response['guidanceTopic'];
                }
                if ($kind === 'inventory' && $output['vehicles'] !== [] && $attributes === []
                    && preg_match('/\brecommend\b|නිර්දේශ/iu', $message)
                    && preg_match('/\b(?:family|office|commut(?:e|ing)|trips?|luggage|seating|maintenance|fuel economy)\b|පවුල|කාර්යාල|ආසන|ගමන්/iu', $message)
                    && array_intersect(self::SEARCH_TOOLS, array_column($fresh, 0)) !== []) {
                    $use = $language === 'en' ? 'practical' : 'general';
                    [$intro, $question] = AssistantAdvice::lifestyleCopy($language, false, $use);
                    $output['message'] = $intro . "\n" . $this->lifestyleFacts($language, $output['vehicles'], $statedMax) . "\n" . $question;
                    $output['clarificationRequired'] = true;
                }
                $history[] = ['outcome' => $kind];
                $history = array_slice($history, -$this->config['maxConversationTurns']);
                while (strlen(json_encode($history, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 12000) {
                    array_shift($history);
                }
                $updatedListingIds = $replacesListings && $output['vehicles'] !== [] ? array_column($output['vehicles'], 'id')
                    : array_slice($listingIds, 0, $this->config['maxToolResults']);
                $state = array_replace($newSearch ? [] : $state, [
                    'needs' => $state['needs'],
                    'history' => $history, 'filters' => $nextFilters,
                    'listingIds' => $updatedListingIds,
                    'language' => $language,
                    'budgetUnit' => $budget['unit'] ?? $previousUnit,
                    'awaitingBudgetUnit' => $kind === 'clarify_budget' || (!$newSearch && empty($budget['bounds'])
                        && ($state['awaitingBudgetUnit'] ?? false)),
                    'adviceSort' => $newSearch ? null : ($state['adviceSort'] ?? null),
                    'vehicleUse' => $newSearch ? null : ($state['vehicleUse'] ?? null),
                    'preferredMake' => $newSearch ? null : ($state['preferredMake'] ?? null),
                    'soft' => $newSearch ? [] : ($state['soft'] ?? []),
                    'excluded' => $excluded,
                    'statedMax' => $statedMax,
                ]);
                if (($replacesListings && $output['vehicles'] !== []) || !in_array($state['selectedListingId'] ?? null, $updatedListingIds, true)) {
                    unset($state['selectedListingId']);
                }
                if (!empty($budget['bounds'])) {
                    unset($state['awaitingAdviceBudget'], $state['needs']['awaitingBudget']);
                }
                if ($kind === 'clarify_budget') {
                    $state['pendingBudgetMessage'] = $budgetMessage;
                } elseif (!empty($budget['bounds'])) {
                    unset($state['pendingBudgetMessage']);
                }
                $this->decision = ['language' => $language, 'kind' => $kind, 'resultIds' => $ids, 'attributes' => $attributes,
                    'tools' => array_column($approved, 0)];
                return $this->recordApproximateBudget($output, $budget, $state, $kind);
            }
            $calls = $response['calls'] ?? null;
            if (($response['type'] ?? null) !== 'tools' || array_diff_key($response, ['type' => true, 'calls' => true, 'dropFilters' => true])
                || !is_array($calls) || !array_is_list($calls) || $calls === []) {
                throw AssistantFailure::invalidResponse('normalized_response', 'invalid_tool_batch');
            }
            if ($round === $maxRounds - 1 || count($approved) + count($calls) > $maxCalls) {
                throw new AssistantFailure('tool_limit', validationStage: 'tool_orchestration',
                    validationReason: $round === $maxRounds - 1 ? 'round_limit' : 'call_limit');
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
            $progress = false;
            $inheritedForRound = $filters;
            $approvedBeforeRound = $approved;
            foreach ($calls as $call) {
                if (!is_array($call) || count($call) !== 2 || !is_string($call['name'] ?? null)
                    || !isset($contracts[$call['name']]) || !is_array($call['arguments'] ?? null)) {
                    throw new AssistantFailure('invalid_tool_call');
                }
                $name = $call['name'];
                $args = $call['arguments'];
                $listingArguments = match ($name) {
                    'get_vehicle_details', 'get_vehicle_availability' => [$args['id'] ?? null],
                    'compare_vehicles' => $args['ids'] ?? [],
                    default => [],
                };
                if (!is_array($listingArguments)) {
                    throw new AssistantFailure('invalid_tool_call');
                }
                foreach ($listingArguments as $listingId) {
                    if (!is_int($listingId) || (!in_array($listingId, $authorizedIds, true)
                        && !AssistantTurn::mentionsListing($message, $listingId))) {
                        throw new AssistantFailure('invalid_tool_call', validationStage: 'inventory_arguments',
                            validationReason: 'listing_not_requested');
                    }
                }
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
                        if (($roundFilters[$field] ?? null) !== $value && !AssistantTurn::supportsFilter($hardFilterText, $field, $value)) {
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
                try {
                    $key = $this->tools->effectiveKey($name, $args);
                } catch (InvalidArgumentException) {
                    throw new AssistantFailure('invalid_tool_call');
                }
                $cached = array_key_exists($key, $turnResults);
                $progress = $progress || !$cached;
                $data = $cached ? $turnResults[$key]['data'] : $this->query($name, $args, $deadline, $prices, $excluded);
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
                            $data = $this->query($name, $args, $deadline, excluded: $excluded);
                        }
                    }
                    $filters = array_diff_key(array_intersect_key($args, $searchFields), self::PRICE_FIELDS);
                    $authorizedIds = [...$authorizedIds, ...array_column($data, 'id')];
                }
                $turnResults[$key] = ['data' => $data, 'arguments' => $args];
                $id = 'call_' . (count($approved) + 1);
                $approved[$id] = [$name, $args, $data];
                $results[] = ['id' => $id, 'name' => $name, 'arguments' => $args, 'data' => $data,
                    'generatedArguments' => $call['arguments']];
            }
            if (!$progress) {
                if ($this->provider instanceof AssistantToolFinalizer) {
                    $approved = $approvedBeforeRound;
                    $finalizeTools = true;
                    continue;
                }
                throw new AssistantFailure('tool_limit', validationStage: 'tool_orchestration',
                    validationReason: 'repeated_effective_arguments');
            }
            $toolRounds[] = $results;
            if (strlen(json_encode($toolRounds, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > self::MAX_TOOL_BYTES) {
                throw new AssistantFailure('tool_limit');
            }
        }
        throw new AssistantFailure('tool_limit');
    }

    private function namedInventoryReply(array $inquiry, string $language, array &$state, array $savedFilters,
        array $excluded, int $deadline): array
    {
        $state['language'] = $language;
        $named = $inquiry['filters'];
        $kind = $inquiry['kind'];
        $reply = ['language' => $language, 'vehicles' => [], 'clarificationRequired' => false];
        $this->decision = ['kind' => 'conversation', 'action' => $kind, 'language' => $language,
            'tools' => [], 'resultIds' => [], 'attributes' => []];
        if ($kind === 'reference') {
            $ids = $state['listingIds'] ?? [];
            $selected = $state['selectedListingId'] ?? null;
            if (in_array($selected, $ids, true)) {
                $ids = [$selected];
            }
            $matches = [];
            foreach ($ids as $id) {
                try {
                    $car = $this->query('get_vehicle_details', ['id' => $id], $deadline,
                        array_intersect_key($savedFilters, self::PRICE_FIELDS), $excluded);
                } catch (AssistantFailure $failure) {
                    if (!in_array($failure->validationReason, ['listing_outside_customer_budget', 'listing_conflicts_with_exclusion'], true)) {
                        throw $failure;
                    }
                    continue;
                }
                if ($car !== null && strcasecmp((string) $car['model'], $named['model']) === 0
                    && self::matchesSavedFilters($car, $savedFilters)) {
                    $matches[] = $car;
                }
            }
            $this->decision['tools'] = $ids === [] ? [] : ['get_vehicle_details'];
            if (count($matches) === 1) {
                $state['selectedListingId'] = $matches[0]['id'];
                $reply['message'] = $inquiry['statusOnly']
                    ? sprintf(AssistantAdvice::copy($language, 'named_available'), self::vehicleName($matches[0]))
                    : AssistantReply::summarySentence($language, $matches[0]);
            } elseif (count($matches) > 1) {
                $reply['message'] = sprintf(AssistantAdvice::copy($language, 'named_multiple'), $named['model']);
                $reply['clarificationRequired'] = true;
            } else {
                $reply['message'] = sprintf(AssistantAdvice::copy($language, 'named_unverified'), $named['model']);
            }
            return $reply;
        }
        if ($kind === 'alternative' && isset($savedFilters['make'])
            && strcasecmp($named['make'], $savedFilters['make']) !== 0) {
            $reply['message'] = sprintf(AssistantAdvice::copy($language, 'alternative_conflict'), $savedFilters['make'], $named['make']);
            $reply['clarificationRequired'] = true;
            return $reply;
        }
        $scopedSearch = in_array($kind, ['alternative', 'explore'], true);
        if ($kind === 'explore' && isset($savedFilters['make']) && strcasecmp($named['make'], $savedFilters['make']) !== 0) {
            unset($savedFilters['model']);
        }
        $args = $scopedSearch ? $named + $savedFilters : $named;
        $rows = $this->query('search_vehicles', $args + ['limit' => $this->config['maxToolResults']], $deadline,
            excluded: $scopedSearch ? $excluded : []);
        $this->decision['tools'] = ['search_vehicles'];
        if ($kind === 'availability') {
            $label = implode(' ', $named);
            $reply['message'] = sprintf(AssistantAdvice::copy($language, match (true) {
                $rows === [] => 'named_unverified',
                count($rows) === 1 => 'named_available',
                default => 'named_multiple',
            }), $label);
            $reply['clarificationRequired'] = count($rows) > 1;
        } elseif ($rows === []) {
            $reply['message'] = sprintf(AssistantAdvice::copy($language, 'alternative_empty'), $named['make']);
        } else {
            if ($kind !== 'explore') {
                $state['listingIds'] = array_column($rows, 'id');
                unset($state['selectedListingId']);
            }
            return AssistantReply::render($language, 'inventory', [['search_vehicles', $rows]], $this->config['maxToolResults']);
        }
        return $reply;
    }

    private function applyPreferenceChange(array $change, string $language, array &$state): array
    {
        [$field, $operation, $value] = $change;
        $mandatory = $state['filters'][$field] ?? null;
        $preferred = $field === 'make' ? ($state['preferredMake'] ?? null) : ($state['soft'][$field] ?? null);
        $exclusions = $state['excluded'][$field] ?? [];
        $otherExclusions = array_values(array_filter($exclusions, fn ($existing) => !AssistantPreferenceChange::same($existing, $value)));
        if (($operation === 'exclude' && $otherExclusions === $exclusions && count($exclusions) >= 3)
            || (in_array($operation, ['require', 'prefer'], true) && $otherExclusions !== $exclusions)) {
            return ['message' => AssistantAdvice::copy($language, 'unsupported_exclusion'),
                'language' => $language, 'vehicles' => [], 'clarificationRequired' => true];
        }
        if (in_array($operation, ['clear', 'unrestrict'], true) || ($operation === 'relax' && AssistantPreferenceChange::same($mandatory, $value))
            || ($operation === 'prefer' && AssistantPreferenceChange::same($mandatory, $value))
            || ($operation === 'accept' && array_filter($value, fn ($option) => AssistantPreferenceChange::same($mandatory, $option)))
            || ($operation === 'exclude' && AssistantPreferenceChange::same($mandatory, $value))) {
            unset($state['filters'][$field]);
            if ($field === 'make' && $mandatory !== null && in_array($operation, ['clear', 'unrestrict', 'relax'], true)) {
                $state['makeScopeExpanded'] = true;
            }
        }
        if (in_array($operation, ['clear', 'unrestrict'], true) && $field === 'year') {
            unset($state['filters']['min_year'], $state['filters']['max_year']);
        }
        if ($operation === 'prefer' || in_array($operation, ['clear', 'forget', 'require'], true)
            || ($operation === 'exclude' && AssistantPreferenceChange::same($preferred, $value))) {
            if ($field === 'make') {
                unset($state['preferredMake']);
                if ($operation === 'prefer') {
                    $state['preferredMake'] = $value;
                }
            } else {
                unset($state['soft'][$field]);
                if ($operation === 'prefer') {
                    $state['soft'][$field] = $value;
                }
            }
        }
        if ($operation === 'require') {
            $state['filters'][$field] = $value;
            if ($field === 'make') {
                unset($state['makeScopeExpanded']);
            }
        } elseif ($operation === 'exclude' && $otherExclusions === $exclusions) {
            $state['excluded'][$field] = [...$exclusions, $value];
        } elseif ($operation === 'allow') {
            if ($otherExclusions === []) {
                unset($state['excluded'][$field]);
            } else {
                $state['excluded'][$field] = $otherExclusions;
            }
        }
        if (isset($change[3])) {
            $state['acceptedOptions'][$field] = $change[3];
        } elseif ($operation === 'accept') {
            $state['acceptedOptions'][$field] = $value;
        } elseif (in_array($operation, ['clear', 'forget', 'require', 'prefer'], true)) {
            unset($state['acceptedOptions'][$field]);
        }
        $state['language'] = $language;
        $this->decision = ['kind' => 'conversation', 'action' => 'preference_' . $operation, 'language' => $language,
            'tools' => [], 'resultIds' => [], 'attributes' => []];
        return ['message' => sprintf(AssistantAdvice::copy($language, 'preference_' . $operation),
            is_array($value) ? implode(' / ', $value) : ($value ?? '')), 'language' => $language,
            'vehicles' => [], 'clarificationRequired' => $operation === 'budget_flex'];
    }

    private function vehicleInformationReply(string $topic, string $language, array &$state, array $filters,
        array $prices, array $excluded, int $deadline): array
    {
        $state['language'] = $language;
        $ids = $state['listingIds'] ?? [];
        $selected = $state['selectedListingId'] ?? null;
        $id = in_array($selected, $ids, true) ? $selected : (count($ids) === 1 ? $ids[0] : null);
        $car = null;
        if ($id !== null) {
            try {
                $car = $this->query('get_vehicle_details', ['id' => $id], $deadline, $prices, $excluded);
            } catch (AssistantFailure $failure) {
                if (!in_array($failure->validationReason, ['listing_outside_customer_budget', 'listing_conflicts_with_exclusion'], true)) {
                    throw $failure;
                }
            }
        }
        $this->decision = ['kind' => 'vehicle_information', 'action' => $topic, 'language' => $language,
            'tools' => $id === null ? [] : ['get_vehicle_details'], 'resultIds' => [], 'attributes' => []];
        if ($car === null || !self::matchesSavedFilters($car, $filters)) {
            $reply = AssistantReply::render($language, 'clarify_vehicle', [], $this->config['maxToolResults']);
            $guidance = match ($topic) {
                'fuel' => AssistantAdvice::copy($language, 'fuel_unverified_reference'),
                'battery' => AssistantAdvice::generalGuidance($language, 'battery_check'),
                default => null,
            };
            if ($guidance !== null) {
                $reply['message'] = $guidance . ' ' . $reply['message'];
            }
            return $reply;
        }
        $name = trim(preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', self::vehicleName($car)));
        return ['message' => AssistantVehicleInformation::explanation($topic, $language, $name, $state['needs']['environment'] ?? null),
            'language' => $language, 'vehicles' => [], 'clarificationRequired' => false];
    }

    private function conversationalReply(array $decision, ?string $hint, array &$state, array $prices, array $updates): array
    {
        AssistantSemanticDecision::validate($decision);
        $language = $hint ?? $decision['language'];
        $action = $decision['action'];
        if ($action === 'ask_budget' && isset($prices['max_price'])) {
            $action = 'ask_preferences';
        }
        $state['language'] = $language;
        $reply = ['language' => $language, 'vehicles' => [], 'clarificationRequired' => false];
        switch ($action) {
            case 'ask_budget':
                $state['needs']['awaitingBudget'] = true;
                $state['awaitingAdviceBudget'] = true;
                $reply['message'] = trim(AssistantAdvice::profileContext($language, $updates) . ' '
                    . AssistantAdvice::copy($language, 'purchase_budget'));
                $reply['clarificationRequired'] = true;
                break;
            case 'ask_preferences':
                $reply = AssistantReply::render($language, 'clarify_preferences', [], $this->config['maxToolResults']);
                if ($decision['primaryIntent'] === 'purchase') {
                    $reply['message'] = AssistantAdvice::copy($language, 'purchase_preferences');
                }
                if (isset($decision['preferenceFocus'])) {
                    $field = AssistantNeeds::FOCUS_FIELDS[$decision['preferenceFocus']];
                    if ($state['needs'][$field] ?? false) {
                        $reply['message'] = AssistantAdvice::copy($language, 'plan_acknowledge');
                        $reply['clarificationRequired'] = false;
                        break;
                    }
                    $state['needs']['pendingFocus'] = $decision['preferenceFocus'];
                    $reply['message'] = AssistantAdvice::confirmation($language, $decision['preferenceFocus']);
                } elseif (($decision['clarificationPurpose'] ?? null) === 'driving_route') {
                    if (isset($state['needs']['environment'])) {
                        $reply['message'] = AssistantAdvice::copy($language, 'plan_acknowledge');
                        $reply['clarificationRequired'] = false;
                    } else {
                        $state['needs']['pendingDrivingRoute'] = true;
                        $reply['message'] = AssistantAdvice::copy($language, 'ask_driving_route');
                    }
                }
                break;
            case 'give_guidance':
                $state['needs']['lastGuidanceTopic'] = $decision['guidanceTopic'];
                $reply['message'] = AssistantAdvice::generalGuidance($language, $decision['guidanceTopic']);
                break;
            case 'contact_sales':
                $reply['message'] = AssistantAdvice::copy($language, 'plan_arrangement');
                $reply['handover'] = true;
                break;
            case 'greet':
                $reply = AssistantReply::render($language, 'greeting', [], $this->config['maxToolResults']);
                break;
            case 'offer_inventory':
                $reply['message'] = AssistantAdvice::copy($language, 'offer_inventory');
                $reply['clarificationRequired'] = true;
                break;
            case 'explain_limit':
                $reply = AssistantReply::render($language, 'unsupported', [], $this->config['maxToolResults']);
                break;
            case 'refuse_private':
                $reply = AssistantReply::render($language, 'private', [], $this->config['maxToolResults']);
                break;
            case 'acknowledge':
                $reply['message'] = AssistantAdvice::copy($language, 'plan_acknowledge');
                break;
        }
        if ($action !== 'greet' && in_array('greeting', $decision['secondaryIntents'], true)) {
            $hello = ['en' => 'Hi!', 'si' => 'ආයුබෝවන්!', 'singlish' => 'Hi!', 'mixed' => 'ආයුබෝවන්!'];
            $reply['message'] = $hello[$language] . ' ' . $reply['message'];
        }
        $state['history'] = array_slice([...($state['history'] ?? []),
            ['outcome' => $action, 'intent' => $decision['primaryIntent']]], -$this->config['maxConversationTurns']);
        $this->decision = ['kind' => 'conversation', 'language' => $language, 'action' => $action,
            'primaryIntent' => $decision['primaryIntent'], 'secondaryIntents' => $decision['secondaryIntents'],
            'tools' => [], 'resultIds' => [], 'attributes' => []];
        return $reply;
    }

    private function advise(array $advice, string $language, array &$state, array $filters, array $budget,
        ?string $previousUnit, int $deadline, array $excluded): array
    {
        $kind = $advice['kind'];
        $limit = $this->config['maxToolResults'];
        $results = [];
        $sort = null;
        $preferredMake = $advice['preferredMake'] ?? $state['preferredMake'] ?? null;
        $soft = array_filter(array_replace($state['soft'] ?? [], $advice['soft'] ?? []), static fn ($value) => $value !== null);
        foreach ($advice['exclude'] ?? [] as $field => $value) {
            $excluded[$field] = array_values(array_unique([...($excluded[$field] ?? []), $value]));
            if (count($excluded[$field]) > 3) {
                $kind = 'unsupported_exclusion';
            }
        }
        foreach ($advice['allow'] ?? [] as $field => $value) {
            $excluded[$field] = array_values(array_diff($excluded[$field] ?? [], [$value]));
        }
        if (isset($advice['minYear'])) {
            $excluded['before_year'] = max($excluded['before_year'] ?? 1886, $advice['minYear']);
        }
        if ($kind === 'discover') {
            $state['vehicleUse'] = $advice['use'];
            if ($advice['use'] === 'first_vehicle') {
                $state['needs']['firstTimeBuyer'] = true;
            }
            if (isset($filters['max_price'])) {
                $kind = 'recommend';
            }
        }
        if ($kind === 'recommend') {
            $sort = $advice['sort'] ?? $state['adviceSort'] ?? 'price_asc';
            $state['adviceSort'] = $sort;
            $state['preferredMake'] = $preferredMake;
            if (($advice['newBudget'] ?? false) && !isset($budget['bounds']['max_price'])) {
                $kind = 'clarify_budget';
            } elseif ($filters === [] && !($advice['browse'] ?? false)) {
                $kind = 'discover';
            } else {
                $kind = 'inventory';
                $preferences = $soft + ($preferredMake === null ? [] : ['make' => $preferredMake])
                    + ($state['acceptedOptions'] ?? []);
                $search = $filters + ['sort' => $sort];
                if (isset($advice['limit'])) {
                    $search['limit'] = min($limit, $advice['limit']);
                }
                $results[] = ['search_vehicles', $this->query('search_vehicles',
                    $search, $deadline, excluded: $excluded, preferences: $preferences)];
            }
        } elseif ($kind === 'alternatives') {
            $kind = 'inventory';
            $ids = $state['listingIds'] ?? [];
            $selected = $state['selectedListingId'] ?? (count($ids) === 1 ? $ids[0] : null);
            $compare = $advice['compare'] ?? false;
            $otherMakes = $advice['otherMakes'] ?? false;
            if (($compare || $otherMakes) && $selected === null) {
                $kind = 'clarify_vehicle';
            } else {
                if ($otherMakes) {
                    $current = $this->query('get_vehicle_details', ['id' => $selected], $deadline);
                    if ($current === null || empty($current['make'])) {
                        return AssistantReply::render($language, 'clarify_vehicle', [], $limit);
                    }
                    unset($filters['make'], $filters['model']);
                    $excluded['make'] = array_values(array_unique([...($excluded['make'] ?? []), $current['make']]));
                    if (count($excluded['make']) > 3) {
                        return ['message' => AssistantAdvice::copy($language, 'unsupported_exclusion'),
                            'language' => $language, 'vehicles' => [], 'clarificationRequired' => true];
                    }
                }
                $rows = $this->query('search_vehicles', $filters + ['sort' => $state['adviceSort'] ?? 'featured'],
                    $deadline, excluded: $excluded);
                $selectedEligible = in_array($selected, array_column($rows, 'id'), true);
                $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['id'] !== $selected));
                if ($compare && $selectedEligible && $rows !== []) {
                    $results[] = ['compare_vehicles', $this->query('compare_vehicles', ['ids' => [$selected, $rows[0]['id']]],
                        $deadline, array_intersect_key($filters, self::PRICE_FIELDS), $excluded)];
                } else {
                    $results[] = ['search_vehicles', $compare ? [] : $rows];
                }
            }
        } elseif ($kind === 'reference') {
            $listingIds = $state['listingIds'] ?? [];
            $selected = $state['selectedListingId'] ?? null;
            if (isset($advice['attributes']) && ($advice['singleOnly'] ?? false) && in_array($selected, $listingIds, true)) {
                $listingIds = [$selected];
            }
            $ids = [];
            foreach ($advice['positions'] as $position) {
                if (isset($listingIds[$position])) {
                    $ids[] = $listingIds[$position];
                }
            }
            $unique = !($advice['singleOnly'] ?? false) || count($listingIds) === 1;
            $kind = $unique && count($ids) === count($advice['positions']) ? 'inventory' : 'clarify_vehicle';
            if ($kind === 'inventory') {
                $availability = ($advice['attributes'] ?? []) === ['availability'];
                [$tool, $args] = count($ids) === 1
                    ? [$availability ? 'get_vehicle_availability' : 'get_vehicle_details', ['id' => $ids[0]]]
                    : ['compare_vehicles', ['ids' => $ids]];
                $data = $this->query($tool, $args, $deadline, array_intersect_key($filters, self::PRICE_FIELDS), $excluded);
                if ($availability && $data['status'] !== 'available') {
                    $state['listingIds'] = array_values(array_diff($state['listingIds'] ?? [], $ids));
                    unset($state['selectedListingId']);
                }
                $results[] = [$tool, $data];
            }
        }
        $reply = in_array($kind, ['discover', 'guidance', 'handover', 'unsupported_exclusion'], true)
            ? ['message' => AssistantAdvice::copy($language, $kind), 'language' => $language, 'vehicles' => [],
                'clarificationRequired' => in_array($kind, ['discover', 'unsupported_exclusion'], true)]
            : AssistantReply::render($language, $kind, $results, $limit, $advice['attributes'] ?? [], !isset($advice['attributes']));
        if ($advice['kind'] === 'reference' && count($reply['vehicles']) === 1) {
            $state['selectedListingId'] = $reply['vehicles'][0]['id'];
            if (isset($advice['use'])) {
                [$intro, $question] = AssistantAdvice::lifestyleCopy($language, false, $advice['use']);
                $reply['message'] = $intro . "\n" . $this->lifestyleFacts($language, $reply['vehicles'], $state['statedMax'] ?? null) . "\n" . $question;
                $reply['clarificationRequired'] = true;
            }
        }
        if ($advice['kind'] === 'alternatives' && $kind === 'inventory') {
            if ($reply['vehicles'] === []) {
                $reply['message'] = AssistantAdvice::copy($language, 'no_alternatives');
            }
            if ($advice['otherMakes'] ?? false) {
                $state['listingIds'] = array_slice(array_values(array_unique([...($state['listingIds'] ?? []),
                    ...array_column($reply['vehicles'], 'id')])), 0, 25);
            } elseif ($reply['vehicles'] !== []) {
                $state['listingIds'] = array_column($reply['vehicles'], 'id');
                unset($state['selectedListingId']);
            }
        }
        if ($kind === 'inventory' && $sort !== null) {
            if (isset($advice['soft']['transmission'])) {
                $reply['message'] = AssistantAdvice::copy($language, 'transmission_preference_saved') . "\n" . $reply['message'];
            }
            $statedMax = $budget['statedMax'] ?? (!isset($budget['bounds']['max_price'])
                && ($state['filters']['max_price'] ?? null) === ($filters['max_price'] ?? null) ? ($state['statedMax'] ?? null) : null);
            $reply['recommendations'] = [];
            foreach ($reply['vehicles'] as $car) {
                $field = match ($sort) { 'year_desc' => 'year', 'mileage_asc' => 'mileage', default => 'price' };
                $reasons = [];
                if ($preferredMake !== null && strcasecmp($car['make'] ?? '', $preferredMake) === 0) {
                    $reasons[] = AssistantAdvice::copy($language, 'make') . ' · ' . $car['make'];
                }
                foreach ($soft as $softField => $value) {
                    $avoid = str_starts_with($softField, 'avoid_');
                    $actual = $car[$avoid ? substr($softField, 6) : $softField] ?? null;
                    if ($actual !== null && (strcasecmp($actual, $value) === 0) !== $avoid) {
                        $reasons[] = AssistantAdvice::copy($language, 'preference') . ' · ' . $actual;
                    }
                }
                if ($car[$field] !== null) {
                    $reasons[] = AssistantAdvice::copy($language, $sort) . ' · ' . match ($field) {
                        'price' => 'LKR ' . LkrPrice::display($car[$field]),
                        'mileage' => number_format($car[$field]) . ' km',
                        default => (string) $car[$field],
                    };
                }
                if ($statedMax !== null) {
                    $difference = LkrPrice::cents($statedMax) - LkrPrice::cents($car['price']);
                    $reasons[] = $difference > 0 ? sprintf(AssistantAdvice::copy($language, 'headroom'), LkrPrice::display(LkrPrice::format($difference)))
                        : AssistantAdvice::copy($language, 'at_max');
                }
                if ($reasons !== []) {
                    $reply['recommendations'][] = ['id' => $car['id'], 'reasons' => $reasons];
                }
            }
            if ($reply['vehicles'] === []) {
                $reply['message'] .= ' ' . AssistantAdvice::copy($language, 'empty');
            }
            if (isset($advice['use']) && $advice['kind'] === 'recommend' && $reply['vehicles'] !== []) {
                $key = json_encode([$advice['use'], $filters, $excluded, array_column($reply['vehicles'], 'price', 'id'),
                    array_intersect_key($state['needs'] ?? [], array_fill_keys(['familySize', 'passengers', 'dailyKm',
                        'monthlyKm', 'fuelSaving', 'maintenance', 'firstTimeBuyer', 'compact', 'childSeat', 'luggage', 'environment'], true))], JSON_THROW_ON_ERROR);
                $repeat = ($state['lastLifestyleAdvice'] ?? null) === $key;
                [$intro, $question] = AssistantAdvice::lifestyleCopy($language, $repeat, $advice['use']);
                $context = AssistantAdvice::profileContext($language, $state['needs'] ?? []);
                if ((isset($state['needs']['familySize']) || isset($state['needs']['passengers']))
                    && !($state['needs']['luggage'] ?? false) && $advice['use'] === 'profile') {
                    $question = AssistantAdvice::copy($language, 'known_family_question');
                } elseif (isset($state['needs']['environment']) && $advice['use'] === 'profile') {
                    $question = AssistantAdvice::copy($language, 'suitability_caveat');
                    $reply['handover'] = true;
                }
                $budgetOnly = ($budget['standalone'] ?? false) || ($budget['relative'] ?? false);
                $reply['message'] = $intro . ($context === '' ? '' : ' ' . $context) . "\n"
                    . ($repeat ? '' : $this->lifestyleFacts($language, $reply['vehicles'], $statedMax) . "\n")
                    . ($budgetOnly ? AssistantAdvice::copy($language, 'suitability_caveat') : $question);
                $reply['repeatAdvice'] = $repeat;
                $reply['clarificationRequired'] = !$budgetOnly;
                $state['lastLifestyleAdvice'] = $key;
                $state['needs']['recommendedIds'] = array_column($reply['vehicles'], 'id');
            }
            $state['filters'] = $filters;
            $state['soft'] = $soft;
            $state['excluded'] = array_filter($excluded);
            $state['statedMax'] = $statedMax;
            $state['listingIds'] = array_column($reply['vehicles'], 'id');
            $expandedMake = ($state['makeScopeExpanded'] ?? false) && !isset($filters['make']);
            unset($state['makeScopeExpanded']);
            if ($expandedMake && count($reply['vehicles']) === 1 && min($limit, $advice['limit'] ?? $limit) > 1) {
                $car = $reply['vehicles'][0];
                $reply['message'] = sprintf(AssistantAdvice::copy($language, 'expanded_make_single'),
                    $car['make'] . ' ' . $car['model']);
                $reply['clarificationRequired'] = false;
                if (($state['shownPrices'][$car['id']] ?? null) === $car['price']) {
                    $reply['showVehicleCards'] = false;
                }
                if (($state['selectedListingId'] ?? null) !== $car['id']) {
                    unset($state['selectedListingId']);
                }
            } elseif (($advice['primary'] ?? false) && $reply['vehicles'] !== []) {
                $car = $reply['vehicles'][0];
                $state['selectedListingId'] = $car['id'];
                $reply['message'] = sprintf(AssistantAdvice::copy($language, 'primary_shortlist'), self::vehicleName($car))
                    . "\n" . $reply['message'];
            } else {
                unset($state['selectedListingId']);
            }
        }
        if ($kind === 'handover') {
            $reply['handover'] = true;
        }
        if ($kind === 'guidance') {
            $state['needs']['lastGuidanceTopic'] = 'fuel';
        }
        if ($advice['kind'] === 'reference' && count($reply['vehicles']) === 2) {
            [$first, $second] = $reply['vehicles'];
            foreach (['mileage' => 'mileage_difference', 'year' => 'year_difference'] as $field => $label) {
                if ($first[$field] !== null && $second[$field] !== null) {
                    $reply['message'] .= "\n" . sprintf(AssistantAdvice::copy($language, $label),
                        number_format(abs($first[$field] - $second[$field])));
                }
            }
        }
        $state['language'] = $language;
        if (in_array($advice['kind'], ['discover', 'recommend'], true)) {
            $state['budgetUnit'] = $budget['unit'] ?? $previousUnit;
            $state['awaitingBudgetUnit'] = $kind === 'clarify_budget';
            if ($kind !== 'clarify_budget') {
                unset($state['pendingBudgetMessage']);
            }
            $state['awaitingAdviceBudget'] = $kind === 'discover' || $kind === 'clarify_budget';
        }
        $this->decision = ['language' => $language, 'kind' => $kind, 'resultIds' => [],
            'attributes' => $advice['attributes'] ?? [], 'tools' => array_column($results, 0)];
        return $this->recordApproximateBudget($reply, $budget, $state, $kind);
    }

    private function recordApproximateBudget(array $reply, array $budget, array &$state, string $kind): array
    {
        if ($kind !== 'inventory' || !isset($budget['bounds']['max_price'])) {
            return $reply;
        }
        $this->clearBudgetClarification($state);
        if ($budget['relative'] ?? false) {
            $reply['message'] = sprintf(AssistantAdvice::copy($reply['language'], 'updated_budget_cap'),
                LkrPrice::display($budget['statedMax'])) . "\n" . $reply['message'];
        }
        if (!($budget['approximate'] ?? false)) {
            unset($state['needs']['budgetApproximate']);
            if (($budget['standalone'] ?? false) && !($budget['relative'] ?? false)) {
                $reply['message'] = sprintf(AssistantAdvice::copy($reply['language'], 'fuel_preserved_budget'),
                    LkrPrice::display($budget['statedMax'] ?? $budget['bounds']['max_price'])) . "\n" . $reply['message'];
            }
            return $reply;
        }
        $state['needs']['budgetApproximate'] = true;
        unset($state['needs']['awaitingBudget']);
        $language = $reply['language'];
        $note = sprintf(AssistantAdvice::copy($language, 'approximate_cap'), LkrPrice::display($budget['bounds']['max_price']));
        $reply['message'] = $note . "\n" . ($reply['vehicles'] === []
            ? AssistantAdvice::copy($language, 'approximate_empty') : $reply['message']);
        return $reply;
    }

    private function clearBudgetClarification(array &$state): void
    {
        unset($state['needs']['awaitingBudget'], $state['awaitingAdviceBudget'],
            $state['awaitingBudgetUnit'], $state['pendingBudgetMessage']);
    }

    private function lifestyleFacts(string $language, array $vehicles, ?string $statedMax): string
    {
        $facts = [];
        foreach ($vehicles as $car) {
            $details = [AssistantReply::summarySentence($language, $car)];
            $headroom = $statedMax === null ? null : LkrPrice::cents($statedMax) - LkrPrice::cents($car['price']);
            if ($headroom !== null && $headroom >= 0) {
                $details[] = $headroom === 0 ? AssistantAdvice::copy($language, 'at_max')
                    : sprintf(AssistantAdvice::copy($language, 'headroom'), LkrPrice::display(LkrPrice::format($headroom)));
            }
            $facts[] = implode(' ', array_filter($details));
        }
        return implode("\n", $facts);
    }

    private function fuelAdvice(string $message, string $language, array &$state, array $filters, array $excluded, int $deadline): array
    {
        $text = [AssistantAdvice::generalGuidance($language, 'fuel'), AssistantAdvice::profileContext($language, $state['needs'])];
        $ids = $state['listingIds'] ?? [];
        $selected = $state['selectedListingId'] ?? (count($ids) === 1 ? $ids[0] : null);
        $tools = [];
        $car = null;
        if ($selected !== null && in_array($selected, $ids, true)) {
            try {
                $car = $this->query('get_vehicle_details', ['id' => $selected], $deadline,
                    array_intersect_key($filters, self::PRICE_FIELDS), $excluded);
            } catch (AssistantFailure $error) {
                if (!in_array($error->validationReason, ['listing_outside_customer_budget', 'listing_conflicts_with_exclusion'], true)) {
                    throw $error;
                }
            }
            $tools[] = 'get_vehicle_details';
            if ($car !== null && !self::matchesSavedFilters($car, $filters)) {
                $car = null;
            }
        }
        $shopping = preg_match('/\b(?:car|vehicle|commuter|wahana|ekak)\b|වාහන/iu', $message) === 1;
        if ($car !== null) {
            $text[] = $this->lifestyleFacts($language, [$car], $state['statedMax'] ?? null);
            $text[] = AssistantAdvice::copy($language, strcasecmp((string) $car['fuel_type'], 'hybrid') === 0
                ? 'hybrid_caveat' : 'fuel_unverified');
        } elseif (isset($filters['max_price'])) {
            $text[] = sprintf(AssistantAdvice::copy($language, 'fuel_preserved_budget'), LkrPrice::display($filters['max_price']));
        }
        $needsBudget = $shopping && !isset($filters['max_price']);
        if ($needsBudget) {
            $state['needs']['awaitingBudget'] = true;
            $text[] = AssistantAdvice::copy($language, 'fuel_budget');
            if ($state['needs']['compact'] ?? false) {
                $text = [AssistantAdvice::copy($language, 'compact_fuel_budget')];
            }
        }
        $this->decision = ['language' => $language, 'kind' => 'guidance', 'action' => 'fuel_preference',
            'resultIds' => [], 'attributes' => [], 'tools' => $tools];
        return ['message' => implode("\n", array_filter($text)), 'language' => $language,
            'vehicles' => [], 'clarificationRequired' => $needsBudget];
    }

    private function plannedReply(string $action, string $language, array $updates, array &$state, array $filters,
        array $excluded, int $deadline): array
    {
        $reply = ['language' => $language, 'vehicles' => [], 'clarificationRequired' => false];
        $tools = [];
        $car = null;
        if (in_array($action, ['luggage', 'arrangement', 'negotiation', 'commute_update', 'travel_update', 'budget_difference'], true)) {
            $ids = $state['listingIds'] ?? [];
            $id = $state['selectedListingId'] ?? (count($ids) === 1 ? $ids[0] : null);
            if ($id !== null && in_array($id, $ids, true)) {
                try {
                    $car = $this->query('get_vehicle_details', ['id' => $id], $deadline,
                        array_intersect_key($filters, self::PRICE_FIELDS), $excluded);
                } catch (AssistantFailure $error) {
                    if (!in_array($error->validationReason, ['listing_outside_customer_budget', 'listing_conflicts_with_exclusion'], true)) {
                        throw $error;
                    }
                }
                $tools = ['get_vehicle_details'];
                if ($car !== null && !self::matchesSavedFilters($car, $filters)) {
                    $car = null;
                }
            }
        }
        $context = AssistantAdvice::profileContext($language, $updates);
        if ($action === 'ask_budget') {
            $question = ($state['needs']['awaitingBudget'] ?? false) ? 'plan_budget_pending' : 'plan_budget';
            $state['needs']['awaitingBudget'] = true;
            $reply['clarificationRequired'] = true;
            $runningCost = isset($updates['dailyKm']) ? AssistantAdvice::copy($language, 'plan_commute') . ' ' : '';
            $reply['message'] = trim($context . ' ' . $runningCost . AssistantAdvice::copy($language, $question));
        } elseif ($action === 'travel_update') {
            $reply['message'] = trim($context . ' ' . AssistantAdvice::copy($language, 'plan_commute'));
            if ($car !== null && isset($filters['max_price'])) {
                $reply['message'] .= ' ' . sprintf(AssistantAdvice::copy($language, 'travel_budget_option'),
                    self::vehicleName($car), LkrPrice::display($state['statedMax'] ?? $filters['max_price']));
            }
            if (($state['needs']['fuelSaving'] ?? false)
                && !isset($state['needs']['environment']) && !($state['needs']['pendingDrivingRoute'] ?? false)) {
                $state['needs']['pendingDrivingRoute'] = true;
                $reply['message'] .= ' ' . AssistantAdvice::copy($language, 'ask_driving_route');
                $reply['clarificationRequired'] = true;
            }
        } elseif ($action === 'budget_difference') {
            if ($car === null) {
                $reply = AssistantReply::render($language, 'clarify_vehicle', [], $this->config['maxToolResults']);
            } else {
                $difference = LkrPrice::cents($state['statedMax'] ?? $filters['max_price']) - LkrPrice::cents($car['price']);
                $reply['message'] = self::vehicleName($car) . ' · '
                    . ($difference > 0 ? sprintf(AssistantAdvice::copy($language, 'headroom'), LkrPrice::display(LkrPrice::format($difference)))
                        : AssistantAdvice::copy($language, 'at_max'));
            }
        } elseif ($action === 'luggage') {
            if ($car === null) {
                $reply = AssistantReply::render($language, 'clarify_vehicle', [], $this->config['maxToolResults']);
            } else {
                $reply['message'] = sprintf(AssistantAdvice::copy($language, 'plan_luggage'), self::vehicleName($car));
            }
        } elseif (in_array($action, ['arrangement', 'negotiation'], true)) {
            $reply['handover'] = true;
            $reply['message'] = AssistantAdvice::copy($language, $action === 'negotiation' ? 'plan_negotiation' : 'plan_arrangement');
            if ($car !== null) {
                $reply['inquiryVehicleId'] = $car['id'];
                $reply['message'] .= ' ' . sprintf(AssistantAdvice::copy($language, 'plan_inquiry'), self::vehicleName($car));
            }
        } else {
            $reply['message'] = trim($context . ' ' . AssistantAdvice::copy($language,
                isset($updates['dailyKm']) ? 'plan_commute'
                    : (($updates['luggage'] ?? false) ? 'luggage_acknowledged' : 'plan_acknowledge')));
            if ($car !== null) {
                $reply['message'] .= ' ' . $this->lifestyleFacts($language, [$car], $state['statedMax'] ?? null);
            }
            if (isset($updates['dailyKm']) && ($state['needs']['firstTimeBuyer'] ?? false)
                && !isset($state['needs']['environment']) && !($state['needs']['pendingDrivingRoute'] ?? false)) {
                $state['needs']['pendingDrivingRoute'] = true;
                $reply['message'] .= "\n" . AssistantAdvice::copy($language, 'ask_driving_route');
                $reply['clarificationRequired'] = true;
            }
        }
        $kind = match ($action) {
            'ask_budget' => 'discover',
            'arrangement', 'negotiation' => 'handover',
            'luggage' => $car === null ? 'clarify_vehicle' : 'luggage',
            default => $action,
        };
        $this->decision = ['language' => $language, 'kind' => $kind, 'action' => $action, 'resultIds' => [], 'attributes' => [], 'tools' => $tools];
        return $reply;
    }

    private static function vehicleName(array $car): string
    {
        return trim(($car['make'] ?? '') . ' ' . ($car['model'] ?? '')) ?: $car['title'];
    }

    private function explainRecommendation(string $message, string $language, array &$state, array $prices, array $excluded, int $deadline): array
    {
        $state['language'] = $language;
        $ids = $state['needs']['recommendedIds'] ?? $state['listingIds'] ?? [];
        $name = null;
        if (preg_match('/^\s*why\b.{0,40}\brecommend\s+(.+?)(?:\s+for (?:me|my needs))?[.?!\s]*$/iu', $message, $match)
            && !preg_match('/^(?:it|this(?: car| vehicle)?|that(?: car| vehicle)?)$/iu', $match[1])) {
            $name = $match[1];
        }
        if ($name === null && in_array($state['selectedListingId'] ?? null, $ids, true)) {
            $ids = [$state['selectedListingId']];
        }
        $vehicles = [];
        if ($name !== null || count($ids) === 1) {
            foreach (array_slice($ids, 0, $this->config['maxToolResults']) as $id) {
                try {
                    $car = $this->query('get_vehicle_details', ['id' => $id], $deadline, $prices, $excluded);
                } catch (AssistantFailure $error) {
                    if (!in_array($error->validationReason, ['listing_outside_customer_budget', 'listing_conflicts_with_exclusion'], true)) {
                        throw $error;
                    }
                    continue;
                }
                if ($car !== null && self::matchesSavedFilters($car, $state['filters'] ?? [])
                    && ($name === null || strcasecmp($name, (string) $car['model']) === 0
                    || strcasecmp($name, trim($car['make'] . ' ' . $car['model'])) === 0)) {
                    $vehicles[] = $car;
                }
            }
        }
        $kind = count($vehicles) === 1 ? 'explanation' : 'clarify_vehicle';
        $this->decision = ['language' => $language, 'kind' => $kind, 'resultIds' => [], 'attributes' => [],
            'tools' => $vehicles === [] ? [] : ['get_vehicle_details']];
        if ($kind !== 'explanation') {
            return AssistantReply::render($language, $kind, [], $this->config['maxToolResults']);
        }
        $state['selectedListingId'] = $vehicles[0]['id'];
        $profile = $state['needs'] ?? [];
        $explanationKey = hash('sha256', json_encode([$vehicles[0]['id'], $vehicles[0]['price'], $language, $prices,
            array_intersect_key($profile, array_fill_keys(['dailyKm', 'monthlyKm', 'familySize', 'passengers', 'fuelSaving', 'environment'], true))],
            JSON_THROW_ON_ERROR));
        $repeat = ($state['lastRecommendationExplanation'] ?? null) === $explanationKey;
        $state['lastRecommendationExplanation'] = $explanationKey;
        if ($repeat) {
            $text = sprintf(AssistantAdvice::copy($language, 'repeat_explanation'), LkrPrice::display($vehicles[0]['price']));
            if (isset($profile['dailyKm']) && strcasecmp((string) $vehicles[0]['transmission'], 'automatic') === 0) {
                $text .= ' ' . AssistantAdvice::copy($language, 'commuting_automatic');
            }
            return ['message' => $text, 'language' => $language, 'vehicles' => [], 'clarificationRequired' => false];
        }
        $text = AssistantAdvice::profileContext($language, $profile) . "\n"
            . $this->lifestyleFacts($language, $vehicles, $state['statedMax'] ?? null) . "\n"
            . (isset($profile['dailyKm']) && strcasecmp((string) $vehicles[0]['transmission'], 'automatic') === 0
                ? AssistantAdvice::copy($language, 'commuting_automatic') . ' ' : '')
            . AssistantAdvice::copy($language, ($profile['fuelSaving'] ?? false) && strcasecmp((string) $vehicles[0]['fuel_type'], 'hybrid') === 0
                ? 'hybrid_caveat' : 'suitability_caveat');
        return ['message' => trim($text), 'language' => $language, 'vehicles' => [], 'clarificationRequired' => false];
    }

    private static function matchesSavedFilters(array $car, array $filters): bool
    {
        foreach ($filters as $key => $value) {
            $matches = match ($key) {
                'make', 'model', 'fuel_type', 'transmission', 'color', 'vehicle_condition' =>
                    strcasecmp((string) ($car[$key] ?? ''), (string) $value) === 0,
                'year', 'engine_cc' => ($car[$key] ?? null) === $value,
                'min_year' => isset($car['year']) && $car['year'] >= $value,
                'max_year' => isset($car['year']) && $car['year'] <= $value,
                'max_mileage' => isset($car['mileage']) && $car['mileage'] <= $value,
                default => true,
            };
            if (!$matches) {
                return false;
            }
        }
        return true;
    }

    private function query(string $name, array $arguments, int $deadline, array $prices = [], array $excluded = [],
        array $preferences = []): mixed
    {
        self::remaining($deadline);
        $result = $this->tools->execute($name, $arguments, $excluded, $preferences);
        self::remaining($deadline);
        if (isset($result['error'])) {
            throw new AssistantFailure($result['error']['code'] === 'inventory_unavailable' ? 'inventory_unavailable' : 'invalid_tool_call');
        }
        $data = $result['data'];
        if ($prices !== [] || $excluded !== []) {
            $cards = match ($name) {
                'get_vehicle_details' => [$data],
                'compare_vehicles' => array_column($data['listings'], 'vehicle'),
                default => [],
            };
            foreach ($cards as $card) {
                if ($card === null) {
                    continue;
                }
                foreach ($excluded as $field => $values) {
                    if ($field === 'before_year') {
                        if ($card['year'] === null || $card['year'] < $values) {
                            throw AssistantFailure::invalidResponse('inventory_arguments', 'listing_conflicts_with_exclusion');
                        }
                        continue;
                    }
                    if ($values !== [] && ($card[$field] === null
                        || in_array(strtolower($card[$field]), array_map('strtolower', $values), true))) {
                        throw AssistantFailure::invalidResponse('inventory_arguments', 'listing_conflicts_with_exclusion');
                    }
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
        if (array_diff_key($response, array_fill_keys(['type', 'language', 'kind', 'resultIds', 'attributes', 'guidanceTopic', 'preferenceFocus'], true))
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
        if ($kind === 'guidance' ? !in_array($response['guidanceTopic'] ?? null, AssistantReply::GUIDANCE_TOPICS, true)
            : array_key_exists('guidanceTopic', $response)) {
            throw AssistantFailure::invalidResponse('final_decision', 'invalid_guidance_topic');
        }
        if (array_key_exists('preferenceFocus', $response)
            && ($kind !== 'clarify_preferences' || !in_array($response['preferenceFocus'], AssistantNeeds::SOFT_FOCUS, true))) {
            throw AssistantFailure::invalidResponse('final_decision', 'invalid_preference_focus');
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
