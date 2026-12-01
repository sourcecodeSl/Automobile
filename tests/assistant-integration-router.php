<?php
declare(strict_types=1);

// Development router only. Keep this directory out of the deployed document root.
if (PHP_SAPI !== 'cli-server' || getenv('AUTOMOBILE_LOCAL_API') !== '1'
    || getenv('AI_PROVIDER') !== 'offline' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(404);
    return;
}

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/backend/api/assistant.php') {
    header('X-Assistant-Test-Provider: scripted');
    require_once __DIR__ . '/../backend/assistant/config.php';
    require_once __DIR__ . '/../backend/assistant/AssistantProvider.php';
    require_once __DIR__ . '/../backend/assistant/AssistantTurn.php';
    require_once __DIR__ . '/../backend/assistant/AssistantSemanticDecision.php';
    if (($_SERVER['REQUEST_METHOD'] ?? null) === 'POST') {
        try {
            $inventory = assistantPdo()->query("SELECT id FROM assistant_public_vehicles
                WHERE BINARY title NOT LIKE 'Demo %' OR cover_key IS NULL
                    OR cover_key NOT LIKE 'backend/uploads/local-demo/%' LIMIT 1");
            if ($inventory->fetchColumn() !== false) {
                http_response_code(503);
                return;
            }
        } catch (Throwable) {
            http_response_code(503);
            return;
        }
    }

    $assistantProvider = new class implements AssistantProvider {
        public function complete(array $request, int $remainingMs, int $maxOutputTokens): array
        {
            $message = $request['message'];
            if ($message === 'Simulate offline service outage') {
                throw new AssistantFailure('provider_unavailable');
            }
            $context = $request['context'];
            $language = $context['responseLanguage'] ?? 'en';
            $ids = $context['listingIds'];
            $fixture = match (getenv('AI_RELIABILITY_REPLAY_FIXTURE')) {
                '1' => 'assistant-reliability-replay.json',
                'systematic' => 'assistant-systematic-replay.json',
                'availability' => 'assistant-availability-replay.json',
                default => null,
            };
            $action = null;
            if ($fixture !== null) {
                $rows = json_decode(file_get_contents(__DIR__ . '/fixtures/' . $fixture), true, flags: JSON_THROW_ON_ERROR);
                $index = array_search($message, array_column($rows, 0), true);
                $action = $index === false ? null : $rows[$index][1];
            }
            if ($request['toolRounds'] !== []) {
                return ['type' => 'final', 'language' => $request['context']['responseLanguage'] ?? 'en',
                    'kind' => 'inventory', 'resultIds' => ['call_1']]
                    + (in_array($action, ['price', 'transmission'], true) ? ['attributes' => [$action]] : []);
            }
            if ($fixture !== null) {
                if ($action !== null) {
                    header('X-Assistant-Fixture-Decision: ' . $action);
                    if ($action === 'search') {
                        return ['type' => 'tools', 'calls' => [['name' => 'search_vehicles', 'arguments' => []]]];
                    }
                    if (in_array($action, ['price', 'transmission'], true) && count($ids) === 1) {
                        return ['type' => 'tools', 'calls' => [['name' => 'get_vehicle_details', 'arguments' => ['id' => $ids[0]]]]];
                    }
                    $wire = match ($action) {
                        'fuel', 'tradeoffs' => ['action' => 'give_guidance', 'guidanceTopic' => $action === 'fuel' ? 'fuel' : 'hybrid_tradeoffs'],
                        'battery' => ['action' => 'explain_vehicle_attribute', 'vehicleAttribute' => 'battery'],
                        'offer_inventory' => ['action' => $action, 'includeGreeting' => true],
                        default => ['action' => $action],
                    };
                    return ['type' => 'conversation', 'decision' => AssistantSemanticDecision::fromWire($wire + ['language' => 'singlish'])];
                }
            }
            if (preg_match('/\b(?:compare|details|specifications)\b/iu', $message)) {
                if (preg_match('/\bcompare\b/i', $message) && count($ids) >= 2) {
                    $name = 'compare_vehicles';
                    $args = ['ids' => array_slice($ids, 0, 2)];
                } elseif (!preg_match('/\bcompare\b/i', $message) && count($ids) === 1) {
                    $name = 'get_vehicle_details';
                    $args = ['id' => $ids[0]];
                } else {
                    return ['type' => 'final', 'language' => $language, 'kind' => 'clarify_vehicle', 'resultIds' => []];
                }
            } else {
                $name = 'search_vehicles';
                // Intentionally incorrect so browser integration exercises the server's budget guard.
                $args = ['max_price' => '12000000.00'];
                foreach (['make' => ['Toyota', 'Honda', 'Nissan', 'Suzuki'],
                    'model' => ['Aqua', 'Fit', 'Leaf', 'Wagon R'],
                    'transmission' => ['Automatic', 'Manual'], 'fuel_type' => ['Hybrid', 'Electric', 'Petrol', 'Diesel']] as $key => $values) {
                    foreach ($values as $value) {
                        if (AssistantTurn::supportsFilter($message, $key, $value)) {
                            $args[$key] = $value;
                            break;
                        }
                    }
                }
                if (preg_match('/\blowest mileage\b/i', $message)) {
                    $args['sort'] = 'mileage_asc';
                    $args['limit'] = 1;
                }
            }
            return ['type' => 'tools', 'calls' => [['name' => $name, 'arguments' => $args]]];
        }
    };
}

require __DIR__ . '/../scripts/local-router.php';
