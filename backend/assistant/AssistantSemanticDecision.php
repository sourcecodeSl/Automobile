<?php
declare(strict_types=1);

require_once __DIR__ . '/AssistantVehicleInformation.php';

final class AssistantSemanticDecision
{
    private const ACTIONS = [
        'greeting' => ['greet'],
        'conversation' => ['acknowledge', 'summarize_profile'],
        'purchase' => ['ask_budget', 'ask_preferences'],
        'browse' => ['offer_inventory'],
        'vehicle_information' => ['explain_vehicle_attribute'],
        'recommendation' => ['explain_recommendation'],
        'preference' => ['acknowledge', 'ask_preferences'],
        'guidance' => ['give_guidance'],
        'arrangement' => ['contact_sales'],
        'negotiation' => ['contact_sales'],
        'unsupported' => ['explain_limit'],
        'privacy' => ['refuse_private'],
    ];
    // Each wire action determines the internal intent and response path.
    private const WIRE_ACTIONS = [
        'greet' => ['greeting', 'greet'],
        'acknowledge' => ['conversation', 'acknowledge'],
        'summarize_profile' => ['conversation', 'summarize_profile'],
        'offer_inventory' => ['browse', 'offer_inventory'],
        'explain_vehicle_attribute' => ['vehicle_information', 'explain_vehicle_attribute'],
        'explain_recommendation' => ['recommendation', 'explain_recommendation'],
        'ask_budget' => ['purchase', 'ask_budget'],
        'ask_preferences' => ['purchase', 'ask_preferences'],
        'ask_driving_route' => ['preference', 'ask_preferences', 'clarificationPurpose', 'driving_route'],
        'confirm_fuel_economy' => ['preference', 'ask_preferences', 'preferenceFocus', 'fuel_economy'],
        'confirm_maintenance_cost' => ['preference', 'ask_preferences', 'preferenceFocus', 'maintenance_cost'],
        'confirm_compact_size' => ['preference', 'ask_preferences', 'preferenceFocus', 'compact_size'],
        'confirm_first_time_buyer' => ['preference', 'ask_preferences', 'preferenceFocus', 'first_time_buyer'],
        'give_guidance' => ['guidance', 'give_guidance'],
        'contact_sales' => ['arrangement', 'contact_sales'],
        'discuss_negotiation' => ['negotiation', 'contact_sales'],
        'explain_limit' => ['unsupported', 'explain_limit'],
        'refuse_private' => ['privacy', 'refuse_private'],
    ];
    private const CLARIFICATIONS = ['ask_budget', 'ask_preferences', 'offer_inventory'];

    public static function basicPurchaseOpener(string $message, ?string $language): ?array
    {
        // Compose a salutation and a bare shopping objective. Any additional requirement goes to normal routing.
        $body = preg_replace('/^\s*(?:hi|hello|hey|ayubowan|ආයුබෝවන්)\b[\s,.!]+/iu', '', $message);
        if ($body === null || !preg_match('/^\s*(?:(?:i(?: am|[’\x27]m) looking for|i (?:want|need) (?:to (?:see|buy) )?)\s*(?:a\s+)?(?:car|vehicle)|(?:mata\s+)?(?:wahana|car|vehicle)\s+ekak\s+(?:(?:balanna|ganna)\s+)?(?:one|ona|on[eē])|මට\s+(?:වාහනයක්|කාර් එකක්)\s+(?:(?:බලන්න|ගන්න)\s+)?ඕන(?:ේ|ෑ)?)[.!?\s]*$/iu', $body)) {
            return null;
        }
        $language ??= preg_match('/\p{Sinhala}/u', $body) ? 'si'
            : (preg_match('/\bekak\b/i', $body) ? 'singlish' : 'en');
        return ['primaryIntent' => 'purchase', 'secondaryIntents' => $body !== $message ? ['greeting'] : [],
            'language' => $language, 'action' => 'ask_budget', 'needsClarification' => true, 'needsInventory' => false];
    }

    public static function declaration(): array
    {
        $properties = [
            'action' => ['type' => 'string', 'enum' => array_keys(self::WIRE_ACTIONS)],
            'language' => ['type' => 'string', 'enum' => AssistantReply::LANGUAGES],
            'includeGreeting' => ['type' => 'boolean'],
            'guidanceTopic' => ['type' => 'string', 'enum' => AssistantReply::GUIDANCE_TOPICS],
            'vehicleAttribute' => ['type' => 'string', 'enum' => AssistantVehicleInformation::topics()],
        ];
        return [
            'name' => 'resolve_conversation',
            'description' => 'Use offer_inventory for a browse offer or search_vehicles for listings now. Use ask_budget if missing. Set includeGreeting for a combined greeting. Supply guidanceTopic only for give_guidance. Use summarize_profile for a recap of the customer’s own requirements. Use explain_vehicle_attribute and vehicleAttribute for an unverified field about the current vehicle. Use explain_recommendation to explain the current recommendation. PHP resolves the vehicle. Use inventory tools for other verified listing facts.',
            'parametersJsonSchema' => ['type' => 'object', 'properties' => $properties,
                'required' => ['action', 'language'],
                'additionalProperties' => false],
        ];
    }

