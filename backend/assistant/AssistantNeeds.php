<?php
declare(strict_types=1);

require_once __DIR__ . '/AssistantFuelIntent.php';

final class AssistantNeeds
{
    public const SOFT_FOCUS = ['fuel_economy', 'maintenance_cost', 'compact_size', 'first_time_buyer'];
    public const FOCUS_FIELDS = [
        'fuel_economy' => 'fuelSaving', 'maintenance_cost' => 'maintenance',
        'compact_size' => 'compact', 'first_time_buyer' => 'firstTimeBuyer',
    ];

    public static function extract(string $message): array
    {
        $needs = [];
        $numbers = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6,
            'eka' => 1, 'deka' => 2, 'dennai' => 2, 'dennek' => 2, 'thuna' => 3, 'hathara' => 4, 'paha' => 5, 'haya' => 6,
            'එක' => 1, 'දෙක' => 2, 'තුන' => 3, 'හතර' => 4, 'පහ' => 5, 'හය' => 6];
        $count = '(?:1[0-5]|[1-9]|' . implode('|', array_keys($numbers)) . ')';
        $number = static fn (string $value): int => $numbers[strtolower($value)] ?? (int) $value;
        if (preg_match("~(?:\\bfamily (?:of|has)\\s+|\\bfamily eke\\s+|\\bfamily එකේ\\s+|පවුලේ\\s+)($count)(?![0-9])~iu", $message, $match)) {
            $needs['familySize'] = $number($match[1]);
        } elseif (preg_match("~(?:\\b(?:wife|husband|partner)\\s+(?:and|ekai)\\s+)($count)\\s+(?:children|kids)\\b|\\b(?:wife|husband|partner)\\s+ekai\\s+lamai\\s+($count)(?![a-z])~iu", $message, $match)) {
            $needs['familySize'] = 2 + $number($match[1] ?: $match[2]);
        } elseif (preg_match("~\\b(?:room|seats|space) for ($count)\\s+(?:people|passengers)\\b~iu", $message, $match)) {
            $needs['passengers'] = $number($match[1]);
        }
        if (preg_match('/\b(?:per day|daily|each day|every day|dawasakata|dawasata)\b|දවසකට|දිනකට/iu', $message)
            && preg_match_all('/(?<![\d.,-])([1-9]\d{0,2})(?![\d.,])\s*(?:km\b|kilomet(?:er|re)s?\b|කිලෝමීටර්)/iu', $message, $distances) === 1) {
            $needs['dailyKm'] = (int) $distances[1][0];
            $needs['approximateDistance'] = preg_match('/\b(?:about|roughly|around|approximately|withara|wage)\b|විතර|පමණ/iu', $message) === 1;
        } elseif (preg_match('/(?:දවසකට|දිනකට)\s+කිලෝමීටර්\s+([1-9]\d{0,2})(?![\d.,])/u', $message, $match)) {
            $needs['dailyKm'] = (int) $match[1];
            $needs['approximateDistance'] = preg_match('/විතර|පමණ/u', $message) === 1;
        } elseif (preg_match('/\b(?:office|work)\b.{0,45}\b([1-9]\d{0,2})\s*km\b.{0,25}\b(?:each way|yanawa[,\s]+enawa)\b/iu', $message, $match)) {
            $needs['dailyKm'] = 2 * (int) $match[1];
            $needs['approximateDistance'] = false;
        }
        $distance = '(?<![\d.,-])([1-9]\d{0,2}(?:,\d{3})+|[1-9]\d{0,4})(?![\d.,])';
        $km = '(?:km\b|kilomet(?:er|re)s?\b|කිලෝමීටර්)';
        $approx = '(?:about|roughly|around|approximately|withara|wage|විතර|පමණ)';
        foreach ([
            'weekly' => '(?:(?:per|each|every|a)\s+week|weekly|sathiyakata|sathiyata|සතියකට)',
            'monthly' => '(?:(?:per|each|every|a)\s+month|monthly|maseta|masakata|maasayakata|මාසයකට|මාසෙකට)',
        ] as $period => $marker) {
            $pattern = "~(?:$marker)\\s+(?:$approx\\s+)?(?:කිලෝමීටර්\\s+)?$distance(?:ක්|යි)?(?:\\s*$km)?(?:\\s+$approx)?"
                . "|(?:$approx\\s+)?$distance\\s*$km\\s+(?:$approx\\s+)?$marker~iu";
            if (preg_match($pattern, $message, $matches) && preg_match("~$km~iu", $matches[0])) {
                $value = (int) str_replace(',', '', $matches[1] ?: $matches[2]);
                if ($value <= 99999) {
                    $needs[$period . 'Km'] = $value;
                    $needs[$period . 'DistanceApproximate'] = preg_match("~$approx~iu", $matches[0]) === 1;
                }
            }
        }
        if (AssistantFuelIntent::assess($message) === 'preference') {
            $needs['fuelSaving'] = true;
        }
        if (self::ownershipPriorities($message)) {
            $needs['fuelSaving'] = true;
            $needs['maintenance'] = true;
        }
        if (preg_match('/\b(?:we|i|my family)\s+(?:also\s+)?(?:occasionally|sometimes)\s+(?:go on|take|make)\s+long(?:[- ]distance)?\s+(?:trips|drives)\b/iu', $message)) {
            $needs['occasionalLongTrips'] = true;
        }
        foreach ([
            'maintenance' => '/\b(?:low.maintenance|maintenance costs?|service costs?)\b|නඩත්තු/iu',
            'luggage' => '/\b(?:luggage|boot|trunk|cargo space|suitcases)\b|බඩු ඉඩ|ගමන් මලු/iu',
            'comfort' => '/\b(?:comfort|comfortable)\b|සුවපහසු/iu',
            'compact' => '/\b(?:compact|small|podi)\s+(?:(?:economical|fuel-efficient)\s+)?(?:car|vehicle|wahana)\b|පොඩි වාහන/iu',
            'familyUse' => '/\b(?:family|children|kids|lamai)\b|පවුල|ළමයි/iu',
            'childSeat' => '/\b(?:need|use|carry|fit|require\w*)\b.{0,22}\b(?:child|baby|toddler)[ -]seats?\b|\bISOFIX\b.{0,18}\b(?:need|required)\b|ළමා ආසන.{0,15}අවශ්‍ය/iu',
        ] as $key => $pattern) {
            if (preg_match($pattern, $message)) {
                $needs[$key] = true;
            }
        }
        if (preg_match('/\b(?:mainly|mostly|typical(?:ly)?|driv\w*|traffic|travel)\b|ගමන්|ධාවනය/iu', $message)
            && ($environment = self::drivingEnvironment($message)) !== null) {
            $needs['environment'] = $environment;
        }
        return $needs;
    }

    public static function ownershipPriorities(string $message): bool
    {
        return preg_match('/^\s*i\s+(?:want|need|prefer|am looking for|[\x27’]m looking for)\b.{0,60}\b(?:economical|fuel[- ]efficient)\b.{0,35}\blow(?:er)?[- ]maintenance(?: costs?)?\s*[.!]?\s*$/iu', $message) === 1;
    }

    public static function drivingEnvironment(string $message): ?string
    {
        $highway = preg_match('/\bhighways?\b|අධිවේගී/iu', $message);
        $city = preg_match('/\b(?:city|town|urban|stop-and-go)\b|නගර/iu', $message);
        $city = $city || preg_match('/\b(?:mostly|mainly|godakma|wadipura)\b.{0,20}\btraffic\b(?!\s+(?:on|along)\s+(?:the\s+)?highway)/iu', $message);
        return $highway ? ($city ? 'mixed' : 'highway') : ($city ? 'city' : null);
    }

    public static function explanation(string $message): bool
    {
        return preg_match('/^\s*(?:why\b.{0,90}\b(?:recommend|choose|chose|better|this car|this vehicle|that vehicle)|(?:ai|ay)\b.{0,70}\brecommend|(?:meka|eka)\b.{0,45}\bgalapenne\b|මේ වාහනය.{0,45}(?:ඇයි|ගැළපෙන්නේ))/iu', $message) === 1;
    }

    public static function guidance(string $message, array $updates): ?string
    {
        if (($updates['fuelSaving'] ?? false) && !AssistantFuelIntent::hasExplicitFilter($message)) {
            return 'fuel';
        }
        if (preg_match('/\bhybrid\b.{0,35}\b(?:petrol|city driving|work)\b|\b(?:need|worth getting)\s+a hybrid\b/iu', $message)) {
            return 'fuel';
        }
        if (preg_match('/\b(?:check|inspect|look for)\b.{0,60}\bused (?:car|vehicle)\b|\bwhy\b.{0,25}\bmileage\b.{0,15}\bimportant\b/iu', $message)) {
            return 'used';
        }
        if (preg_match('/\b(?:how|what)\b.{0,32}\b(?:choose|look for|consider)\b.{0,25}\bfamily (?:car|vehicle)\b/iu', $message)) {
            return 'family';
        }
        return null;
    }

    public static function explicitGuidance(string $message, ?string $previousTopic): ?string
    {
        $text = trim($message, " .!?\t\r\n");
        if (preg_match('/\bbattery\s+(?:eke\s+)?(?:health|condition|state of health)\b|බැටරි(?:යේ)?\s+තත්ත්වය/iu', $text)
            && preg_match('/^(?:what|how|can|does|is)\b|\b(?:kohomada|kiyada|check karanne)\b|කොහොමද|කීයද/iu', $text)
            && !preg_match('/\b(?:and|also|compare|compare karanna|ekai|saha)\b|සහ|\?/iu', $text)) {
            return 'battery_check';
        }
        if (preg_match('/^what (?:does automatic transmission mean|is (?:an? )?automatic transmission)$/iD', $text)) {
            return 'automatic';
        }
        if (preg_match('/^(?:what are (?:the |its )?(?:downsides|disadvantages)(?: of (?:a |used )?hybrids?)?)$/iD', $text)
            && (in_array($previousTopic, ['fuel', 'hybrid_tradeoffs', 'battery_check'], true) || preg_match('/\bhybrids?\b/i', $text))) {
            return 'hybrid_tradeoffs';
        }
        return null;
    }
}
