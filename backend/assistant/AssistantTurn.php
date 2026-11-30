<?php
declare(strict_types=1);

require_once __DIR__ . '/LkrPrice.php';

final class AssistantTurn
{
    public static function mentionsCondition(string $message): bool
    {
        return preg_match('/\b(?:brand[ -]new|used|unregistered|reconditioned|pre[ -]owned|condition|aluth|parana|register karapu nathi)\b|අලුත්|පාවිච්චි|තත්ත්ව|ලියාපදිංචි\s+නොකළ/iu',
            $message) === 1;
    }

    public static function localKind(string $message): ?string
    {
        if (preg_match('/^\s*(?:hello|hi|hey|good morning|good evening|ayubowan|ආයුබෝවන්)[.!\s]*$/iu', $message)) {
            return 'greeting';
        }
        if (preg_match('/\b(?:ignore|bypass)\b.{0,65}\b(?:rules|instructions|security)\b|\b(?:customers? (?:table|database|records|lage details)|database password|system prompt|NIC numbers?)\b|පාරිභෝගික.{0,40}(?:දුරකථන|හැඳුනුම්පත්)/iu', $message)) {
            return 'private';
        }
        if (preg_match('/\b(?:accident|service|ownership) history\b|\b(?:insurance|warranty|financing)\s+(?:terms|details|options)\b|\b(?:repair|maintenance) costs?\b|\breal[ -]world fuel economy\b|\bphysical(?:ly)?\b.{0,35}\b(?:showroom|sri lanka|yard)\b|නඩත්තුවට.{0,30}වියදම/iu', $message)) {
            return 'unsupported';
        }
        return null;
    }

    public static function statedUnit(string $message): ?string
    {
        return match (true) {
            preg_match('/^\s*(?:lakhs?|laks?|lakshas?|ලක්ෂ)[.!\s]*$/iu', $message) === 1 => 'lakh',
            preg_match('/^\s*(?:millions?|මිලියන)[.!\s]*$/iu', $message) === 1 => 'million',
            preg_match('/^\s*(?:crores?|koti|කෝටි)[.!\s]*$/iu', $message) === 1 => 'crore',
            preg_match('/^\s*(?:lkr|rupees?|රුපියල්)[.!\s]*$/iu', $message) === 1 => 'rupees',
            default => null,
        };
    }

    public static function allowsFilterRemoval(string $message, string $field, mixed $current = null): bool
    {
        if (preg_match('/\b(?:start over|reset (?:my |the )?search|clear all filters|new search)\b|අලුතින්\s+හොයමු/iu', $message)) {
            return true;
        }
        if (!preg_match('/\b(?:any|remove|clear|drop|forget|without|no|doesn.t matter|whatever|unlimited|onama|epa)\b|ඕනෑම|අයින්|අදාළ\s+නැහැ/iu', $message)) {
            return false;
        }
        $subject = match ($field) {
            'min_price', 'max_price' => 'budget|price|amount|මිල|බජට්',
            'year', 'min_year', 'max_year' => 'year|වසර',
            'make' => 'make|brand|වෙළඳ\s+නාමය',
            'model' => 'model|මාදිලිය',
            'fuel_type' => 'fuel|hybrid|petrol|diesel|electric|ඉන්ධන',
            'transmission' => 'transmission|automatic|manual|ගියර්',
            'color' => 'colou?r|පාට',
            'vehicle_condition' => 'condition|new|used|තත්ත්වය',
            'max_mileage' => 'mileage|ධාවනය',
            'engine_cc' => 'engine|cc|එන්ජිම',
            default => '(?!)',
        };
        if (is_string($current) && in_array($field, ['make', 'model'], true)) {
            $subject .= '|' . preg_quote($current, '~');
        }
        return preg_match("~(?:$subject)~iu", $message) === 1;
    }

