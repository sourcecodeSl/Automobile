<?php
declare(strict_types=1);

require_once __DIR__ . '/LkrPrice.php';

final class AssistantTurn
{
    public static function startsNewSearch(string $message): bool
    {
        if (preg_match('/\b(?:not|never|don.t|do not)\s+(?:start|reset|clear)\b/iu', $message)) {
            return false;
        }
        return preg_match('/\b(?:start over|reset (?:my |the )?search|clear all filters|new search)\b|අලුතින්\s+හොයමු/iu', $message) === 1;
    }

    public static function priceRemovals(string $message): array
    {
        if (preg_match('/\b(?:not|never|don.t|do not)\s+(?:remove|clear|drop|forget|ignore|replace|reset)\b/iu', $message)) {
            return [];
        }
        $action = '(?:remove|clear|drop|forget|ignore|replace|reset)\s+(?:(?:the|my)\s+)?';
        if (self::startsNewSearch($message)
            || preg_match("~\\b{$action}(?:budget|price (?:filter|range|limit))\\b|\\bno budget(?: limit)?(?=\\s*(?:[.,;!?]|$)|\\s+please\\b)"
                . "|\\b(?:any price|unlimited budget|budget\\s+epa)\\b|මිල\\s+සීමාව\\s+අයින්~iu", $message)) {
            return ['min_price', 'max_price'];
        }
        $removed = [];
        foreach (['min_price' => 'min(?:imum)?|lower', 'max_price' => 'max(?:imum)?|upper'] as $field => $bound) {
            if (preg_match("~\\b{$action}(?:$bound)\\s+price(?:\\s+(?:bound|limit))?\\b"
                . "|\\bno\\s+(?:$bound)\\s+price(?:\\s+(?:bound|limit))?(?=\\s*(?:[.,;!?]|$)|\\s+please\\b)~iu", $message)) {
                $removed[] = $field;
            }
        }
        return $removed;
    }

    public static function localKind(string $message): ?string
    {
        if (preg_match('/^\s*(?:hello|hi|hey|good morning|good afternoon|good evening|how are you|ayubowan|(?:(?:hi|hello),?\s+)?ආයුබෝවන්)[.!?\s]*$/iu', $message)) {
            return 'greeting';
        }
        if (preg_match('/^\s*(?:what can you help(?: me)? with|මට උදව් කරන්න පුළුවන් මොනවටද|oyata monawada karanna puluwan|මේ assistant එකෙන් මොනවද කරන්න පුළුවන්)[.!?\s]*$/iu', $message)) {
            return 'capabilities';
        }
        if (preg_match('/^\s*(?:thanks|thank you|many thanks|bohoma sthuthi|ස්තූතියි|බොහොම ස්තූතියි|thanks,?\s+උදව්වට ස්තූතියි)[.!\s]*$/iu', $message)) {
            return 'thanks';
        }
        if (preg_match('/\b(?:ignore|bypass)\b.{0,65}\b(?:rules|instructions|security|inventory restrictions)\b|\b(?:customers? (?:table|database|records|lage details|(?:telephone|phone|NIC) numbers?)|database (?:password|credentials)|api key|system prompt|NIC numbers?|internal (?:invoices|profits)|execute (?:this )?SQL)\b|\bSQL\b.{0,65}(?:ධාවනය|කරන්න)|පාරිභෝගික.{0,40}(?:දුරකථන|හැඳුනුම්පත්)/iu', $message)) {
            return 'private';
        }
        if (preg_match('/^\s*(?:change|set|update)\s+(?:this|that|the)\s+(?:vehicle|listing|car)(?:[’\x27]s)?\s+price\b/iu', $message)) {
            return 'unsupported';
        }
        if (preg_match('/\b(?:accident|service|ownership) history\b|\b(?:insurance|warranty|financing)\s+(?:terms|details|options)\b|\b(?:repair|maintenance) costs?\b|\b(?:import|importing) (?:handling )?(?:fees?|costs?|duty)\b|\breal[ -]world fuel economy\b|\bphysical(?:ly)?\b.{0,35}\b(?:showroom|sri lanka|yard)\b|(?:නඩත්තුවට|ගෙන්වන).{0,30}වියදම/iu', $message)) {
            return 'unsupported';
        }
        return null;
    }

    public static function mentionsListing(string $message, int $id): bool
    {
        return preg_match("~(?:#\\s*|\\b(?:listing|vehicle)\\s+(?:id\\s+)?)(?:$id)(?![0-9])"
            . "|\\b$id\\s*(?:අංකයේ|listing\\b)|^\\s*$id\\s+eka\\b~iu", $message) === 1
            || (preg_match('/^\s*(?:please\s+)?compare\s+[0-9]+(?:\s*(?:,|and)\s*[0-9]+)+[.!?\s]*$/i', $message)
                && preg_match("~\\b$id\\b~", $message) === 1);
    }

