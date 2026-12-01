<?php
declare(strict_types=1);

final class AssistantReply
{
    public static function summarySentence(string $language, array $car): string
    {
        $name = self::safeText(trim(($car['make'] ?? '') . ' ' . ($car['model'] ?? ''))) ?: self::safeText($car['title']);
        $facts = array_filter([
            $car['fuel_type'] ?? null,
            $car['transmission'] ?? null,
            isset($car['mileage']) ? number_format($car['mileage']) . ($language === 'si' ? ' කි.මී.' : ' km') : null,
        ]);
        $price = 'LKR ' . LkrPrice::display($car['price']);
        if ($facts === []) {
            return self::factSentence($language, $car, 'price') ?? '';
        }
        $details = implode(', ', array_map(self::safeText(...), $facts));
        return sprintf(match ($language) {
            'si' => '%s රථයේ ලැයිස්තුගත මිල %sයි. තහවුරු කළ විස්තර %s.',
            'singlish' => '%s eka %s. Listing eke %s kiyala thiyenawa.',
            'mixed' => '%s එකේ listed price එක %s. Verified details %s.',
            default => 'The %s is listed at %s, with %s recorded.',
        }, $name, $price, $details);
    }
    public static function factSentence(string $language, array $vehicle, string $field): ?string
    {
        $name = self::safeText(trim(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? ''))) ?: self::safeText($vehicle['title']);
        $value = $vehicle[$field] ?? null;
        if ($value === null || !in_array($field, ['mileage', 'price', 'year', 'engine_cc', 'fuel_type', 'transmission'], true)) {
            return null;
        }
        $value = match ($field) {
            'price' => 'LKR ' . LkrPrice::display($value),
            'mileage', 'engine_cc' => number_format($value),
            default => self::safeText((string) $value),
        };
        if ($field === 'mileage') {
            return sprintf(match ($language) {
                'si' => 'මෙම %s රථයේ ධාවන දුර කිලෝමීටර් %sයි.',
                'singlish' => 'Me %s eke mileage eka %s km.',
                'mixed' => 'මේ %s එකේ mileage එක %s km.',
                default => 'This %s has a recorded mileage of %s km.',
            }, $name, $value);
        }
        $label = match ($field) {
            'price' => $language === 'si' ? 'මිල' : 'price',
            'year' => $language === 'si' ? 'නිෂ්පාදන වසර' : 'manufacturing year',
            'engine_cc' => $language === 'si' ? 'එන්ජින් ධාරිතාව' : 'engine capacity',
            'fuel_type' => $language === 'si' ? 'ඉන්ධන වර්ගය' : 'fuel type',
            'transmission' => $language === 'si' ? 'ගියර් වර්ගය' : 'transmission',
        };
        if ($field === 'engine_cc') {
            $value .= ' cc';
        }
        return sprintf(match ($language) {
            'si' => '%s රථයේ %s %s ලෙස සඳහන් වෙනවා.',
            'singlish' => 'Me %s eke %s eka %s.',
            'mixed' => 'මේ %s එකේ %s එක %s.',
            default => 'The %s’s listed %s is %s.',
        }, $name, $label, $value);
    }

    public const LANGUAGES = ['en', 'si', 'singlish', 'mixed'];
    public const ATTRIBUTES = ['price', 'mileage', 'year', 'fuel_type', 'transmission', 'engine_cc', 'color',
        'vehicle_condition', 'availability', 'registration_year', 'features'];
    public const KINDS = ['inventory', 'greeting', 'clarify_budget', 'clarify_vehicle', 'clarify_preferences', 'unsupported', 'private', 'guidance', 'handover'];
    public const GUIDANCE_TOPICS = ['fuel', 'family', 'used', 'hybrid_tradeoffs', 'battery_check', 'automatic', 'maintenance', 'first_purchase'];

    public static function failureMessage(string $language, AssistantFailure $failure): string
    {
        $specific = match ($failure->safeCode) {
            'invalid_provider_response' => [
                'en' => 'I couldn’t finish that reply. Could you try again?',
                'si' => 'ඒ පිළිතුර සකස් කරන්න බැරි වුණා. කරුණාකර නැවත උත්සාහ කරන්න.',
                'singlish' => 'E answer eka denna bari una. Ayeth try karanna puluwanda?',
                'mixed' => 'ඒ reply එක සකස් කරන්න බැරි වුණා. කරුණාකර ආයෙත් try කරන්න.',
            ],
            'tool_limit' => [
                'si' => 'වාහන තොරතුරු පරීක්ෂාව අවසන් කරන්න බැරි වුණා. එක වාහනයක් හෝ විස්තරයක් ගැන අහන්න පුළුවන්ද?',
                'singlish' => 'Wahana details check eka iwara karanna bari una. Eka wahanayak hari detail ekak hari gana ahanna puluwanda?',
                'mixed' => 'Vehicle details check එක අවසන් කරන්න බැරි වුණා. එක vehicle එකක් හෝ detail එකක් ගැන අහන්න පුළුවන්ද?',
            ],
            'provider_timeout' => [
                'si' => 'පිළිතුර ලබාගන්න ගත වූ කාලය වැඩියි. ටික වේලාවකින් නැවත අහන්න.',
                'singlish' => 'Answer eka ganna wela giya. Tika welawakin ayeth ahanna.',
                'mixed' => 'Answer එක එන්න කල් ගියා. ටික වේලාවකින් ආයෙත් අහන්න.',
            ],
            default => [],
        };
        if (isset($specific[$language])) {
            return $specific[$language];
        }
        $busy = in_array($failure->safeCode, ['provider_rate_limited', 'provider_budget_exhausted', 'conversation_rate_limited'], true);
        return match ($language) {
            'si' => $busy ? 'දැනට ඉල්ලීම් වැඩියි. ටික වේලාවකින් නැවත උත්සාහ කරන්න.'
                : 'දැනට ඒ තොරතුරු පරීක්ෂා කරන්න බැහැ. ටික වේලාවකින් නැවත අහන්න හෝ අපේ විකුණුම් කණ්ඩායම අමතන්න.',
            'singlish' => $busy ? 'Danata requests wadi. Tika welawakin ayeth try karanna.'
                : 'Danata e details check karanna ba. Tika welawakin ayeth ahanna, nathnam sales team ekata katha karanna.',
            'mixed' => $busy ? 'දැනට requests වැඩියි. ටික වේලාවකින් ආයෙත් try කරන්න.'
                : 'දැනට ඒ details check කරන්න බැහැ. ටික වේලාවකින් ආයෙත් අහන්න හෝ sales team එක අමතන්න.',
            default => $failure->getMessage(),
        };
    }

    private const COPY = [
        'en' => [
            'greeting' => 'Hello! Welcome to D&N Automart. How can I help you find your next vehicle?',
            'capabilities' => 'I can help you find available vehicles within your budget, check listing details, and compare vehicles. What would you like to find?',
            'thanks' => 'You’re welcome. I’m here if you have another vehicle question.',
            'clarify_budget' => 'What is your budget in LKR? You can also give it in lakhs or millions.',
            'clarify_vehicle' => 'Which listing would you like me to check?',
            'clarify_preferences' => 'Which features matter most to you, such as fuel type, transmission or budget?',
            'unsupported' => 'I don’t have verified information for that. Please check with the D&N Automart sales team.',
            'private' => 'I can help with public listings. Customer and internal records are private.',
            'found' => 'I found these available options.',
            'empty' => 'I couldn’t find an available listing matching those requirements. Would you like to relax one of your filters?',
            'unavailable' => 'That vehicle is currently unavailable.',
            'available' => 'That vehicle is currently available.',
            'count' => 'Available listings: %d.',
            'range' => 'Listed price range: LKR %s to LKR %s.',
            'difference' => 'The listed price difference is LKR %s.',
            'labels' => ['Year', 'Mileage', 'Fuel', 'Transmission', 'Engine', 'Colour', 'Condition', 'Unknown'],
        ],
        'si' => [
            'capabilities' => 'ඔබේ මිල සීමාවට ගැළපෙන වාහන හොයන්න, විස්තර බලන්න සහ වාහන සසඳන්න මට පුළුවන්.',
            'greeting' => 'D&N Automart වෙත සාදරයෙන් පිළිගනිමු. ඔබ සොයන්නේ මොන වගේ වාහනයක්ද?',
            'thanks' => 'ඔබට ස්තූතියි. තවත් වාහන පිළිබඳ ප්‍රශ්නයක් තිබේ නම් අහන්න.',
            'clarify_budget' => 'ඔබේ වියදම් සීමාව රුපියල්වලින් කීයද? ලක්ෂ හෝ මිලියනවලින් කියන්නත් පුළුවන්.',
            'clarify_vehicle' => 'මම පරීක්ෂා කරන්න ඕන මොන වාහන දැන්වීමද?',
            'clarify_preferences' => 'ඔබට වඩා වැදගත් ඉන්ධන වර්ගය, ගියර් වර්ගය හෝ මිල සීමාව මොකක්ද?',
            'unsupported' => 'ඒ ගැන තහවුරු කළ තොරතුරු මා ළඟ නැහැ. D&N Automart විකුණුම් කණ්ඩායමෙන් විමසන්න.',
            'private' => 'ප්‍රසිද්ධ වාහන දැන්වීම් ගැන උදව් කරන්න පුළුවන්. පාරිභෝගික සහ ආයතනික වාර්තා පෞද්ගලිකයි.',
            'found' => 'දැනට තිබෙන වාහන කිහිපයක් මෙන්න.',
            'empty' => 'ඔබේ අවශ්‍යතාවලට ගැළපෙන ලබාගත හැකි දැන්වීමක් හමු වුණේ නැහැ. සෙවුම් සීමාවක් වෙනස් කරලා බලමුද?',
            'unavailable' => 'ඒ වාහනය දැනට ලබාගන්න බැහැ.',
            'available' => 'ඒ වාහනය දැනට ලබාගන්න පුළුවන්.',
            'count' => 'ලබාගත හැකි දැන්වීම්: %d.',
            'range' => 'සඳහන් මිල පරාසය: රු. %s සිට රු. %s දක්වා.',
            'difference' => 'මිල වෙනස රු. %sයි.',
            'labels' => ['වසර', 'ධාවනය', 'ඉන්ධන', 'ගියර්', 'එන්ජිම', 'පාට', 'තත්ත්වය', 'සඳහන් නැහැ'],
        ],
        'singlish' => [
            'capabilities' => 'Oyage budget ekata galapena wahana hoyala, details balala, compare karala denna puluwan.',
            'greeting' => 'D&N Automart ekata ayubowan! Oyata mona wage vehicle ekakda one?',
            'thanks' => 'Bohoma sthuthi. Thawa wahana prashnayak thiyenawa nam ahanna.',
            'clarify_budget' => 'Oyage budget eka rupiyal keeyada? Laksha hari million walin kiyannath puluwan.',
            'clarify_vehicle' => 'Mona listing eka da check karanna one?',
            'clarify_preferences' => 'Oyata wedagat fuel type eka, transmission eka, nathnam budget eka da?',
            'unsupported' => 'E gana confirm karapu info mage laga naha. D&N Automart sales team eken ahanna.',
            'private' => 'Public vehicle listings gana udaw karanna puluwan. Customer saha internal records private.',
            'found' => 'Danata thiyena wahana mewa.',
            'empty' => 'Oya requirements walata galapena available listing ekak hambune naha. Ekak wenas karala balamuda?',
            'unavailable' => 'E wahane dan available naha.',
            'available' => 'E wahane dan available.',
            'count' => 'Available listings: %d.',
            'range' => 'Listed price range eka LKR %s idan LKR %s wenakan.',
            'difference' => 'Price eka athara wenasa LKR %s.',
            'labels' => ['Year', 'Mileage', 'Fuel', 'Transmission', 'Engine', 'Colour', 'Condition', 'Sandahan naha'],
        ],
        'mixed' => [
            'capabilities' => 'ඔයාගේ budget එකට ගැළපෙන වාහන හොයන්න, details බලන්න සහ compare කරන්න මට පුළුවන්.',
            'greeting' => 'D&N Automart වෙත සාදරයෙන් පිළිගනිමු. මොන වගේ vehicle එකක්ද හොයන්නේ?',
            'thanks' => 'ස්තූතියි. තවත් vehicle question එකක් තියෙනවා නම් අහන්න.',
            'clarify_budget' => 'ඔයාගේ budget එක LKR වලින් කීයද? ලක්ෂ හෝ millions වලින් කියන්නත් පුළුවන්.',
            'clarify_vehicle' => 'Check කරන්න ඕන මොන listing එකද?',
            'clarify_preferences' => 'ඔයාට වැඩියෙන් වැදගත් fuel type එක, transmission එක, නැත්නම් budget එකද?',
            'unsupported' => 'ඒ ගැන verified info මා ළඟ නැහැ. D&N Automart sales team එකෙන් අහන්න.',
            'private' => 'Public vehicle listings ගැන උදව් කරන්න පුළුවන්. Customer සහ internal records private.',
            'found' => 'දැනට available වාහන කිහිපයක් මෙන්න.',
            'empty' => 'ඔයාගේ requirements වලට match වෙන available listing එකක් හමු වුණේ නැහැ. Filter එකක් වෙනස් කරලා බලමුද?',
            'unavailable' => 'ඒ වාහනය දැනට available නැහැ.',
            'available' => 'ඒ වාහනය දැනට available.',
            'count' => 'Available listings: %d.',
            'range' => 'Listed price range එක LKR %s සිට LKR %s දක්වා.',
            'difference' => 'Price difference එක LKR %s.',
            'labels' => ['Year', 'Mileage', 'Fuel', 'Transmission', 'Engine', 'Colour', 'Condition', 'සඳහන් නැහැ'],
        ],
    ];

    public static function render(string $language, string $kind, array $results, int $limit, array $attributes = [],
        bool $includePrice = false): array
    {
        $copy = self::COPY[$language];
        $text = [];
        $vehicles = [];
        $detailed = [];
        foreach ($results as [$tool, $data]) {
            switch ($tool) {
                case 'get_vehicle_details':
                    if ($data !== null) {
                        $detailed[$data['id']] = true;
                    }
                    self::add($data === null ? [] : [$data], $vehicles, $text, $copy, $limit);
                    break;
                case 'compare_vehicles':
                    foreach ($data['listings'] as $listing) {
                        if ($listing['vehicle'] === null) {
                            $text[] = $copy['unavailable'];
                        } else {
                            $detailed[$listing['id']] = true;
                            self::add([$listing['vehicle']], $vehicles, $text, $copy, $limit);
                        }
                    }
                    if (count($data['price_differences']) === 1) {
                        $text[] = sprintf($copy['difference'], LkrPrice::display($data['price_differences'][0]['amount']));
                    }
                    break;
                case 'get_vehicle_availability':
                    $text[] = $copy[$data['status'] === 'available' ? 'available' : 'unavailable'];
                    break;
                case 'get_inventory_summary':
                    $text[] = sprintf($copy['count'], $data['count']);
                    // The summary also includes the public price range.
                case 'get_price_range':
                    $text[] = $data['min_price'] === null ? $copy['empty'] : sprintf($copy['range'],
                        LkrPrice::display($data['min_price']), LkrPrice::display($data['max_price']));
                    break;
                case 'get_available_models':
                case 'get_available_brands':
                    $text[] = $data === [] ? $copy['empty'] : implode(', ', array_map(self::safeText(...), $data)) . '.';
                    break;
                case 'search_vehicles':
                case 'get_lowest_priced_vehicles':
                    self::add($data, $vehicles, $text, $copy, $limit);
                    break;
            }
        }
        $listings = [];
        foreach ($vehicles as $id => $vehicle) {
            if (count($vehicles) === 1 && count($attributes) === 1 && isset($detailed[$id])
                && ($sentence = self::factSentence($language, $vehicle, $attributes[0])) !== null) {
                $listings[] = $sentence;
                continue;
            }
            $label = trim(self::safeText(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? '')));
            $line = $label === '' ? self::safeText($vehicle['title']) : $label;
            $fields = $attributes ?: (isset($detailed[$id])
                ? ['price', 'year', 'mileage', 'fuel_type', 'transmission', 'engine_cc', 'color', 'vehicle_condition']
                : ['price']);
            if (($includePrice || count($vehicles) > 1) && !in_array('price', $fields, true)) {
                $fields[] = 'price';
            }
            $labels = array_combine(['year', 'mileage', 'fuel_type', 'transmission', 'engine_cc', 'color', 'vehicle_condition'],
                array_slice($copy['labels'], 0, 7)) + [
                    'registration_year' => $language === 'si' ? 'ලියාපදිංචි වසර' : 'Registration year',
                    'features' => $language === 'si' ? 'අමතර පහසුකම්' : 'Features',
                ];
            foreach ($fields as $field) {
                if ($field === 'availability') {
                    $line .= ' · ' . $copy['available'];
                    continue;
                }
                if ($field === 'price') {
                    $line .= ' — LKR ' . LkrPrice::display($vehicle['price']);
                    continue;
                }
                // The public inventory has no verified registration year or feature list.
                $value = in_array($field, ['registration_year', 'features'], true) ? null : ($vehicle[$field] ?? null);
                $suffix = match ($field) { 'mileage' => ' km', 'engine_cc' => ' cc', default => '' };
                $formatted = $suffix !== '' && is_int($value) ? number_format($value) : self::safeText((string) $value);
                $line .= ' · ' . $labels[$field] . ': ' . ($value === null ? $copy['labels'][7] : $formatted . $suffix);
            }
            $listings[] = $line;
        }
        if ($listings !== []) {
            $text = $attributes !== [] ? [...$listings, ...$text] : [$copy['found'], ...$listings, ...$text];
        }
        return [
            'message' => $kind === 'inventory' ? implode("\n", array_unique($text)) : $copy[$kind],
            'language' => $language,
            'vehicles' => array_values($vehicles),
            'clarificationRequired' => str_starts_with($kind, 'clarify_'),
        ] + ($kind === 'unsupported' ? ['handover' => true] : []);
    }

    private static function add(array $rows, array &$vehicles, array &$text, array $copy, int $limit): void
    {
        if ($rows === []) {
            $text[] = $copy['empty'];
        }
        foreach ($rows as $row) {
            if (count($vehicles) < $limit || isset($vehicles[$row['id']])) {
                $vehicles[$row['id']] = $row;
            }
        }
    }

    private static function safeText(string $text): string
    {
        return trim(preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', $text));
    }
}