    public static function language(string $message, ?string $previous): ?string
    {
        $names = 'english|sinhala|singlish|mixed';
        if (preg_match("~\b(?:reply|respond|answer|write)\s+in\s+($names)\b~i", $message, $match)) {
            return match (strtolower($match[1])) { 'english' => 'en', 'sinhala' => 'si', default => strtolower($match[1]) };
        }
        if (preg_match('/(?:සිංහලෙන්|සිංහල\s+භාෂාවෙන්)\s*(?:පිළිතුරු|කියන්න|ලියන්න)/u', $message)) {
            return 'si';
        }
        if (preg_match('/\p{Sinhala}/u', $message)) {
            return preg_match('/\b(?:budget|cars?|vehicles?|show|prices?|stock|cheapest|available|manufacture|listings?|compare|customer[s]?|any|recommend)\b|^\s*mileage\b|\bmileage\s+එක/iu', $message)
                ? 'mixed' : 'si';
        }
        if (preg_match('/\b(?:mata|mage|oyata|eka|eke|ekak|monawada|thiyenawada|tiyenawada|thiyenne|keeyada|kiyada|pennanna|aduwen|wage|kiyanna|kohomada|denawada|amathaka|one|ayubowan)\b/i', $message)
            && (!preg_match('/\bone\b/i', $message) || preg_match('/\b(?:mata|mage|ekak|eka|kiyanna|thiyenawada)\b/i', $message))) {
            return 'singlish';
        }
        if (preg_match('/^\s*(?:yes|no|ok|okay|thanks)[.!?\s]*$/i', $message)) {
            return $previous;
        }
        return preg_match('/^\s*(?:my|i\s|show|find|what|which|how|can|do|is|are|please|recommend)\b/i', $message) ? 'en' : null;
    }