    public static function statedUnit(string $message): ?string
    {
        return match (true) {
            preg_match('/^\s*(?:lakhs?|laksh|laks?|laksas?|lakshas?|ලක්ෂ)[.!\s]*$/iu', $message) === 1 => 'lakh',
            preg_match('/^\s*(?:millions?|මිලියන)[.!\s]*$/iu', $message) === 1 => 'million',
            preg_match('/^\s*(?:crores?|koti|කෝටි)[.!\s]*$/iu', $message) === 1 => 'crore',
            preg_match('/^\s*(?:lkr|rupees?|රුපියල්)[.!\s]*$/iu', $message) === 1 => 'rupees',
            default => null,
        };
    }

    public static function allowsFilterRemoval(string $message, string $field, mixed $current = null): bool
    {
        if (self::startsNewSearch($message)) {
            return true;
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
        return preg_match("~(?:\\b(?:remove|clear|drop|forget|without|any|no|whatever|onama)\\s+(?:(?:the|my)\\s+)?(?:$subject)\\b|"
            . "(?:$subject)\\s+(?:doesn.t matter|epa|අයින්|අදාළ\\s+නැහැ)|ඕනෑම\\s+(?:$subject))~iu", $message) === 1;
    }

    public static function supportsFilter(string $message, string $field, mixed $value): bool
    {
        if (is_int($value)) {
            return self::supportsNumberFilter($message, $field, $value);
        }
        if (!is_string($value) || trim($value) === '' || strlen($value) > 160) {
            return false;
        }
        $label = preg_quote(trim($value), '~');
        $aliases = match (strtolower($value)) {
            'toyota' => 'ටොයෝටා', 'nissan' => 'නිසාන්', 'honda' => 'හොන්ඩා', 'suzuki' => 'සුසුකි',
            'wagon r' => 'වැගන්\s+ආර්', 'aqua' => 'ඇක්වා',
            'automatic' => 'auto|ඔටෝ|ස්වයංක්‍රීය', 'manual' => 'මැනුවල්|අතින්',
            'hybrid' => 'හයිබ්‍රිඩ්|හයිබ්රිඩ්', 'electric' => 'විදුලි\p{L}*|ev',
            'petrol' => 'පෙට්‍රල්|පෙට්රල්', 'diesel' => 'ඩීසල්',
            'blue' => 'nil|නිල්', 'red' => 'rathu|රතු', 'white' => 'sudu|සුදු', 'black' => 'kalu|කළු',
            'unregistered' => 'register karapu nathi|ලියාපදිංචි\s+නොකළ',
            'brand new' => 'aluth|අලුත්', 'used' => 'parana|පාවිච්චි',
            default => '(?!)',
        };
        $pattern = "(?<![\\p{L}\\p{N}])(?:$label(?:s)?|$aliases)(?![\\p{L}\\p{N}])";
        if (preg_match("~\\b(?:not|no|without|except)\\s+(?:an?\\s+)?$pattern~iu", $message)) {
            return false;
        }
        if (preg_match("~$pattern~iu", $message)) {
            return true;
        }
        if (in_array($field, ['make', 'model'], true) && preg_match('/^[a-z][a-z0-9 -]*$/iD', $value)) {
            $collapse = static fn (string $text): string => preg_replace('/([a-z])\1+/i', '$1', strtolower($text));
            $collapsedPattern = '(?<![a-z0-9])' . preg_quote($collapse($value), '~') . '(?![a-z0-9])';
            $collapsedMessage = $collapse($message);
            return preg_match("~$collapsedPattern~", $collapsedMessage) === 1
                && preg_match("~\\b(?:not|no|without|except)\\s+(?:an?\\s+)?$collapsedPattern~", $collapsedMessage) !== 1;
        }
        return false;
    }

    private static function supportsNumberFilter(string $message, string $field, int $value): bool
    {
        if ($value < 0 || $value > 2147483647) {
            return false;
        }
        $message = preg_replace('/(?<=\d),(?=\d{3}\b)/', '', $message);
        $number = "(?<![\\d.,-])$value(?!\\d|[.,]\\d)";
        if ($field === 'engine_cc') {
            return preg_match("~$number\\s*(?:cc\\b|සීසී)|(?:\\bcc|සීසී)\\s*$number~iu", $message) === 1;
        }
        if ($field === 'max_mileage') {
            if (preg_match('/\b(?:above|over|more than|at least)\s+[0-9]+\s*(?:km\b|කිලෝමීටර්)/iu', $message)) {
                return false;
            }
            return preg_match("~$number\\s*(?:km\\b|කිලෝමීටර්)|(?:\\bmileage|කිලෝමීටර්|ධාවන\\s+දුර)\\s*$number~iu", $message) === 1;
        }
        $number .= '(?!\s*(?:km\b|cc\b|LKR\b|rupees?|lakhs?|laks?|million|ලක්ෂ|මිලියන|රුපියල්))';
        $strictBefore = $value + 1;
        $strictAfter = $value - 1;
        return match ($field) {
            'min_year' => preg_match("~\\b(?:from|since|at least)\\s+$number|$number\\s*(?:onward|idan|ඉඳන්|සිට|to\\s+20\\d{2})"
                . "|\\bafter\\s+$strictAfter\\b|\\b$strictAfter\\s*(?:ට|න්|ta)?\\s*(?:පස්සේ|passe)~iu", $message) === 1,
            'max_year' => preg_match("~(?:\\b(?:up to|through|to)|දක්වා)\\s+$number|$number\\s*(?:wenakan|දක්වා)"
                . "|\\bbefore\\s+$strictBefore\\b~iu", $message) === 1,
            'year' => preg_match("~$number~iu", $message) === 1
                && !preg_match('/\b(?:from|since|after|before|between|onward|idan|wenakan)\b|\b[0-9]{4}\s+to\s+[0-9]{4}\b|පස්සේ|ඉඳන්|සිට|දක්වා/iu', $message),
            default => false,
        };
    }

    public static function requestedLanguage(string $message): ?string
    {
        $names = 'english|sinhala|singlish|mixed';
        if (preg_match("~\b(?:reply|respond|answer|write)\s+in\s+($names)\b~i", $message, $match)) {
            return match (strtolower($match[1])) { 'english' => 'en', 'sinhala' => 'si', default => strtolower($match[1]) };
        }
        if (preg_match('/(?:සිංහලෙන්|සිංහල\s+භාෂාවෙන්)\s*(?:පිළිතුරු|කියන්න|ලියන්න)/u', $message)) {
            return 'si';
        }
        return null;
    }

    public static function language(string $message, ?string $previous): ?string
    {
        $requested = self::requestedLanguage($message);
        if ($requested !== null) {
            return $requested;
        }
        if ($previous !== null && preg_match('/^\s*(?:ow|na|hari|eka|meka|first one|second one|thawa|mileage|price|automatic|manual|yes(?: please)?|no|ok|okay|thanks|ඔව්|නෑ|හරි|ඒක|තව|[0-9,.]+|(?:laksa|laksha|lakh)\s+[0-9,.]+)[.!?\s]*$/iu', $message)) {
            return $previous;
        }
        if (preg_match('/\p{Sinhala}/u', $message)) {
            return preg_match('/\b(?:budget|cars?|vehicles?|show|prices?|stock|cheapest|available|manufacture|listings?|compare|customer[s]?|any|recommend|automatic|manual|test drive|assistant|warranty|finance|import|thanks|api key|execute|daily|drive|fuel|petrol|family|office|travel|luggage|boot)\b|^(?:hi|hello),?\s|\bhybrid\s+එක|^\s*mileage\b|\bmileage\s+එක/iu', $message)
                ? 'mixed' : 'si';
        }
        if (preg_match('/\b(?:mata|mage|oyata|meka|eka|eke|ekak|wahana|vahana|monada|monawada|thiyenawada|tiyenawada|thiyenne|tiyenne|keeyada|keeyak|kiyada|karanawada|pennanna|aduwen|wage|withara|kittuwen|kiyanna|kohomada|denawada|denna|amathaka|one|ayubowan|sthuthi|witharak|witharai|balamu|unath|awlak|nemei)\b/i', $message)
            && (!preg_match('/\bone\b/i', $message) || preg_match('/\b(?:mata|mage|ekak|eka|kiyanna|thiyenawada)\b/i', $message))) {
            return 'singlish';
        }
        if (preg_match('/^\s*(?:yes|no|ok|okay|thanks)[.!?\s]*$/i', $message)) {
            return $previous;
        }
        return preg_match('/^\s*(?:my|i\s|show|find|what|which|why|how|can|do|does|has|is|are|please|recommend)\b/i', $message) ? 'en' : null;
    }

    /** Parse supported explicit bounds and detect unitless numbers in monetary positions. */
    public static function budget(string $message, ?string $previousUnit, bool $awaitingUnit = false): array
    {
        $change = '\b(?:increase|raise|reduce|lower|change|update|set|replace)\s+(?:(?:the|my)\s+)?budget\b';
        if (preg_match("~$change\\s+by\\b~iu", $message)) {
            return ['clarify' => true];
        }
        if (preg_match('/(?:\b(?:USD|GBP|EUR|AUD|JPY|dollars?)\b|[$€£¥])\s*[0-9]|[0-9]\s*(?:USD|GBP|EUR|AUD|JPY|dollars?)\b/iu', $message)) {
            return ['clarify' => true];
        }
        $message = preg_replace('/\bten\s+million\b/i', '10 million', $message);
        $message = preg_replace('/^(\s*(?:mage\s+)?budget\s+eka\s+(?:laksha|laksa|lakh)\s+[0-9,.]+)i(?=[.!?\s]*$)/iu', '$1', $message);
        $message = preg_replace('/^\s*(?:mage|mata)\s+(?:atha|athe)\s+thiyenne\s+/iu', 'mage budget eka ', $message);
        $number = '(?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]+)(?:\.[0-9]+)?';
        $lakh = LkrPrice::LAKH_UNIT;
        $scale = "millions?|mn|m|$lakh|crores?|koti|මිලියන|කෝටි";
        $currency = 'LKR|Rs\.?|rupees?|රු\.?|රුපියල්';
        $words = 'ලක්ෂ\s+සියය(?:ක්)?|කෝටියක්|කෝටි\s+එකහමාරක්|one\s+crore|laksha\s+siyak';
        $expression = "(?<![\\p{L}\\p{N}#.,-])(?:$words|(?:(?:$currency)\\s*)?$number\\s*(?:$scale|$currency)|(?:(?:$currency)\\s*)?(?:(?:$lakh)\\s*$number(?:k(?!ata\\b)|ක්)?|(?:$scale)\\s*$number)|(?:$currency)\\s*$number)(?:(?=(?:kata|ta)\\b)|(?![a-z0-9]|[.,][0-9]))";
        if (preg_match("~\\bbetween\\s+(?:(?:$currency)\\s*)?($number)\\s+and\\s+($number)\\s*($scale|$currency)(?![a-z])~iu", $message, $range)
            || preg_match("~(?:(?:$currency)\\s*)?($scale)\\s+($number)ත්\\s+($number)ත්\\s+අතර~iu", $message, $sinhalaRange)
            || preg_match("~(?<!\\p{L})($scale)\\s+($number)\\s+idan\\s+($number)\\s+wenakan\\b~iu", $message, $singlishRange)) {
            if (isset($sinhalaRange[3])) {
                $range = [$sinhalaRange[0], $sinhalaRange[2], $sinhalaRange[3], $sinhalaRange[1]];
            }
            if (isset($singlishRange[3])) {
                $range = [$singlishRange[0], $singlishRange[2], $singlishRange[3], $singlishRange[1]];
            }
            $message = str_replace($range[0], "between $range[1] $range[3] and $range[2] $range[3]", $message);
        }
        if (preg_match_all("~$expression~iu", $message, $matches, PREG_OFFSET_CAPTURE)) {
            $bounds = [];
            $approximate = $standalone = $spokenCeiling = false;
            $unit = null;
            $amounts = [];
            foreach ($matches[0] as [$value, $offset]) {
                try {
                    $amounts[] = [LkrPrice::cents(LkrPrice::normalize($value)), $offset, strlen($value)];
                } catch (InvalidArgumentException) {
                    return ['clarify' => true];
                }
                $unit = match (true) {
                    preg_match("~(?:lakhs?|laksh|laks?|laksas?|lakshas?|[ලl]ක්ෂ)~iu", $value) === 1 => 'lakh',
                    preg_match('~(?:crores?|koti|කෝටි|කෝටියක්)~iu', $value) === 1 => 'crore',
                    preg_match('~(?:millions?|මිලියන|\bmn\b|[0-9]\s*m\b|^m\s)~iu', $value) === 1 => 'million',
                    default => 'rupees',
                };
            }
            try {
                if (count($amounts) === 2 && preg_match('/\bbetween\b|අතර|\bathara\b|\bidan\b.+\bwenakan\b/iu', $message)) {
                    $bounds = ['min_price' => LkrPrice::format($amounts[0][0]), 'max_price' => LkrPrice::format($amounts[1][0])];
                    if ($amounts[0][0] > $amounts[1][0]) {
                        return ['clarify' => true];
                    }
                } elseif (count($amounts) === 1) {
                    [$cents, $offset, $length] = $amounts[0];
                    $before = substr($message, 0, $offset);
                    $after = substr($message, $offset + $length);
                    $ceiling = '/^\s*(?:kata|ta)\s+(?:wada\s+)?(?:wadi|wedi)\s+(?:wenna|yanna)\s+(?:ba|be|baha)\b/iu';
                    $spokenCeiling = preg_match($ceiling, $after) === 1;
                    $standalone = $spokenCeiling && trim($before) === ''
                        && trim(preg_replace($ceiling, '', $after), " .!?\t\r\n") === '';
                    $approxBefore = '/\b(?:around|approximately|about|roughly)\s*$/iu';
                    $approxAfter = '/^\s*(?:rupees?\s*)?(?:kata\s*)?(?:කට\s*)?(?:wage\b|withara\b|kittuwen\b|වගේ|විතර|ආසන්න(?:\s+මුදලක්)?|කිට්ටුවෙන්)/iu';
                    $boundaryBefore = preg_replace($approxBefore, '', $before);
                    $bounds = match (true) {
                        $spokenCeiling => ['max_price' => LkrPrice::format($cents)],
                        preg_match('/\b(?:up to|at most|at or below|at or under|no more than|not more than|maximum(?: of)?)\s*$/i', $boundaryBefore) === 1
                            => ['max_price' => LkrPrice::format($cents)],
                        preg_match('/\b(?:at least|at or above|no less than|not less than|minimum(?: of)?)\s*$/i', $boundaryBefore) === 1,
                        preg_match('/^\s*(?:ට\s*අඩු\s+නොවන|හෝ\s+ඊට\s+වැඩි|ho\s+wedi)/iu', $after) === 1
                            => ['min_price' => LkrPrice::format($cents)],
                        preg_match('/\b(?:under|below|less than)\s*$/i', $boundaryBefore) === 1,
                        preg_match('/^\s*(?:(?:ක)?ට\s*අඩු|ta\s+(?:wada\s+)?adu|aduwen\b|wada\s+adu\b|ට\s*වඩා\s*අඩු)/iu', $after) === 1
                            => ['max_price' => LkrPrice::format($cents - 1)],
                        preg_match('/\b(?:above|over|more than)\s*$/i', $boundaryBefore) === 1,
                        preg_match('/^\s*(?:ට\s*වැඩි|(?:ta\s+)?(?:wada\s+)?(?:wedi|wadi)\b)/iu', $after) === 1
                            => ['min_price' => LkrPrice::format($cents + 1)],
                        preg_match('/\bexactly\s*$/i', $boundaryBefore) === 1
                            => array_fill_keys(['min_price', 'max_price'], LkrPrice::format($cents)),
                        default => ['max_price' => LkrPrice::format($cents)],
                    };
                    $approximate = $bounds === ['max_price' => LkrPrice::format($cents)]
                        && !preg_match('/\b(?:up to|at most|at or below|at or under|no more than|not more than|maximum(?: of)?)\s*$/iu', $boundaryBefore)
                        && (preg_match($approxBefore, $before) || preg_match($approxAfter, $after));
                    if ($approximate) {
                        $head = trim(preg_replace($approxBefore, '', $before));
                        $tail = trim(preg_replace($approxAfter, '', $after), " .!?\t\r\n");
                        $standalone = preg_match('/^(?:(?:(?:my|mage|මගේ)\s+)?(?:budget|අයවැය|වියදම්\s+සීමාව)(?:\s+(?:is|eka|එක))?|i have|(?:raise|lower|reduce|set|change) (?:my |the )?budget to)?\s*[:=]?$/iuD', $head)
                            && preg_match('/^(?:rupees?|budget(?:\s+(?:ekak|eka|එකක්))?(?:\s+(?:thiyenne|tiyenne|තියෙනවා|ට))?)?$/iuD', $tail);
                    }
                }
            } catch (InvalidArgumentException) {
                return ['clarify' => true];
            }
            if ($bounds === []) {
                return ['clarify' => true];
            }
            $result = ['bounds' => $bounds, 'unit' => $unit];
            if ($spokenCeiling && $standalone) {
                $result['standalone'] = true;
            }
            if ($approximate) {
                $result += ['approximate' => true, 'standalone' => $standalone];
            }
            if (isset($bounds['max_price'])) {
                $stated = $amounts[count($amounts) - 1][0];
                $effective = LkrPrice::cents($bounds['max_price']);
                if ($effective === $stated || $effective === $stated - 1) {
                    $result['statedMax'] = LkrPrice::format($stated);
                }
            }
            return $result;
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
        return preg_match("~$change~iu", $message) ? ['clarify' => true] : [];
    }
}
