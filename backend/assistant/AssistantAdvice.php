<?php
declare(strict_types=1);

final class AssistantAdvice
{
    public static function intent(string $message): ?array
    {
        $message = trim($message, " \t\r\n.?!");
        $values = [
            'fuel_type' => ['electric', 'diesel', 'petrol', 'hybrid', 'විදුලි'],
            'color' => ['white', 'black', 'red', 'silver', 'blue', 'සුදු', 'කළු', 'රතු'],
            'transmission' => ['manual', 'automatic'],
            'make' => ['toyota', 'honda', 'nissan', 'suzuki'],
            'model' => ['leaf', 'nissan leaf'],
        ];
        $text = strtolower($message);
        if (preg_match('/^petrol is fine, but (hybrid|diesel|electric) is better$/D', $text, $match)) {
            return ['kind' => 'recommend', 'soft' => ['fuel_type' => ucfirst($match[1]), 'avoid_fuel_type' => null], 'browse' => true];
        }
        if (preg_match('/^(electric|diesel|petrol|hybrid|white|black|red|silver|blue)(?: vehicles)? (?:is|are) not my first choice$/D', $text, $match)) {
            $field = in_array($match[1], $values['fuel_type'], true) ? 'fuel_type' : 'color';
            return ['kind' => 'recommend', 'soft' => [$field => null, "avoid_$field" => ucfirst($match[1])], 'browse' => true];
        }
        if (preg_match('/^(?:no|exclude|skip|anything except|show everything except|i do not want|i don.t want) (.+?)(?: (?:cars|vehicles))?$|^(.+?) (?:epa|එපා)(?: (?:cars|වාහන))?$/uD', $text, $match)) {
            $value = $match[1] ?: $match[2];
            foreach ($values as $field => $allowed) {
                if (in_array($value, $allowed, true)) {
                    return ['kind' => 'recommend', 'exclude' => [$field => self::canonical($value)], 'browse' => true,
                        'language' => self::adviceLanguage($text)];
                }
            }
            if (preg_match('/^(?:vehicles|cars) older than (19[0-9]{2}|20[0-9]{2})$/D', $value, $year)) {
                return ['kind' => 'recommend', 'minYear' => (int) $year[1], 'browse' => true];
            }
            if (preg_match('/^(?:no (?:more|less) than|no budget)/', $text) !== 1) {
                return ['kind' => 'unsupported_exclusion'];
            }
        }
        if (preg_match('/^i (?:don.t|do not) mind (.+?)(?: (?:cars|vehicles))? anymore$/D', $text, $match)) {
            foreach ($values as $field => $allowed) {
                if (in_array($match[1], $allowed, true)) {
                    return ['kind' => 'recommend', 'allow' => [$field => self::canonical($match[1])], 'browse' => true];
                }
            }
        }
        if (preg_match('/^(?:forget the colou?r preference|any colou?r is fine)$/D', $text)) {
            return ['kind' => 'recommend', 'soft' => ['color' => null, 'avoid_color' => null], 'browse' => true];
        }
        if (preg_match('/^(?:(?:i )?prefer (.+?)(?: vehicles)?|(.+?) (?:would be nice|is better|(?:colou?r )?ekak nam hodai|පාට වාහනයක් තිබුණොත් හොඳයි|වාහනයක් තිබුණොත් හොඳයි))$/uD', $text, $match)) {
            $value = $match[1] ?: $match[2];
            foreach (['fuel_type', 'color', 'transmission'] as $field) {
                if (in_array($value, $values[$field], true)) {
                    return ['kind' => 'recommend', 'soft' => [$field => self::canonical($value), "avoid_$field" => null], 'browse' => true,
                        'language' => self::adviceLanguage($text)];
                }
            }
        }
        if (preg_match('/^prefer\s+(lower mileage|newer vehicles|lower price)$/iD', $message, $soft)) {
            return self::intent('Recommend options, ' . $soft[1]);
        }
        $makes = 'Toyota|Honda|Nissan|Suzuki|Mazda|Mitsubishi|Hyundai|Kia';
        if (preg_match("/^prefer ($makes)$/iD", $message, $soft)
            || preg_match("/^($makes) (nam hodai|තිබුණොත් හොඳයි|තිබුණොත් okay)$/iuD", $message, $soft)) {
            return ['kind' => 'recommend', 'preferredMake' => $soft[1],
                'language' => match ($soft[2] ?? null) {
                    'nam hodai' => 'singlish', 'තිබුණොත් හොඳයි' => 'si', 'තිබුණොත් okay' => 'mixed', default => 'en',
                }];
        }
        if (preg_match('/^(?:recommend (?:a vehicle|a car|options)|වාහනයක් නිර්දේශ කරන්න|car ekak recommend karanna|වාහනයක් recommend කරන්න)(?<tail>.*)$/iuD', $message, $match)) {
            $tail = trim($match['tail']);
            $priority = null;
            if (preg_match('/(?:^|,\s*)(?:prefer\s+)?(?<priority>lower mileage|newer vehicles|lower price|අඩු ධාවන දුර|අලුත් වාහන|අඩු මිල|adu mileage|aluth vehicles|adu mila|අඩු mileage|newer වාහන)$/iuD', $tail, $preference)) {
                $priority = match (strtolower($preference['priority'])) {
                    'lower mileage', 'අඩු ධාවන දුර', 'adu mileage', 'අඩු mileage' => 'mileage_asc',
                    'newer vehicles', 'අලුත් වාහන', 'aluth vehicles', 'newer වාහන' => 'year_desc',
                    default => 'price_asc',
                };
                $tail = trim(substr($tail, 0, -strlen($preference[0])));
            }
            if ($tail === '' || self::budgetPhrase($tail)
                || preg_match('/^(?:(?:ලක්ෂ|මිලියන|laksha)\s+[0-9,.]+\s*(?:කට|ට| ta)?\s*(?:අඩුවෙන්|අඩු|aduwen))$/iuD', $tail)) {
                return ['kind' => 'recommend', 'sort' => $priority, 'newBudget' => $tail !== ''];
            }
        }
        if (preg_match('/^(?:i need (?:a car|a family car|a first car|a car for commuting|a car for city driving|a car for long trips|a car for business)|පවුලට වාහනයක් ඕන|office yanna car ekak one|පවුලට car එකක් ඕන)$/iuD', $message)) {
            $use = match (true) {
                preg_match('/family|පවුලට/iu', $message) === 1 => 'family',
                preg_match('/first car/i', $message) === 1 => 'first_vehicle',
                preg_match('/commuting|office/i', $message) === 1 => 'commuting',
                preg_match('/city driving/i', $message) === 1 => 'city',
                preg_match('/long trips/i', $message) === 1 => 'long_distance',
                preg_match('/business/i', $message) === 1 => 'business',
                default => 'personal',
            };
            return ['kind' => 'discover', 'use' => $use];
        }
        if (preg_match('/^(?:what is a hybrid(?: vehicle)?|hybrid යනු කුමක්ද|hybrid kiyanne mokakda|hybrid කියන්නේ මොකක්ද)$/iuD', $message)) {
            return ['kind' => 'guidance'];
        }
        if (preg_match('/^(?:i (?:want|would like) to (?:book a test drive|view a vehicle|buy a vehicle)|can (?:i book a test drive|you arrange financing|you offer a discount)|වාහනයක් බලන්න ඕන|test drive ekak book karanna puluwanda|test drive එකක් ගන්න පුළුවන්ද)$/iuD', $message)) {
            return ['kind' => 'handover'];
        }
        if (preg_match('/^(?:compare the first two|compare palaweni dekama|මුල් වාහන දෙක සසඳන්න|මුල් දෙක compare කරන්න)$/iuD', $message)) {
            return ['kind' => 'reference', 'positions' => [0, 1]];
        }
        if (preg_match('/^(?:show me that one|show that listing|ඒ වාහනය පෙන්වන්න|e listing eka pennanna|ඒ listing එක පෙන්වන්න)$/iuD', $message)) {
            return ['kind' => 'reference', 'positions' => [0], 'singleOnly' => true];
        }
        if (preg_match('/^(?:show (?:me )?the (?<english>first|second) (?:one|listing)|(?<first>පළමු වාහනය පෙන්වන්න|palaweni eka pennanna|පළමු listing එක පෙන්වන්න)|(?<second>දෙවැනි වාහනය පෙන්වන්න|deweni eka pennanna|දෙවැනි listing එක පෙන්වන්න))$/iuD', $message, $match)) {
            return ['kind' => 'reference', 'positions' => [(strtolower($match['english'] ?? '') === 'second' || !empty($match['second'])) ? 1 : 0]];
        }
        return null;
    }