    public static function fromWire(array $args): array
    {
        if (array_diff_key($args, self::declaration()['parametersJsonSchema']['properties'])) {
            throw AssistantFailure::invalidResponse('semantic_wire', 'unexpected_field');
        }
        $action = $args['action'] ?? null;
        if (!is_string($action) || !isset(self::WIRE_ACTIONS[$action])) {
            throw AssistantFailure::invalidResponse('semantic_wire', 'invalid_action');
        }
        if (!in_array($args['language'] ?? null, AssistantReply::LANGUAGES, true)) {
            throw AssistantFailure::invalidResponse('semantic_wire', 'invalid_language');
        }
        if (array_key_exists('includeGreeting', $args) && !is_bool($args['includeGreeting'])) {
            throw AssistantFailure::invalidResponse('semantic_wire', 'invalid_greeting_flag');
        }
        if ($action === 'give_guidance'
            ? !in_array($args['guidanceTopic'] ?? null, AssistantReply::GUIDANCE_TOPICS, true)
            : array_key_exists('guidanceTopic', $args)) {
            throw AssistantFailure::invalidResponse('semantic_wire', 'invalid_guidance_topic');
        }
        if ($action === 'explain_vehicle_attribute'
            ? !in_array($args['vehicleAttribute'] ?? null, AssistantVehicleInformation::topics(), true)
            : array_key_exists('vehicleAttribute', $args)) {
            throw AssistantFailure::invalidResponse('semantic_wire', 'invalid_vehicle_attribute');
        }
        $mapping = self::WIRE_ACTIONS[$action];
        [$intent, $nextAction] = $mapping;
        $decision = [
            'primaryIntent' => $intent,
            'secondaryIntents' => $intent !== 'greeting' && ($args['includeGreeting'] ?? false) ? ['greeting'] : [],
            'language' => $args['language'],
            'action' => $nextAction,
            'needsClarification' => in_array($nextAction, self::CLARIFICATIONS, true),
            'needsInventory' => false,
        ];
        if (isset($mapping[2])) {
            $decision[$mapping[2]] = $mapping[3];
        }
        return $decision + array_intersect_key($args, ['guidanceTopic' => true, 'vehicleAttribute' => true]);
    }

    public static function validate(array $decision): void
    {
        $action = $decision['action'] ?? null;
        $primary = $decision['primaryIntent'] ?? null;
        $secondary = $decision['secondaryIntents'] ?? null;
        $clarify = in_array($action, self::CLARIFICATIONS, true);
        if (array_diff_key($decision, array_fill_keys(['primaryIntent', 'secondaryIntents', 'language', 'action',
                'needsClarification', 'needsInventory', 'preferenceFocus', 'clarificationPurpose', 'guidanceTopic', 'vehicleAttribute'], true))
            || !is_string($primary) || !in_array($action, self::ACTIONS[$primary] ?? [], true)
            || !in_array($decision['language'] ?? null, AssistantReply::LANGUAGES, true)
            || ($decision['needsClarification'] ?? null) !== $clarify || ($decision['needsInventory'] ?? null) !== false
            || !is_array($secondary) || !array_is_list($secondary) || count($secondary) > 2) {
            throw AssistantFailure::invalidResponse('semantic_decision', 'invalid_action_contract');
        }
        if ($action === 'explain_vehicle_attribute'
            ? !in_array($decision['vehicleAttribute'] ?? null, AssistantVehicleInformation::topics(), true)
            : array_key_exists('vehicleAttribute', $decision)) {
            throw AssistantFailure::invalidResponse('semantic_decision', 'invalid_vehicle_attribute');
        }
        $seen = [$primary];
        foreach ($secondary as $intent) {
            if (!is_string($intent) || !isset(self::ACTIONS[$intent]) || in_array($intent, $seen, true)) {
                throw AssistantFailure::invalidResponse('semantic_decision', 'invalid_secondary_intent');
            }
            $seen[] = $intent;
        }
        if (($action === 'give_guidance' && !in_array($decision['guidanceTopic'] ?? null, AssistantReply::GUIDANCE_TOPICS, true))
            || ($action !== 'give_guidance' && array_key_exists('guidanceTopic', $decision))
            || (array_key_exists('preferenceFocus', $decision)
                && ($action !== 'ask_preferences' || !in_array($decision['preferenceFocus'], AssistantNeeds::SOFT_FOCUS, true)))) {
            throw AssistantFailure::invalidResponse('semantic_decision', 'invalid_guidance_or_preference');
        }
        if (array_key_exists('clarificationPurpose', $decision)
            && ($action !== 'ask_preferences' || $decision['clarificationPurpose'] !== 'driving_route'
                || isset($decision['preferenceFocus']))) {
            throw AssistantFailure::invalidResponse('semantic_decision', 'invalid_clarification_purpose');
        }
    }
}