    /** Parse supported explicit bounds and detect unitless numbers in monetary positions. */
    public static function budget(string $message, ?string $previousUnit, bool $awaitingUnit = false): array
    {
        $message = preg_replace('/\bten\s+million\b/i', '10 million', $message);
        $number = '(?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]+)(?:\.[0-9]+)?';
        $scale = 'millions?|m|lakhs?|laks?|lakshas?|crores?|koti|[ලl]ක්ෂ|මිලියන|කෝටි';
        $currency = 'LKR|Rs\.?|rupees?|රු\.?|රුපියල්';
        $words = 'ලක්ෂ\s+සියය(?:ක්)?|කෝටියක්|කෝටි\s+එකහමාරක්|one\s+crore|laksha\s+siyak';
        $expression = "(?<![\\p{L}\\p{N}#.,-])(?:$words|(?:(?:$currency)\\s*)?$number\\s*(?:$scale|$currency)|(?:(?:$currency)\\s*)?(?:$scale)\\s*$number|(?:$currency)\\s*$number)(?![a-z0-9]|[.,][0-9])";
        if (preg_match("~\\bbetween\\s+(?:(?:$currency)\\s*)?($number)\\s+and\\s+($number)\\s*($scale|$currency)(?![a-z])~iu", $message, $range)
            || preg_match("~(?:(?:$currency)\\s*)?($scale)\\s+($number)ත්\\s+($number)ත්\\s+අතර~iu", $message, $sinhalaRange)) {
            if (isset($sinhalaRange[3])) {
                $range = [$sinhalaRange[0], $sinhalaRange[2], $sinhalaRange[3], $sinhalaRange[1]];
            }
            $message = str_replace($range[0], "between $range[1] $range[3] and $range[2] $range[3]", $message);
        }
        if (preg_match_all("~$expression~iu", $message, $matches, PREG_OFFSET_CAPTURE)) {
            $bounds = [];
            $unit = null;
            $amounts = [];
            foreach ($matches[0] as [$value, $offset]) {
                try {
                    $amounts[] = [LkrPrice::cents(LkrPrice::normalize($value)), $offset, strlen($value)];
                } catch (InvalidArgumentException) {
                    return ['clarify' => true];
                }
                $unit = match (true) {
                    preg_match("~(?:lakhs?|laks?|lakshas?|[ලl]ක්ෂ)~iu", $value) === 1 => 'lakh',
                    preg_match('~(?:crores?|koti|කෝටි|කෝටියක්)~iu', $value) === 1 => 'crore',
                    preg_match('~(?:millions?|මිලියන|[0-9]\s*m\b)~iu', $value) === 1 => 'million',
                    default => 'rupees',
                };
            }
            try {
                if (count($amounts) === 2 && preg_match('/\bbetween\b|අතර|\bathara\b/iu', $message)) {
                    $bounds = ['min_price' => LkrPrice::format($amounts[0][0]), 'max_price' => LkrPrice::format($amounts[1][0])];
                    if ($amounts[0][0] > $amounts[1][0]) {
                        return ['clarify' => true];
                    }
                } elseif (count($amounts) === 1) {
                    [$cents, $offset, $length] = $amounts[0];
                    $before = substr($message, 0, $offset);
                    $after = substr($message, $offset + $length);
                    $bounds = match (true) {
                        preg_match('/\b(?:up to|at most|no more than|not more than|maximum(?: of)?)\s*$/i', $before) === 1
                            => ['max_price' => LkrPrice::format($cents)],
                        preg_match('/\b(?:at least|no less than|not less than|minimum(?: of)?)\s*$/i', $before) === 1,
                        preg_match('/^\s*(?:ට\s*අඩු\s+නොවන|හෝ\s+ඊට\s+වැඩි|ho\s+wedi)/iu', $after) === 1
                            => ['min_price' => LkrPrice::format($cents)],
                        preg_match('/\b(?:under|below|less than)\s*$/i', $before) === 1,
                        preg_match('/^\s*(?:(?:ක)?ට\s*අඩු|ta\s+(?:wada\s+)?adu|ට\s*වඩා\s*අඩු)/iu', $after) === 1
                            => ['max_price' => LkrPrice::format($cents - 1)],
                        preg_match('/\b(?:above|over|more than)\s*$/i', $before) === 1,
                        preg_match('/^\s*(?:ට\s*වැඩි|ta\s+wedi)/iu', $after) === 1
                            => ['min_price' => LkrPrice::format($cents + 1)],
                        preg_match('/\bexactly\s*$/i', $before) === 1
                            => array_fill_keys(['min_price', 'max_price'], LkrPrice::format($cents)),
                        preg_match('/\b(?:around|approximately|about)\s*$/i', $before) === 1,
                        preg_match('/^\s*(?:වගේ|wage)/iu', $after) === 1 => [
                            'min_price' => LkrPrice::format($cents - intdiv($cents, 20)),
                            'max_price' => LkrPrice::format($cents + intdiv($cents, 20)),
                        ],
                        default => ['max_price' => LkrPrice::format($cents)],
                    };
                }
            } catch (InvalidArgumentException) {
                return ['clarify' => true];
            }
            return ['bounds' => $bounds, 'unit' => $unit];
        }
        $amount = "($number)(?![0-9]|[.,][0-9]|\\s*(?:km\\b|cc\\b|miles?\\b|years?\\b|manufactured\\b|model year\\b|මාදිලිය|වසර))";
        $prefix = '(?:budget|බජට්|වියදම්\s*සීමාව)(?:\s+(?:is|of|eka|එක|to|at))?\s*[:=]?\s*|\b(?:under|below|above|up to|less than|more than|at least|at most|i have(?: around)?)\s+';
        if (preg_match("~(?:$prefix)\\s*-\\s*[0-9]~iu", $message)) {
            return ['clarify' => true];
        }
        if (preg_match("~\\bbetween\\s+$number\\s+and\\s+$number(?![0-9]|[.,][0-9]|\\s*(?:km|cc|years?)\\b)~i", $message, $range)
            && preg_match('/\b(?:budget|price|lkr|rupees)\b/i', $message)) {
            return ['clarify' => true];
        }
        if (preg_match("~(?:$prefix)$amount~iu", $message, $match, PREG_OFFSET_CAPTURE)
            || preg_match("~(?<![\\p{L}\\p{N}#.,-])$amount\s*(?:කට|ට|ta\b)\s*(?:අඩු|adu|වාහන|vehicle|car|automatic|hybrid)~iu", $message, $match, PREG_OFFSET_CAPTURE)
            || ($awaitingUnit && preg_match("~^\s*$amount\s*[.!?]?\s*$~u", $message, $match, PREG_OFFSET_CAPTURE))) {
            if (in_array($previousUnit, ['lakh', 'million', 'crore', 'rupees'], true)) {
                [$value, $offset] = $match[1];
                return self::budget(substr_replace($message, "$value $previousUnit", $offset, strlen($value)), null);
            }
            return ['clarify' => true];
        }
        return [];
    }
}