    public static function budgetPhrase(string $message): bool
    {
        return preg_match('/^(?:under|below|up to|at most|(?:my )?budget(?: is)?)\s*(?:LKR\s*)?[0-9,.]+\s*(?:lakhs?|millions?|m|lakh|laksha)?$/iD', trim($message, " \t\r\n.?!")) === 1;
    }

    private static function canonical(string $value): string
    {
        return match ($value) {
            'විදුලි' => 'Electric', 'සුදු' => 'White', 'කළු' => 'Black', 'රතු' => 'Red', 'nissan leaf' => 'Leaf',
            default => ucfirst($value),
        };
    }

    private static function adviceLanguage(string $text): string
    {
        if (preg_match('/\p{Sinhala}/u', $text)) {
            return preg_match('/[a-z]/i', $text) ? 'mixed' : 'si';
        }
        return preg_match('/\b(?:epa|ekak|hodai)\b/i', $text) ? 'singlish' : 'en';
    }

    public static function relativeBudget(string $text, ?string $effective, ?string $stated): ?array
    {
        if ($effective === null || $stated === null
            || !preg_match('/^(increase|raise|reduce|lower) (?:my |the )?budget by ((?:LKR\s*)?[0-9][0-9,.]*\s*(?:million(?: rupees)?|lakhs?|rupees)?)[.!?]?$/iD',
                trim($text), $match)) {
            return null;
        }
        try {
            $amount = preg_replace('/(million) rupees$/i', '$1', $match[2]);
            $delta = LkrPrice::cents(LkrPrice::normalize($amount));
            $before = LkrPrice::cents($stated);
            $adjusted = $before + (in_array(strtolower($match[1]), ['reduce', 'lower'], true) ? -$delta : $delta);
            return ['bounds' => ['max_price' => LkrPrice::format($adjusted - ($before - LkrPrice::cents($effective)))],
                'statedMax' => LkrPrice::format($adjusted)];
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public static function hardFilterText(string $message): string
    {
        // Strip only isolated, explicitly optional clauses. Keep clauses with mandatory language intact.
        $clauses = preg_split('/,\s+(?![0-9])|;|\bbut\b/iu', $message);
        return implode(', ', array_filter($clauses, static function (string $clause): bool {
            if (preg_match('/\b(?:only|must|no more than|at least|under|below|up to)\b|පමණක්|විතරයි|අනිවාර්ය/u', $clause)) {
                return true;
            }
            return !preg_match('/^\s*(?:i\s+)?(?:prefer\b|ideally\b)|\b(?:if possible|would be nice)\s*[.!?]*\s*$|තිබුණොත් හොඳයි\s*[.!?]*\s*$|\bnam hodai\s*[.!?]*\s*$/iu', $clause);
        }));
    }

    public static function copy(string $language, string $kind): string
    {
        $copy = match ($kind) {
            'unsupported_exclusion' => ['Which make, model, fuel type, colour, transmission or manufacturing year should I exclude?',
                'ඉවත් කළ යුතු නිෂ්පාදකයා, මාදිලිය, ඉන්ධන වර්ගය, වර්ණය, ගියර් වර්ගය හෝ නිෂ්පාදන වසර කියන්න.',
                'Exclude karanna one make, model, fuel, colour, transmission hari year eka kiyanna.',
                'Exclude කරන්න ඕන make, model, fuel type, colour, transmission හෝ නිෂ්පාදන වසර කියන්න.'],
            'preference' => ['Matches your preference', 'ඔබේ කැමැත්තට ගැළපේ', 'Oyage preference ekata match wenawa', 'ඔබේ preference එකට ගැළපේ'],
            'discover' => ['What is your maximum budget? Include LKR, lakhs or millions. You can also tell me which features matter most.',
                'ඔබේ උපරිම වියදම් සීමාව කීයද? රුපියල්, ලක්ෂ හෝ මිලියන සඳහන් කරන්න. ඔබට වැදගත් පහසුකම්ත් කියන්න.',
                'Maximum budget eka keeyada? LKR, laksha hari million hari kiyanna. Wedagath features th kiyanna.',
                'ඔබේ maximum budget එක කීයද? LKR, ලක්ෂ හෝ million සඳහන් කරන්න. වැදගත් features ටිකත් කියන්න.'],
            'guidance' => ['A hybrid uses an engine and an electric motor. Fuel use varies by model and driving conditions. For a used hybrid, ask about battery condition and service history.',
                'දෙමුහුන් වාහනයක එන්ජිමක් සහ විදුලි මෝටරයක් තිබේ. ඉන්ධන භාවිතය මාදිලිය සහ ධාවන තත්ත්වය අනුව වෙනස් වේ. පාවිච්චි කළ වාහනයක බැටරියේ තත්ත්වය සහ සේවා වාර්තා විමසන්න.',
                'Hybrid ekaka engine ekak saha electric motor ekak thiyenawa. Fuel use eka model eka saha drive karana widiya anuwa wenas wenawa. Used hybrid ekak nam battery condition eka saha service records balanna.',
                'Hybrid වාහනයක engine එකක් සහ electric motor එකක් තියෙනවා. Fuel use එක model එක සහ driving conditions අනුව වෙනස් වෙනවා. Used hybrid එකක් නම් battery condition සහ service records ගැන අහන්න.'],
            'handover' => ['Contact the dealership to discuss next steps and confirm arrangements.',
                'ඉදිරි පියවර සාකච්ඡා කිරීමට සහ කටයුතු තහවුරු කරගැනීමට වාහන අලෙවි ආයතනය අමතන්න.',
                'Next steps katha karanna saha arrangements confirm karanna dealership ekata contact karanna.',
                'ඉදිරි පියවර සාකච්ඡා කර arrangements confirm කරගන්න dealership එක අමතන්න.'],
            'mileage_asc' => ['Lower mileage preference', 'අඩු ධාවන දුර සඳහා ඔබේ කැමැත්ත', 'Adu mileage preference eka', 'අඩු mileage සඳහා ඔබේ preference එක'],
            'year_desc' => ['Newer year preference', 'අලුත් නිෂ්පාදන වසරක් සඳහා ඔබේ කැමැත්ත', 'Aluth year preference eka', 'Newer year සඳහා ඔබේ preference එක'],
            'price_asc' => ['Lower listed price', 'අඩු ලැයිස්තුගත මිල', 'Adu listed price eka', 'අඩු listed price එක'],
            'make' => ['Matches your preferred make', 'ඔබ කැමති නිෂ්පාදකයාගේ වාහනයක්', 'Oya prefer karana make eka', 'ඔබේ preferred make එකට ගැළපේ'],
            'headroom' => ['Below your maximum by LKR %s', 'ඔබේ උපරිම සීමාවට වඩා රුපියල් %sක් අඩුයි', 'Oyage maximum ekata wada LKR %s adui', 'ඔබේ maximum එකට වඩා LKR %s අඩුයි'],
            'at_max' => ['At your maximum budget', 'ඔබේ උපරිම වියදම් සීමාවට සමානයි', 'Oyage maximum budget ekama', 'ඔබේ maximum budget එකට සමානයි'],
            'mileage_difference' => ['Mileage difference between #%d and #%d: %d km.', '#%d සහ #%d අතර ධාවන දුර වෙනස කි.මී. %dයි.',
                '#%d saha #%d athara mileage wenasa %d km.', '#%d සහ #%d අතර mileage වෙනස %d km.'],
            'year_difference' => ['Manufacture year difference between #%d and #%d: %d years.', '#%d සහ #%d අතර නිෂ්පාදන වසරවල වෙනස අවුරුදු %dයි.',
                '#%d saha #%d athara manufacturing year wenasa awurudu %d.', '#%d සහ #%d අතර manufacturing year වෙනස අවුරුදු %dයි.'],
            'empty' => ['Tell me which requirement you would consider changing and I can search again.',
                'වෙනස් කිරීමට කැමති අවශ්‍යතාව කියන්න. මට නැවත සෙවිය හැකියි.',
                'Wenas karanna kamathi requirement eka kiyanna. Ayeth search karanna puluwan.',
                'වෙනස් කරන්න කැමති requirement එක කියන්න. ආයෙත් search කරන්න පුළුවන්.'],
        };
        return $copy[array_search($language, ['en', 'si', 'singlish', 'mixed'], true) ?: 0];
    }
}
