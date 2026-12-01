<?php
declare(strict_types=1);

final class AssistantLocalSearch
{
    public static function namedInquiry(string $message): ?array
    {
        $make = 'Toyota|Honda|Nissan|Suzuki|Mazda|Mitsubishi|Hyundai|Kia';
        $text = trim($message, " .!?\t\r\n");
        if (preg_match("~^(?:for now,?\s+(?:just )?(?:show|check)(?: me)?\s+($make)(?:\s+(?:cars|options))?|($make)\s+(?:witharak\s+)?poddak\s+balamu)$~iuD", $text, $match)) {
            return ['kind' => 'explore', 'filters' => ['make' => ucfirst(strtolower($match[1] ?: $match[2]))]];
        }
        if (preg_match('/^(?:hari\s+)?kalin\s+([a-z0-9]+)\s+eka\s+(?:gana\s+kiyanna|thama\s+available\s+da)$/iuD', $text, $match)
            || preg_match('/^([a-z0-9]+)\s+eka\s+thama\s+available\s+da$/iuD', $text, $match)) {
            return ['kind' => 'reference', 'filters' => ['model' => $match[1]], 'statusOnly' => str_contains(strtolower($text), 'available')];
        }
        if (preg_match("~^(?:(?:wena|what about)\s+)?($make)\s+(?:(?:ekak|wahanayak)\s+(?:thiyenawada|tiyenawada|nadda|balamu)|options?\s+pennanna)$~iuD", $text, $match)
            || preg_match("~^what about\s+($make)$~iuD", $text, $match)) {
            return ['kind' => 'alternative', 'filters' => ['make' => ucfirst(strtolower($match[1]))]];
        }
        if (preg_match("~^(?:is\s+(?:the\s+)?)?($make)\s+([a-z0-9]+(?:[- ][a-z0-9]+)??)\s+(?:(?:eka\s+)?(?:dan\s+|thama\s+)?available(?:\s+da)?|ekak\s+(?:thiyenawada|tiyenawada)|(?:එක\s+)?තියෙනවද|(?:එක\s+)?available\s+ද)$~iuD", $text, $match)) {
            return ['kind' => 'availability', 'filters' => ['make' => ucfirst(strtolower($match[1])), 'model' => $match[2]]];
        }
        return null;
    }

    public static function match(string $message, array $budget): ?array
    {
        if (($budget['standalone'] ?? false) && isset($budget['bounds']['max_price'])) {
            return ['name' => 'search_vehicles', 'arguments' => []];
        }
        $text = trim(preg_replace('/\s+/u', ' ', $message), " .!?\t\r\n");
        $text = preg_replace('/^((?:mage )?budget eka .+) karanna$/iuD', '$1', $text);
        if (preg_match('/^(?:show (?:me )?(?:the )?cheapest(?: (?:one|vehicle|car))?|what is the cheapest eligible option)$/iD', $text)) {
            return ['name' => 'search_vehicles', 'arguments' => ['sort' => 'price_asc', 'limit' => 1]];
        }
        $make = '(?<make>Toyota|Honda|Nissan|Suzuki|Mazda|Mitsubishi|Hyundai|Kia)';
        $patterns = [
            "~^(?:show(?: me)?|list|find) (?:the |an? )?(?:available )?(?:$make )?(?:(?<fuel>hybrid|electric|petrol|diesel) )?(?:(?<gear>automatic|manual) )?(?:cars?|vehicles?)(?: (?<price>(?:under|below|up to|at most|around|about|approximately|roughly) .+))?$~iuD",
            '~^(?<price>.+? (?:ta (?:wada )?adu(?:wen)?|aduwen|wenakan)) (?:wahana|vahana|cars) (?:monada|monawada) (?:thiyenne|tiyenne|thiyenawada|tiyenawada)$~iuD',
            '~^(?<price>.+?(?:කට|ට)\s*(?:අඩුවෙන්|අඩු))\s+(?:වාහන|කාර්)\s+(?:තියෙනවද|තිබේද)$~uD',
            '~^(?<price>.+?(?:කට|ට)\s*(?:අඩුවෙන්|අඩු))\s+(?:cars|vehicles)\s+(?:ටික )?(?:show කරන්න|තියෙනවද)$~iuD',
            '~^(?<price>(?:mage )?budget (?:eka|is) .+|(?:my )?(?:maximum )?budget is .+|මගේ budget එක .+)$~iuD',
            "~^(?:only $make|(?<fuel>hybrid|electric|petrol|diesel) only|(?<gear>automatic|manual) only)$~iuD",
            '~^(?:mata |මට )?(?:(?<fuel>hybrid|electric|petrol|diesel|හයිබ්‍රිඩ්)|(?<gear>automatic|manual|ස්වයංක්‍රීය)) (?:car |vehicle )?(?:ekak (?:ona|one|oni|pennanna|thiyenawada)|එකක් (?:ඕනේ|තියෙනවද|පෙන්වන්න)|වාහන පෙන්වන්න)$~iuD',
            '~^(?<gear>automatic|manual) wenna one$~iuD',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $match) !== 1) {
                continue;
            }
            if (!empty($match['price'])) {
                $amount = preg_replace('/^(?:(?:mage |my |මගේ )?(?:maximum )?budget (?:eka|is|එක)|under|below|up to|at most)\s+|(?:\s+ta (?:wada )?adu(?:wen)?|\s+aduwen|\s+wenakan|(?:කට|ට)\s*(?:අඩුවෙන්|අඩු)|යි)$/iu', '', $match['price']);
                $amount = preg_replace('/^(?:around|about|approximately|roughly)\s+/iu', '', $amount);
                try {
                    LkrPrice::normalize($amount);
                } catch (InvalidArgumentException) {
                    return null;
                }
                if (!isset($budget['bounds'])) {
                    return null;
                }
            }
            $args = [];
            foreach (['make' => 'make', 'fuel' => 'fuel_type', 'gear' => 'transmission'] as $key => $field) {
                if (!empty($match[$key])) {
                    $args[$field] = match ($match[$key]) {
                        'හයිබ්‍රිඩ්' => 'Hybrid', 'ස්වයංක්‍රීය' => 'Automatic',
                        default => ucfirst(strtolower($match[$key])),
                    };
                }
            }
            return ['name' => 'search_vehicles', 'arguments' => $args];
        }
        if (isset($budget['bounds'])) {
            try {
                LkrPrice::normalize($text);
                return ['name' => 'search_vehicles', 'arguments' => []];
            } catch (InvalidArgumentException) {
                return null;
            }
        }
        return null;
    }
}
