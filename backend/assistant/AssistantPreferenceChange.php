<?php
declare(strict_types=1);

final class AssistantPreferenceChange
{
    private const VALUES = [
        'make' => 'Toyota|Honda|Suzuki|Nissan|Mitsubishi|Mazda|Hyundai|Kia|Subaru|Daihatsu|Isuzu|BMW|Mercedes-Benz',
        'fuel_type' => 'Hybrid|Petrol|Diesel|Electric',
        'transmission' => 'Automatic|Manual',
        'color' => 'White|Black|Silver|Blue|Red|Grey|Gray|Green',
        'vehicle_condition' => 'New|Used',
    ];
    private const FIELDS = [
        'make' => 'brand|make|manufacturer|වෙළඳ නාමය',
        'model' => 'model|මාදිලිය',
        'fuel_type' => 'fuel(?: type)?|ඉන්ධන',
        'transmission' => 'transmission|gearbox|ගියර්',
        'color' => 'colou?r|පාට',
        'vehicle_condition' => 'condition|තත්ත්වය',
        'year' => 'year|manufacturing year|වසර',
        'max_mileage' => 'mileage|ධාවන දුර',
    ];

    public static function interpret(string $message, array $filters): ?array
    {
        $text = trim($message, " \t\r\n.!");
        $text = str_replace('’', "'", $text);
        if (isset($filters['max_price'])
            && preg_match("~^(?:my budget (?:is|can be) flexible|i can (?:stretch|be flexible on) (?:my|the) budget|budget eka flexible)$~iuD", $text)) {
            return ['max_price', 'budget_flex', null];
        }
        foreach (self::FIELDS as $field => $subject) {
            $values = self::VALUES[$field] ?? '(?!)';
            if (in_array($field, ['make', 'model', 'color'], true) && is_string($filters[$field] ?? null)) {
                $values .= '|' . preg_quote($filters[$field], '~');
            }
            $value = "(?:$values)";
            $acceptable = '(?:is (?:also )?(?:fine|acceptable|okay)|(?:unath|unat|wunath) (?:kamak|awlak) naha|(?:kamak|awlak) naha|කමක් නැහැ)';
            $alternative = "(?:$value|(?:anith|wena|other) (?:brands?|colou?rs?|options?)|anith ewa(?:th)?)";
            if (preg_match("~^i prefer ($value)(?: (?:$subject))?,? but (?:i(?:'m| am) open to ($alternative)(?: as well| too)?|($alternative) $acceptable)$~iuD", $text, $m)) {
                $other = $m[2] ?: $m[3];
                $options = preg_match("~^$value$~iuD", $other) && !self::same($m[1], $other)
                    ? [ucfirst(strtolower($m[1])), ucfirst(strtolower($other))] : null;
                return [$field, 'prefer', ucfirst(strtolower($m[1])), $options];
            }
            if (preg_match("~^(?:i prefer ($value)(?:,? but i(?:'m| am) open to ($value))|($value)(?: ekak)? nam hodai,?\s+($alternative) $acceptable)$~iuD", $text, $m)) {
                return [$field, 'prefer', ucfirst(strtolower($m[1] ?: $m[3]))];
            }
            if (preg_match("~^($value) ekak nam hodai$~iuD", $text, $m)) {
                return [$field, 'prefer', ucfirst(strtolower($m[1]))];
            }
            if (preg_match("~^(?:($value) (?:witharak|vitharak) (?:nemei|nemeyi)(?:,? $alternative $acceptable)?|($value) epa kiyala nemei,? $alternative balamu|(?:mata )?($value)(?: ekakma| ekak ma) (?:ona|one) naha|i(?:'m| am) not specifically looking for ($value)|(?:මට )?($value) විතරක් අවශ්‍ය නැහැ)$~iuD", $text, $m)) {
                return [$field, 'relax', ucfirst(strtolower(end($m)))];
            }
            if (preg_match("~^remove (?:my |the )?(?:$subject) restriction$~iuD", $text)) {
                return [$field, 'unrestrict', null];
            }
            if (preg_match("~^(?:any (?:$subject) is fine|(?:$subject)(?: eka| එක)? (?:awlak naha|gana preference ekak naha|ගැන preference එකක් නැහැ)|i (?:don't|do not) mind which (?:$subject) it is)$~iuD", $text)) {
                return [$field, 'clear', null];
            }
            if (preg_match("~^remove (?:my |the )?(?:$subject) preference(?: completely)?$~iuD", $text)) {
                return [$field, 'forget', null];
            }
            if (preg_match("~^(?:anything except ($value) is fine|($value) nam epa)$~iuD", $text, $m)) {
                return [$field, 'exclude', ucfirst(strtolower(end($m)))];
            }
            if (preg_match("~^(?:include ($value) again|($value) epa kiyala nemei,? ($value) ekath balamu)$~iuD", $text, $m)
                && (!isset($m[3]) || self::same($m[2], $m[3]))) {
                return [$field, 'allow', ucfirst(strtolower($m[1] ?: $m[2]))];
            }
            if (preg_match("~^($value) (?:witharai|vitharai) (?:one|ona)$~iuD", $text, $m)) {
                return [$field, 'require', ucfirst(strtolower($m[1]))];
            }
            if (preg_match("~^($value) (?:hari|unath|or) ($value)(?: hari| unath)? (?:kamak naha|awlak naha|balamu|(?:are|is) fine)$~iuD", $text, $m)) {
                return [$field, 'accept', [ucfirst(strtolower($m[1])), ucfirst(strtolower($m[2]))]];
            }
        }
        return null;
    }

    public static function same(mixed $left, mixed $right): bool
    {
        return is_string($left) && is_string($right) && strcasecmp($left, $right) === 0;
    }
}
