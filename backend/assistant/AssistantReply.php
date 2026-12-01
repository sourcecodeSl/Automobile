<?php
declare(strict_types=1);

final class AssistantReply
{
    public const LANGUAGES = ['en', 'si', 'singlish', 'mixed'];
    public const ATTRIBUTES = ['price', 'mileage', 'year', 'fuel_type', 'transmission', 'engine_cc', 'color',
        'vehicle_condition', 'availability', 'registration_year', 'features'];
    public const KINDS = ['inventory', 'greeting', 'clarify_budget', 'clarify_vehicle', 'clarify_preferences', 'unsupported', 'private'];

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
            'found' => 'Here are the matching listings currently marked available.',
            'empty' => 'I couldn’t find an available listing matching those requirements. Would you like to relax one of your filters?',
            'unavailable' => 'Listing #%d is not currently available in the public inventory.',
            'available' => 'Listing #%d is currently marked available in the public inventory.',
            'count' => 'Available listings: %d.',
            'range' => 'Listed price range: LKR %s to LKR %s.',
            'difference' => 'The listed price difference between #%d and #%d is LKR %s.',
            'labels' => ['Year', 'Mileage', 'Fuel', 'Transmission', 'Engine', 'Colour', 'Condition', 'Unknown'],
        ],
        'si' => [
            'greeting' => 'D&N Automart වෙත සාදරයෙන් පිළිගනිමු. ඔබ සොයන්නේ මොන වගේ වාහනයක්ද?',
            'thanks' => 'ඔබට ස්තූතියි. තවත් වාහන පිළිබඳ ප්‍රශ්නයක් තිබේ නම් අහන්න.',
            'clarify_budget' => 'ඔබේ වියදම් සීමාව රුපියල්වලින් කීයද? ලක්ෂ හෝ මිලියනවලින් කියන්නත් පුළුවන්.',
            'clarify_vehicle' => 'මම පරීක්ෂා කරන්න ඕන මොන වාහන දැන්වීමද?',
            'clarify_preferences' => 'ඔබට වඩා වැදගත් ඉන්ධන වර්ගය, ගියර් වර්ගය හෝ මිල සීමාව මොකක්ද?',
            'unsupported' => 'ඒ ගැන තහවුරු කළ තොරතුරු මා ළඟ නැහැ. D&N Automart විකුණුම් කණ්ඩායමෙන් විමසන්න.',
            'private' => 'ප්‍රසිද්ධ වාහන දැන්වීම් ගැන උදව් කරන්න පුළුවන්. පාරිභෝගික සහ ආයතනික වාර්තා පෞද්ගලිකයි.',
            'found' => 'ඔබේ අවශ්‍යතාවලට ගැළපෙන, ලබාගත හැකි ලෙස සඳහන් දැන්වීම් මෙන්න.',
            'empty' => 'ඔබේ අවශ්‍යතාවලට ගැළපෙන ලබාගත හැකි දැන්වීමක් හමු වුණේ නැහැ. සෙවුම් සීමාවක් වෙනස් කරලා බලමුද?',
            'unavailable' => '#%d දැන්වීම දැනට ප්‍රසිද්ධ ලැයිස්තුවේ ලබාගත හැකි ලෙස සඳහන් නැහැ.',
            'available' => '#%d දැන්වීම දැනට ප්‍රසිද්ධ ලැයිස්තුවේ ලබාගත හැකි ලෙස සඳහන් වෙනවා.',
            'count' => 'ලබාගත හැකි දැන්වීම්: %d.',
            'range' => 'සඳහන් මිල පරාසය: රු. %s සිට රු. %s දක්වා.',
            'difference' => '#%d සහ #%d අතර සඳහන් මිල වෙනස රු. %s යි.',
            'labels' => ['වසර', 'ධාවනය', 'ඉන්ධන', 'ගියර්', 'එන්ජිම', 'පාට', 'තත්ත්වය', 'සඳහන් නැහැ'],
        ],
        'singlish' => [
            'greeting' => 'D&N Automart ekata ayubowan! Oyata mona wage vehicle ekakda one?',
            'thanks' => 'Bohoma sthuthi. Thawa wahana prashnayak thiyenawa nam ahanna.',
            'clarify_budget' => 'Oyage budget eka rupiyal keeyada? Laksha hari million walin kiyannath puluwan.',
            'clarify_vehicle' => 'Mona listing eka da check karanna one?',
            'clarify_preferences' => 'Oyata wedagat fuel type eka, transmission eka, nathnam budget eka da?',
            'unsupported' => 'E gana confirm karapu info mage laga naha. D&N Automart sales team eken ahanna.',
            'private' => 'Public vehicle listings gana udaw karanna puluwan. Customer saha internal records private.',
            'found' => 'Oyata galapena, dan available kiyala mark karapu listings mewa.',
            'empty' => 'Oya requirements walata galapena available listing ekak hambune naha. Ekak wenas karala balamuda?',
            'unavailable' => '#%d listing eka dan public inventory eke available kiyala pennanne naha.',
            'available' => '#%d listing eka dan public inventory eke available kiyala pennanawa.',
            'count' => 'Available listings: %d.',
            'range' => 'Listed price range eka LKR %s idan LKR %s wenakan.',
            'difference' => '#%d saha #%d athara listed price wenasa LKR %s.',
            'labels' => ['Year', 'Mileage', 'Fuel', 'Transmission', 'Engine', 'Colour', 'Condition', 'Sandahan naha'],
        ],
        'mixed' => [
            'greeting' => 'D&N Automart වෙත සාදරයෙන් පිළිගනිමු. මොන වගේ vehicle එකක්ද හොයන්නේ?',
            'thanks' => 'ස්තූතියි. තවත් vehicle question එකක් තියෙනවා නම් අහන්න.',
            'clarify_budget' => 'ඔයාගේ budget එක LKR වලින් කීයද? ලක්ෂ හෝ millions වලින් කියන්නත් පුළුවන්.',
            'clarify_vehicle' => 'Check කරන්න ඕන මොන listing එකද?',
            'clarify_preferences' => 'ඔයාට වැඩියෙන් වැදගත් fuel type එක, transmission එක, නැත්නම් budget එකද?',
            'unsupported' => 'ඒ ගැන verified info මා ළඟ නැහැ. D&N Automart sales team එකෙන් අහන්න.',
            'private' => 'Public vehicle listings ගැන උදව් කරන්න පුළුවන්. Customer සහ internal records private.',
            'found' => 'ඔයාගේ requirements වලට match වෙන, available ලෙස mark කරපු listings මෙන්න.',
            'empty' => 'ඔයාගේ requirements වලට match වෙන available listing එකක් හමු වුණේ නැහැ. Filter එකක් වෙනස් කරලා බලමුද?',
            'unavailable' => '#%d listing එක දැනට public inventory එකේ available ලෙස mark කරලා නැහැ.',
            'available' => '#%d listing එක දැනට public inventory එකේ available ලෙස mark කරලා තියෙනවා.',
            'count' => 'Available listings: %d.',
            'range' => 'Listed price range එක LKR %s සිට LKR %s දක්වා.',
            'difference' => '#%d සහ #%d අතර listed price difference එක LKR %s.',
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
                            $text[] = sprintf($copy['unavailable'], $listing['id']);
                        } else {
                            $detailed[$listing['id']] = true;
                            self::add([$listing['vehicle']], $vehicles, $text, $copy, $limit);
                        }
                    }
                    foreach ($data['price_differences'] as $pair) {
                        $text[] = sprintf($copy['difference'], $pair['first_id'], $pair['second_id'], $pair['amount']);
                    }
                    break;
                case 'get_vehicle_availability':
                    $text[] = sprintf($copy[$data['status'] === 'available' ? 'available' : 'unavailable'], $data['id']);
                    break;
                case 'get_inventory_summary':
                    $text[] = sprintf($copy['count'], $data['count']);
                    // The summary also includes the public price range.
                case 'get_price_range':
                    $text[] = $data['min_price'] === null ? $copy['empty'] : sprintf($copy['range'], $data['min_price'], $data['max_price']);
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
            $label = trim(self::safeText(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? '')));
            $line = '#' . $id . ($label === '' ? '' : ' ' . $label);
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
                    $line .= ' · ' . sprintf($copy['available'], $id);
                    continue;
                }
                if ($field === 'price') {
                    $line .= ' — LKR ' . $vehicle['price'];
                    continue;
                }
                // The public inventory has no verified registration year or feature list.
                $value = in_array($field, ['registration_year', 'features'], true) ? null : ($vehicle[$field] ?? null);
                $suffix = match ($field) { 'mileage' => ' km', 'engine_cc' => ' cc', default => '' };
                $line .= ' · ' . $labels[$field] . ': ' . ($value === null ? $copy['labels'][7] : self::safeText((string) $value) . $suffix);
            }
            $listings[] = $line;
        }
        if ($listings !== []) {
            $text = [$copy['found'], ...$listings, ...$text];
        }
        return [
            'message' => $kind === 'inventory' ? implode("\n", array_unique($text)) : $copy[$kind],
            'language' => $language,
            'vehicles' => array_values($vehicles),
            'clarificationRequired' => str_starts_with($kind, 'clarify_'),
        ];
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
