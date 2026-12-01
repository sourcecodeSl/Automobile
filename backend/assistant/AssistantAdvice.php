<?php
declare(strict_types=1);

final class AssistantAdvice
{
    public static function confirmation(string $language, string $focus): string
    {
        return self::copy($language, match ($focus) {
            'fuel_economy' => 'confirm_fuel_focus',
            'maintenance_cost' => 'confirm_maintenance_focus',
            'compact_size' => 'confirm_compact_focus',
            'first_time_buyer' => 'confirm_first_purchase',
        });
    }

    public static function generalGuidance(string $language, string $topic): string
    {
        $copy = [
            'fuel' => [
                'For lower fuel bills, compare real fuel use on roads like yours. A hybrid can recover energy while slowing down, which can help in stop-and-go traffic. On steady highway trips, compare actual consumption rather than assuming a hybrid will cost less. Also compare purchase price and battery condition on used hybrids.',
                'ඉන්ධන වියදම අඩු කරගන්න ඔබ යන මාර්ග වගේ මාර්ගවල සැබෑ ඉන්ධන භාවිතය සසඳන්න. නිතර නවත්වන නගර ගමන්වලදී දෙමුහුන් වාහනයක් වේගය අඩු කරන විට ශක්තිය ආපසු ලබාගන්නවා. අධිවේගී ගමන් සඳහා සැබෑ පරිභෝජනය සසඳන්න. පාවිච්චි කළ දෙමුහුන් වාහනයක බැටරිය සහ මිලත් බලන්න.',
                'Petrol bill eka adu karaganna oyage route eka wage paraka real fuel use eka compare karanna. Traffic eke slow karaddi hybrid ekakata energy tika ayeth ganna puluwan. Highway eke nam hybrid ekakma adui kiyala hithanna epa. Used hybrid ekaka battery condition eka saha ganna mila dekath balanna.',
                'Fuel bill එක අඩු කරගන්න ඔයාගේ route එක වගේ පාරක real fuel use එක compare කරන්න. Stop-and-go traffic වලදී hybrid එකකට වේගය අඩු කරනකොට energy ආපහු ගන්න පුළුවන්. Highway එකේ actual consumption බලන්න. Used hybrid එකක battery condition සහ purchase price එකත් සසඳන්න.',
            ],
            'used' => [
                'Check the service history, verify the recorded mileage against the documents, and arrange an independent inspection. Mileage gives some context about use. Service records and condition also matter.',
                'සේවා වාර්තා බලන්න, ධාවන දුර ලියකියවිලි සමඟ සසඳන්න, ස්වාධීන පරීක්ෂාවක් කරගන්න. ධාවන දුර වගේම සේවා ඉතිහාසය සහ තත්ත්වයත් වැදගත්.',
                'Service records balanna, mileage eka documents ekka compare karanna, independent inspection ekak karaganna. Mileage eka witharak balala condition eka theeranaya karanna epa.',
                'Service records බලන්න, mileage එක documents එක්ක compare කරන්න, independent inspection එකක් කරගන්න. Mileage එක වගේම condition එකත් වැදගත්.',
            ],
            'family' => [
                'Start with the number of people who usually travel, any child seats you need, and the luggage you carry. Check usable seating and boot space in person, then weigh those against your budget and running costs.',
                'සාමාන්‍යයෙන් යන අයගේ ගණන, ළමා ආසන සහ රැගෙන යන බඩු සලකා බලන්න. ආසන සහ බඩු ඉඩ පෞද්ගලිකව පරීක්ෂා කර මිල සහ ධාවන වියදම සසඳන්න.',
                'Samanyen yana aya gana, child seats saha luggage tika balanna. Seats saha boot space wahane baladdi check karala budget ekai running cost ekai compare karanna.',
                'සාමාන්‍යයෙන් යන අයගේ ගණන, child seats සහ luggage එක බලන්න. Seats සහ boot space ඇත්තටම check කරලා budget එකයි running costs එකයි සසඳන්න.',
            ],
            'hybrid_tradeoffs' => [
                'With a used hybrid, check battery condition and compare the purchase price with a similar petrol car. Fuel savings depend on your route and measured consumption. Ask for a diagnostic report if you’re considering a particular vehicle.',
                'පාවිච්චි කළ දෙමුහුන් වාහනයක බැටරියේ තත්ත්වය පරීක්ෂා කර, මිල සමාන පෙට්‍රල් වාහනයක් සමඟ සසඳන්න. ඉන්ධන ඉතිරිය ඔබේ ගමන් මාර්ගය සහ සැබෑ පරිභෝජනය අනුව වෙනස් වේ.',
                'Used hybrid ekak nam battery condition eka balanna. Samana petrol car ekak ekka mila saha oyage route eke real fuel use eka compare karanna. Wahane baladdi battery report ekak illanna.',
                'Used hybrid එකක battery condition එක check කරන්න. ඒ වගේම සමාන petrol car එකක් එක්ක මිලයි ඔයා යන route එකේ actual fuel use එකයි සසඳන්න.',
            ],
            'battery_check' => [
                'The public listings don’t verify hybrid battery health. For the car you plan to inspect, ask for a recent battery diagnostic report and service records. Have an independent technician check it if the report is missing or unclear.',
                'ප්‍රසිද්ධ වාහන දැන්වීම්වලින් දෙමුහුන් බැටරියේ තත්ත්වය තහවුරු කරන්න බැහැ. වාහනය බලන විට අලුත් බැටරි පරීක්ෂණ වාර්තාවක් සහ සේවා වාර්තා ඉල්ලන්න.',
                'Listing eken hybrid battery health eka confirm karanna ba. Wahane baladdi aluth battery diagnostic report ekak saha service records illanna. Report eka pahadili nathnam technician kenekta pennanna.',
                'Listing එකෙන් hybrid battery health එක confirm කරන්න බැහැ. වාහනය බලන වෙලාවේ recent battery report එකයි service records එකයි ඉල්ලන්න.',
            ],
            'automatic' => [
                'An automatic transmission changes gear for you. In stop-and-go traffic, there’s no clutch pedal to operate. On a test drive, check how smoothly it pulls away and shifts.',
                'ස්වයංක්‍රීය ගියර් පද්ධතිය ගියර් මාරු කරනවා. තදබදයේ ක්ලච් පැඩලයක් පාවිච්චි කරන්න අවශ්‍ය නැහැ. පරීක්ෂණ ධාවනයකදී ගමන ආරම්භ කරන හැටි සහ ගියර් මාරුව බලන්න.',
                'Automatic ekaka gears maru wenne wahane system eken. Traffic eke clutch ekak paaganna one naha. Test drive ekedi wahane arambha wenakota saha gear maru weddi smooth da balanna.',
                'Automatic transmission එක ගියර් මාරු කරනවා. Traffic එකේ clutch pedal එකක් පාවිච්චි කරන්න ඕන නැහැ. Test drive එකේ gear මාරුව smooth ද බලන්න.',
            ],
            'maintenance' => [
                'Compare service history, access to parts and a workshop that knows the model. An inspection can help separate routine servicing from repairs the car may already need.',
                'සේවා ඉතිහාසය, අමතර කොටස් ලබාගැනීම සහ මාදිලිය හඳුනන වැඩපොළක් ගැන බලන්න. දැනට අවශ්‍ය අලුත්වැඩියා හඳුනාගන්න පරීක්ෂාවක් කරගන්න.',
                'Service history eka balanna. Parts hoyanna puluwanda saha model eka danna garage ekak thiyenawada kiyala balanna. Inspection ekakin danma repairs one da kiyala danaganna puluwan.',
                'Service history, parts ලැබෙන හැටි සහ model එක දන්න workshop එකක් තියෙනවද බලන්න. Inspection එකකින් දැන් repair අවශ්‍යද කියලා දැනගන්න පුළුවන්.',
            ],
            'first_purchase' => [
                'Start with what the car needs to do on an ordinary day. Set aside part of your total budget for running costs, then check service records and arrange an independent inspection before deciding.',
                'සාමාන්‍ය දවසක වාහනය පාවිච්චි කරන හැටි මුලින් සලකන්න. ධාවන වියදම් සඳහා මුදලක් වෙන් කර සේවා වාර්තා බලන්න. තීරණයට පෙර ස්වාධීන පරීක්ෂාවක් කරගන්න.',
                'Samanya dawasaka wahane use karana widiya mulin balamu. Running costs walata ganak wen karala, service records balanna. Ganna kalin independent inspection ekak karaganna.',
                'සාමාන්‍ය දවසක වාහනය use කරන විදිහෙන් පටන් ගමු. Running costs වලට මුදලක් වෙන් කරලා service records බලන්න. තීරණයට කලින් independent inspection එකක් කරගන්න.',
            ],
        ];
        return $copy[$topic][array_search($language, ['en', 'si', 'singlish', 'mixed'], true) ?: 0];
    }

    public static function profileContext(string $language, array $needs): string
    {
        $parts = [];
        if (isset($needs['familySize'])) {
            $parts[] = sprintf(match ($language) {
                'si' => 'ඔබේ පවුලේ %d දෙනෙක් ඉන්න බව ඔබ සඳහන් කළා.',
                'singlish' => 'Oyage family eke %d denek innawa kiyala kiwwa.',
                'mixed' => 'ඔයාගේ family එකේ %d දෙනෙක් ඉන්නවා කියලා කිව්වා.',
                default => 'You mentioned a family of %d.',
            }, $needs['familySize']);
        }
        if (isset($needs['passengers'])) {
            $parts[] = sprintf(match ($language) {
                'si' => '%d දෙනෙකුට ඉඩ ඕන බව මතකයි.',
                'singlish' => '%d denekta ida one kiyala mathakai.',
                'mixed' => '%d දෙනෙකුට ඉඩ ඕන කියලා මතකයි.',
                default => 'You need room for %d people.',
            }, $needs['passengers']);
        }
        if (isset($needs['dailyKm'])) {
            $parts[] = sprintf(match ($language) {
                'si' => 'දෛනික ගමන සඳහා ඔබ සඳහන් කළ දුර කිලෝමීටර් %dයි.',
                'singlish' => 'Oya daily gamana gana kiwwe %d km kiyala.',
                'mixed' => 'ඔයා daily ගමනට %d km කියලා කිව්වා.',
                default => 'You mentioned %d km for your daily drive.',
            }, $needs['dailyKm']);
        }
        if (isset($needs['monthlyKm'])) {
            $parts[] = sprintf(match ($language) {
                'si' => 'මාසයකට කිලෝමීටර් %sක් යන බවත් සඳහන් කළා.',
                'singlish' => 'Maseta %s km yanawa kiyala kiwwa.',
                'mixed' => 'ඔයා monthly %s km යනවා කියලා කිව්වා.',
                default => ($needs['monthlyDistanceApproximate'] ?? false)
                    ? 'You mentioned driving about %s km a month.' : 'You mentioned driving %s km a month.',
            }, number_format($needs['monthlyKm']));
        }
        if (isset($needs['weeklyKm'])) {
            $parts[] = sprintf(match ($language) {
                'si' => 'සතියකට කිලෝමීටර් %sක් යන බවත් සඳහන් කළා.',
                'singlish' => 'Sathiyakata %s km yanawa kiyala kiwwa.',
                'mixed' => 'ඔයා weekly %s km යනවා කියලා කිව්වා.',
                default => 'You mentioned driving %s km a week.',
            }, number_format($needs['weeklyKm']));
        }
        if (($needs['occasionalLongTrips'] ?? false)) {
            $parts[] = self::copy($language, 'recall_long_trips');
        }
        if (($needs['environment'] ?? null) === 'city') {
            $parts[] = self::copy($language, 'recall_city');
        }
        return implode(' ', $parts);
    }
    public static function lifestyle(string $message): ?array
    {
        $text = trim($message, " .!?\t\r\n");
        $patterns = [
            'en' => '/^(?:can you )?recommend (?:a |one )?(?:car|vehicle) for (?:my )?(?:daily )?(?:office travel|commuting|commuting to work|work) and (?:weekend )?family (?:trips|outings)$/iuD',
            'si' => '/^කාර්යාලයට යන්නත් පවුලේ අය එක්ක ගමන් යන්නත් හොඳ වාහනයක් නිර්දේශ කරන්න$/uD',
            'singlish' => '/^(?:mata )?office yannath family ekka trip yannath (?:hoda|hodha) (?:car|vehicle|wahana) ekak recommend karanna$/iuD',
            'mixed' => '/^මට office යන්නයි family trips යන්නයි හොඳ car එකක් recommend කරන්න$/iuD',
        ];
        foreach ($patterns as $language => $pattern) {
            if (preg_match($pattern, $text)) {
                return ['kind' => 'recommend', 'use' => 'commute_and_family', 'language' => $language];
            }
        }
        if (preg_match('/^(?:can you )?recommend (?:a )?(?:car|vehicle) for (?:daily commuting|(?:long|long-distance) trips|city driving|family use|carrying luggage)$/iuD', $text)) {
            return ['kind' => 'recommend', 'use' => 'practical', 'language' => 'en'];
        }
        if (preg_match('/^(?:can you )?recommend (?:a )?(?:fuel-efficient|low-maintenance) (?:car|vehicle)$/iuD', $text)) {
            return ['kind' => 'recommend', 'use' => 'ownership', 'language' => 'en'];
        }
        if (preg_match('/^is (?:it|that(?: car| vehicle)?) (?:suitable|good) for (?:family (?:use|trips)|(?:daily )?commuting|long trips|city driving)$/iuD', $text)) {
            return ['kind' => 'reference', 'positions' => [0], 'singleOnly' => true, 'use' => 'practical',
                'attributes' => ['fuel_type', 'transmission', 'mileage'], 'language' => 'en'];
        }
        return null;
    }

    public static function lifestyleCopy(string $language, bool $repeat, string $use): array
    {
        if ($use === 'profile') {
            return match ($language) {
                'si' => ['ඔබ සඳහන් කළ අවශ්‍යතා අනුව සලකා බලන්න පුළුවන් වාහන මෙන්න.', 'ආසන ගණන, බඩු ඉඩ සහ සැබෑ ඉන්ධන භාවිතය තහවුරු කර නැහැ. ඔබ වැඩිපුර යන්නේ නගරයේද, අධිවේගී මාර්ගවලද?'],
                'singlish' => ['Oya kiwwa requirements ekka me options balanna puluwan.', 'Seats, luggage space saha real fuel use confirm wela naha. Oya godak yanne town eke traffic ekeda, highway ekeda?'],
                'mixed' => ['ඔයා කිව්ව requirements අනුව මේ options සලකා බලන්න පුළුවන්.', 'Seats, luggage space සහ real fuel use verified නැහැ. ඔයා වැඩිපුර යන්නේ city traffic වලද, highway එකේද?'],
                default => ['Based on what you’ve told me, these are worth shortlisting.', 'Seating, luggage capacity and actual fuel use are unverified. Is most of your driving in town or on the highway?'],
            };
        }
        if ($use === 'ownership') {
            return [$repeat ? 'The next step is to check real running costs.' : 'Here are options to shortlist using the verified listing facts.',
                'Fuel type and mileage can help narrow the list, but I don’t have verified fuel-consumption or maintenance costs. Which one matters most to you?'];
        }
        if ($use === 'practical') {
            return [$repeat ? 'The next step is to check what you actually need on those trips.' : 'Here are options to shortlist for the way you plan to travel.',
                'I don’t have verified seating, luggage, safety, or real-world fuel-use figures. What matters most for your trips?'];
        }
        if ($use === 'general') {
            return match ($language) {
                'si' => ['තහවුරු කළ තොරතුරු අනුව මේ වාහන සලකා බලන්න පුළුවන්.', 'ඔබට වඩාත් වැදගත් මොන අවශ්‍යතාවද?'],
                'singlish' => ['Confirm karapu details anuwa me wahana shortlist karanna puluwan.', 'Oyata wedagathma requirement eka mokakda?'],
                default => ['Verified details අනුව මේ වාහන shortlist කරන්න පුළුවන්.', 'ඔයාට වැඩියෙන් වැදගත් මොන requirement එකද?'],
            };
        }
        return match ($language) {
            'si' => [$repeat ? 'තීරණය කරන්න කලින් පවුලේ ගමන් ගැන පොඩි විස්තරයක් දැනගන්න ඕන.' : 'කාර්යාලයට යන්නත් පවුලේ ගමන්වලටත් මේ වාහන සලකා බලන්න පුළුවන්.',
                'ආසන ගණන, බඩු ඉඩ, ආරක්ෂාව හෝ සැබෑ ඉන්ධන පරිභෝජනය ගැන තහවුරු කළ විස්තර නැහැ. සාමාන්‍යයෙන් කී දෙනෙක් යනවද? බඩු සඳහා කොච්චර ඉඩ ඕනද?'],
            'singlish' => [$repeat ? 'Family trip walata meka galapenawada balanna, podi wistharayak one.' : 'Office gaman saha family trips dekata balanna puluwan option mewa.',
                'Seats, luggage space, safety saha aththatama fuel kochchara yanawada kiyala confirm karapu details naha. Samanyen kee denek yanawada? Luggage walata kochchara ida oneda?'],
            'mixed' => [$repeat ? 'Family trips වලට මේක ගැළපෙනවද බලන්න පොඩි detail එකක් ඕන.' : 'Office ගමන් සහ family trips දෙකටම සලකා බලන්න පුළුවන් options මෙන්න.',
                'Seats, luggage space, safety සහ actual fuel use ගැන verified details නැහැ. සාමාන්‍යයෙන් කී දෙනෙක් යනවද? Luggage වලට කොච්චර ඉඩ ඕනද?'],
            default => [$repeat ? 'The next thing to check is whether it fits the way your family travels.' : 'For commuting and family trips, these are worth a look.',
                'I don’t have verified seating, luggage, safety, or real-world fuel-use figures. How many people usually travel with you, and how much luggage space do you need?'],
        };
    }

    public static function intent(string $message): ?array
    {
        $message = trim($message, " \t\r\n.?!");
        $message = preg_replace('/^(?:hi|hello|hey)[,!]\s+/i', '', $message);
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
        if (preg_match('/^(?:no|not|exclude|skip|anything except|show everything except|i do not want|i don.t want) (.+?)(?: (?:cars|vehicles))?$|^(.+?) (?:epa|එපා)(?: (?:cars|වාහන))?$/uD', $text, $match)) {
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
        if (preg_match('/^prefer\s+(lower mileage|newer vehicles|a newer year|lower price)$/iD', $message, $soft)) {
            return self::intent('Recommend options, ' . (strtolower($soft[1]) === 'a newer year' ? 'newer vehicles' : $soft[1]));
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
        if (self::firstPurchaseOpener($message)) {
            return ['kind' => 'discover', 'use' => 'first_vehicle'];
        }
        if (preg_match('/^(?:i need (?:a car|a family car|a car for commuting|a car for city driving|a car for long trips|a car for business|a (?:vehicle|car) for my family)|පවුලට වාහනයක් ඕන|office yanna car ekak one|පවුලට car එකක් ඕන|(?:mata )?(?:car|vehicle|wahana) ekak (?:one|ona|oni)|මට පවුලේ භාවිතයට වාහනයක් ඕනේ|මට family එකට හොඳ car එකක් ඕනේ)$/iuD', $message)) {
            $use = match (true) {
                preg_match('/family|පවුල/iu', $message) === 1 => 'family',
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
        if (preg_match('/^(?:i (?:want|would like) to (?:book a test drive|view a vehicle|buy a vehicle)|can (?:i book a test drive|you arrange financing|you offer a discount)|වාහනයක් බලන්න ඕන|test drive ekak (?:book karanna|ganna) puluwanda|test drive එකක් ගන්න පුළුවන්ද|(?:finance|leasing) ekak ganna puluwanda|(?:finance|leasing) plan එකක් තියෙනවද|ණයක් ගන්න පුළුවන්ද|how (?:can|do) i contact (?:you|the dealership)|what is (?:your|the dealership.s) (?:phone number|address)|මිල අඩු කරන්න පුළුවන්ද)$/iuD', $message)) {
            return ['kind' => 'handover'];
        }
        if (preg_match('/^(?:compare the first two|compare (?:these|both) vehicles|compare palaweni dekama|මුල් වාහන දෙක සසඳන්න|මුල් දෙක compare කරන්න)$/iuD', $message)) {
            return ['kind' => 'reference', 'positions' => [0, 1]];
        }
        if (preg_match('/^(?:(?:what )?other options(?: do i have)?|show (?:me )?(?:other options|more matching (?:cars|vehicles))|thawa wahana thiyenawada)$/iuD', $message)) {
            return ['kind' => 'alternatives'];
        }
        if (preg_match('/^(?:do you have|show(?: me)?|are there) (?:any )?(?:similar|comparable) (?:cars|vehicles|options) from other (?:brands|makes)$/iuD', $message)) {
            return ['kind' => 'alternatives', 'otherMakes' => true];
        }
        if (preg_match('/^(?:can you )?compare (?:it|this one|that car) with another (?:available )?(?:vehicle|car)$/iuD', $message)) {
            return ['kind' => 'alternatives', 'compare' => true];
        }
        if (preg_match('/^(?:show me that one|show that listing|ඒ වාහනය පෙන්වන්න|e listing eka pennanna|ඒ listing එක පෙන්වන්න)$/iuD', $message)) {
            return ['kind' => 'reference', 'positions' => [0], 'singleOnly' => true];
        }
        if (preg_match('/^(?:show (?:me )?the (?<english>first|second) (?:one|listing)|(?<first>පළමු වාහනය පෙන්වන්න|palaweni eka pennanna|පළමු listing එක පෙන්වන්න)|(?<second>දෙවැනි වාහනය පෙන්වන්න|deweni eka pennanna|දෙවැනි listing එක පෙන්වන්න))$/iuD', $message, $match)) {
            return ['kind' => 'reference', 'positions' => [(strtolower($match['english'] ?? '') === 'second' || !empty($match['second'])) ? 1 : 0]];
        }
        return null;
    }

    public static function listingQuestion(string $message): ?array
    {
        $text = trim($message, " .!?\t\r\n");
        if (preg_match('/^(?:is (?:it|that|that vehicle) (automatic|hybrid)|(?:eka|meka) (automatic|hybrid) da)$/iuD', $text, $match)) {
            $attribute = strtolower($match[1] ?: $match[2]) === 'automatic' ? 'transmission' : 'fuel_type';
            return ['kind' => 'reference', 'positions' => [0], 'singleOnly' => true, 'attributes' => [$attribute]];
        }
        if (preg_match('/^(?:is (?:it|that|that vehicle) (?:still )?available|eka thama thiyenawada|ඒ වාහනය තවම තියෙනවද)$/iuD', $text)) {
            return ['kind' => 'reference', 'positions' => [0], 'singleOnly' => true, 'attributes' => ['availability']];
        }
        $fields = 'mileage|price|year|fuel type|transmission|engine capacity|colour|color|condition|availability';
        $position = null;
        if (preg_match("~^what is (?:the )?($fields) of the (first|second)(?: vehicle| car| one)?$~iuD", $text, $match)) {
            $position = strtolower($match[2]) === 'first' ? 0 : 1;
        } elseif (!preg_match("~^(?:what is (?:its|the) )?($fields)(?: eka (?:keeyada|kiyada)| එක කීයද)?$|^(?:ඒකේ|එහි|ඒ වාහනයේ) (mileage|price|මිල|ධාවන දුර|එන්ජින් ධාරිතාව)(?: එක)? කීයද$~iuD", $text, $match)) {
            return null;
        }
        $attribute = match (strtolower($match[1] ?: $match[2])) {
            'fuel type' => 'fuel_type', 'engine capacity' => 'engine_cc', 'colour' => 'color', 'condition' => 'vehicle_condition',
            'මිල' => 'price', 'ධාවන දුර' => 'mileage', 'එන්ජින් ධාරිතාව' => 'engine_cc',
            default => strtolower($match[1] ?: $match[2]),
        };
        return ['kind' => 'reference', 'positions' => [$position ?? 0], 'singleOnly' => $position === null, 'attributes' => [$attribute]];
    }

    public static function budgetPhrase(string $message): bool
    {
        return preg_match('/^(?:under|below|up to|at most|(?:my )?budget(?: is)?)\s*(?:LKR\s*)?[0-9,.]+\s*(?:lakhs?|millions?|m|lakh|laksha)?$/iD', trim($message, " \t\r\n.?!")) === 1;
    }

    private static function firstPurchaseOpener(string $message): bool
    {
        $opener = 'i (?:(?:need|want) (?:to buy )?(?:a|my) first (?:car|vehicle))'
            . '|i(?: am|[\x27’]m) (?:buying|looking (?:to buy|for)|planning to buy|thinking (?:of|about) buying) my first (?:car|vehicle)'
            . '|(?:mam[ae]|mata) (?:first[ -]time|palaweni parata) (?:car|wahana|vehicle) ekak (?:ganna (?:balann[eé]|hithanne)|ganna one|balanawa)'
            . '|(?:මම|මට) පළමු වතාවට (?:වාහනයක්|කාර් එකක්|car එකක්) ගන්න (?:බලන්නේ|හිතන්නේ|ඕනේ)';
        $help = '(?:(?:can|could|would) you |please )(?:help me (?:find|choose|pick) (?:something suitable|a (?:suitable )?(?:car|vehicle))'
            . '|(?:suggest|recommend) (?:something suitable|a (?:suitable )?(?:car|vehicle)))';
        // Accept a general request for help. Leave specific requirements on the normal routing path.
        return preg_match("~^(?:(?:hi|hello|hey)[,.!]?\s+)?(?:$opener)(?:[.!?,]\s+$help)?$~iuD", $message) === 1;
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
        $text = trim($text, " .!?\t\r\n");
        if (preg_match('/^(?:actually,?\s+)?(increase|raise|reduce|lower) (?:my |the )?budget by (.+)$/iD', $text, $match)) {
            $decrease = in_array(strtolower($match[1]), ['reduce', 'lower'], true);
            $amount = preg_replace('/(million|lakhs?) rupees$/i', '$1', $match[2]);
        } elseif (preg_match('/^(?:budget eka\s+)?((?:lakhs?|laksha|laksa|million|koti|crore)\s+[0-9][0-9,.]*)(?:kin|k)?\s+(adu|wedi)\s+karanna$/iuD', $text, $match)) {
            $decrease = strcasecmp($match[2], 'adu') === 0;
            $amount = $match[1];
        } elseif (preg_match('/^(?:මගේ\s+)?(?:අයවැය|මිල සීමාව)\s+((?:ලක්ෂ|මිලියන|කෝටි)\s+[0-9][0-9,.]*)කින්\s+(අඩු|වැඩි)\s+කරන්න$/uD', $text, $match)) {
            $decrease = $match[2] === 'අඩු';
            $amount = $match[1];
        } else {
            return null;
        }
        if ($effective === null || $stated === null) {
            return ['clarify' => true];
        }
        try {
            $delta = LkrPrice::cents(LkrPrice::normalize($amount));
            $before = LkrPrice::cents($stated);
            $adjusted = $before + ($decrease ? -$delta : $delta);
            return ['bounds' => ['max_price' => LkrPrice::format($adjusted - ($before - LkrPrice::cents($effective)))],
                'statedMax' => LkrPrice::format($adjusted), 'relative' => true];
        } catch (InvalidArgumentException) {
            return ['clarify' => true];
        }
    }

    public static function recall(string $message, string $language, array $state): ?string
    {
        $topic = match (true) {
            preg_match('/(?:\b(?:my|mage)\b.{0,24}\bbudget\b|මගේ\s+(?:අයවැය|මිල සීමාව|budget)).{0,35}(?:\b(?:remember|keeyada|mathakada)\b|මතකද|කීයද)|^what(?: is|.s) my (?:updated |current )?budget\b|^do you remember my budget\b/iu', $message) === 1 => 'budget',
            preg_match('/(?:\b(?:maseta|per month|monthly)\b.{0,25}\b(?:kochchara|drive)\b|\bhow (?:far|much) do i drive\b|මාසයකට.{0,30}(?:කීයක්|කොච්චර))/iu', $message) === 1
                && preg_match('/[?]|\bkochchara\b|කීයක්|කොච්චර/u', $message) === 1 => 'travel',
            preg_match('/^\s*(?:what|which)\b.{0,28}\b(?:preferred (?:brand|make)|(?:brand|make)\b.{0,45}\bprefer\b)|^\s*am i only interested in\b/iu', $message) === 1 => 'brand',
            preg_match('/^\s*(?:what|which)\b.{0,28}\btransmission\b.{0,40}\bprefer\b|^\s*is (?:manual|automatic) transmission acceptable to me/iu', $message) === 1 => 'transmission',
            preg_match('/^\s*what (?:are|were) my family requirements\b/iu', $message) === 1 => 'family',
            preg_match('/^\s*(?:(?:dan\s+)?mage\s+requirements\s+monawada|what (?:are|were) (?:all )?my (?:current )?(?:requirements|preferences|priorities)(?: now)?|what (?:are|were) all the requirements i[\x27’]ve given you(?: so far)?|what have i told you(?: so far)?|summari[sz]e everything (?:we discussed|i[\x27’]ve told you)|මගේ\s+(?:අවශ්‍යතා|requirements)\s+මොනවාද)[.!?\s]*$/iuD', $message) === 1 => 'profile',
            default => null,
        };
        if ($topic === null) {
            return null;
        }
        return self::profileAnswer($language, $state, $topic);
    }

    public static function profileAnswer(string $language, array $state, string $topic = 'profile'): string
    {
        $needs = $state['needs'] ?? [];
        $parts = [];
        $ceiling = $state['filters']['max_price'] ?? null;
        if (in_array($topic, ['profile', 'budget'], true) && $ceiling !== null) {
            $parts[] = sprintf(self::copy($language, 'recall_budget'),
                LkrPrice::display($state['statedMax'] ?? $ceiling));
        }
        if (in_array($topic, ['profile', 'travel', 'family'], true)) {
            $details = self::profileContext($language, match ($topic) {
                'travel' => array_intersect_key($needs, array_fill_keys(['dailyKm', 'weeklyKm', 'monthlyKm', 'monthlyDistanceApproximate'], true)),
                'family' => array_intersect_key($needs, array_fill_keys(['familySize', 'passengers', 'occasionalLongTrips'], true)),
                default => $needs,
            });
            if ($details !== '') {
                $parts[] = $details;
            }
        }
        foreach (['brand' => 'make', 'transmission' => 'transmission'] as $category => $field) {
            if ($topic !== 'profile' && $topic !== $category) {
                continue;
            }
            $required = $state['filters'][$field] ?? null;
            $preferred = $field === 'make' ? ($state['preferredMake'] ?? null) : ($state['soft'][$field] ?? null);
            if ($required !== null) {
                $parts[] = sprintf(self::copy($language, 'recall_required'), $required);
            } elseif ($preferred !== null) {
                $parts[] = sprintf(self::copy($language, 'recall_preferred'), $preferred);
            }
            $alternatives = array_filter($state['acceptedOptions'][$field] ?? [],
                static fn ($option) => $preferred === null || strcasecmp($option, $preferred) !== 0);
            if ($required === null && $alternatives !== []) {
                $parts[] = sprintf(self::copy($language, 'recall_acceptable'), implode(', ', $alternatives));
            }
        }
        if ($topic === 'profile' && ($needs['fuelSaving'] ?? false)) {
            $parts[] = self::copy($language, 'recall_fuel');
        }
        if ($topic === 'profile' && ($needs['maintenance'] ?? false)) {
            $parts[] = self::copy($language, 'recall_maintenance');
        }
        if ($topic === 'profile' && ($needs['firstTimeBuyer'] ?? false)) {
            $parts[] = self::copy($language, 'recall_first_car');
        }
        return $parts === [] ? self::copy($language, 'recall_empty') : implode(' ', $parts);
    }

    public static function monthlyFuelEstimate(string $message, string $language, array $needs, array &$assumptions): ?string
    {
        $start = preg_match('/\b(?:calculate|estimate)\b.{0,32}\b(?:fuel|petrol)\b|\b(?:fuel|petrol)\s+(?:cost|expense)\b.{0,32}\bcalculate\b/iu', $message);
        $hypothetical = preg_match('/\b(?:assum\w*|hypothetical|estimate|if|hithuwoth|hithamu|unoth)\b|හිතමු|ඇස්තමේන්තු/iu', $message);
        $active = $assumptions['active'] ?? false;
        $annual = $active && preg_match('/\b(?:annual|yearly|per year|awuruddakata)\b|අවුරුද්දකට/iu', $message);
        $followUp = $active && preg_match('/\b(?:maseta|monthly|per month)\b.{0,38}\b(?:petrol|fuel|travel|keeyak)\b/iu', $message);
        if ($active && preg_match('/\b(?:calculation|estimate)\b.{0,58}\bactual\b|\bactual\b.{0,58}\b(?:calculation|estimate)\b/iu', $message)) {
            return self::copy($language, 'estimate_not_verified');
        }
        if (!$start && !$hypothetical && !$annual && !$followUp) {
            return null;
        }
        if (preg_match('/(?<![\d.,-])([1-9]\d{0,2}(?:\.\d{1,2})?)\s*km\s*(?:\/\s*l\b|per\s+lit(?:re|er)\b)/iu', $message, $economy)
            || preg_match('/\blit(?:re|er)\s+ekakata\s+([1-9]\d{0,2}(?:\.\d{1,2})?)\s*km\b/iu', $message, $economy)) {
            $assumptions['economy'] = $economy[1];
        }
        if (preg_match('/\b(?:LKR|Rs\.?)\s*([1-9]\d{0,3}(?:\.\d{1,2})?)\s*(?:\/\s*l\b|per\s+lit(?:re|er)\b)/iu', $message, $price)
            || (preg_match('/\b(?:petrol|fuel)\b.{0,24}\blit(?:re|er)\b/iu', $message)
                && preg_match('/\b(?:LKR|Rs\.?)\s*([1-9]\d{0,3}(?:\.\d{1,2})?)(?![\d.,])/iu', $message, $price))) {
            $assumptions['price'] = $price[1];
        }
        if ($economy === [] && $price === [] && !$start && !$annual && !$followUp
            && !preg_match('/\bestimate\b.{0,20}\b(?:calculate|fuel)\b/iu', $message)) {
            return null;
        }
        $assumptions['active'] = true;
        $distance = AssistantNeeds::extract($message)['monthlyKm'] ?? null;
        if ($distance === null && preg_match('/\bmonthly (?:travel|distance)\s*(?::|eka|is)?\s*([1-9]\d{0,2}(?:,\d{3})|[1-9]\d{0,4})\s*km\b/i', $message, $km)) {
            $distance = (int) str_replace(',', '', $km[1]);
        }
        if ($distance !== null) {
            $assumptions['monthlyKm'] = $distance;
        }
        $distance ??= $assumptions['monthlyKm'] ?? $needs['monthlyKm'] ?? null;
        if (!is_int($distance) || $distance < 1 || $distance > 99999) {
            return self::copy($language, 'estimate_ask_distance');
        }
        if (!isset($assumptions['economy'], $assumptions['price'])) {
            return self::copy($language, isset($assumptions['economy']) ? 'estimate_ask_price' : 'estimate_ask_economy');
        }
        $scaledEconomy = LkrPrice::cents(LkrPrice::normalize('LKR ' . $assumptions['economy']));
        $priceCents = LkrPrice::cents(LkrPrice::normalize('LKR ' . $assumptions['price']));
        $round = static fn (int $value): int => intdiv($value + intdiv($scaledEconomy, 2), $scaledEconomy);
        if ($annual) {
            return sprintf(self::copy($language, 'annual_fuel_estimate'),
                LkrPrice::display(LkrPrice::format($round(12 * $distance * $priceCents * 100))));
        }
        return sprintf(self::copy($language, 'monthly_fuel_estimate'), number_format($distance), $assumptions['economy'],
            $assumptions['price'], LkrPrice::display(LkrPrice::format($round($distance * 10000))),
            LkrPrice::display(LkrPrice::format($round($distance * $priceCents * 100))));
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
            'primary_shortlist' => ['I’d start with the %s.',
                'මුලින් %s එක බලමු.', 'Mulin %s eka balamu.', 'මුලින් %s එක බලමු.'],
            'recall_first_car' => ['This is your first car.', 'මේ ඔබේ පළමු වාහනයයි.', 'Me oyage palaweni car eka.', 'මේ ඔයාගේ first car එක.'],
            'recall_long_trips' => ['You sometimes take long trips.', 'ඔබ ඉඳහිට දුර ගමන් යනවා.', 'Oya samahara welawata dura gaman yanawa.', 'ඔයා ඉඳහිට long trips යනවා.'],
            'recall_city' => ['You mainly drive in city traffic.', 'ඔබ වැඩිපුර ධාවනය කරන්නේ නගර තදබදයේ.', 'Oya godakma yanne town traffic eke.', 'ඔයා වැඩිපුර යන්නේ city traffic එකේ.'],
            'recall_maintenance' => ['Lower maintenance costs matter to you.', 'අඩු නඩත්තු වියදම ඔබට වැදගත්.', 'Adu maintenance cost oyata wedagath.', 'අඩු maintenance cost ඔයාට වැදගත්.'],
            'recall_required' => ['You require %s.', 'ඔබට %s අනිවාර්යයි.', '%s oyata aniwaryai.', 'ඔයාට %s අනිවාර්යයි.'],
            'recall_preferred' => ['You prefer %s and are open to other options.', 'ඔබ %s කැමතියි. වෙනත් විකල්පත් සලකා බලනවා.', 'Oya %s walata kamathi, anith optionsuth balanna puluwan.', 'ඔයා %s කැමතියි. අනිත් options ටිකත් බලන්න පුළුවන්.'],
            'recall_acceptable' => ['%s is acceptable too.', '%s ද සලකා බලන්න පුළුවන්.', '%s unath kamak naha.', '%s වුණත් කමක් නැහැ.'],
            'ownership_priorities' => ['I’ll keep fuel economy and lower maintenance costs in mind. For a used car, compare fuel use on roads like yours and check the service records and upcoming maintenance.',
                'ඉන්ධන හා නඩත්තු වියදම් ගැන සලකා බලමු. පාවිච්චි කළ වාහනයක සේවා වාර්තා සහ ඉදිරි නඩත්තුව පරීක්ෂා කරන්න.',
                'Fuel use saha maintenance cost deka balamu. Used car ekaka service records saha issarahata karanna thiyena maintenance balanna.',
                'Fuel use සහ maintenance cost දෙකම බලමු. Used car එකක service records සහ ඉදිරි maintenance බලන්න.'],
            'expanded_make_single' => ['I checked across brands. The %s is the only available listing that fits what you’re looking for right now.',
                'වෙනත් වෙළඳ නාමත් බැලුවා. දැනට ඔබේ අවශ්‍යතාවලට ගැළපෙන එකම දැන්වීම %s.',
                'Anith brandsuth baluwa. Danata oyage awashya dewalata galapenne %s eka witharai.',
                'අනිත් brands ටිකත් බැලුවා. දැනට ඔයාගේ අවශ්‍යතාවලට ගැළපෙන එකම option එක %s.'],
            'preference_relax' => ['Got it. I’ll consider other options alongside %s.',
                'හරි. %s එක්ක වෙනත් විකල්පත් බලමු.', 'Hari, %s ekath ekka anith optionsuth balamu.',
                'හරි, %s එක්ක අනිත් options ටිකත් බලමු.'],
            'preference_prefer' => ['I’ll put %s first and keep other options open.',
                '%s මුලින් බලමු. වෙනත් විකල්පත් සලකා බලමු.', '%s mulin balamu. Anith optionsuth balanna puluwan.',
                '%s මුලින් බලමු. අනිත් options ටිකත් සලකා බලමු.'],
            'preference_require' => ['I’ll limit this search to %s.',
                'මේ සෙවුමේ %s විතරක් බලමු.', 'Hari, me search ekata %s witharak balamu.', 'හරි, මේ search එකට %s විතරක් බලමු.'],
            'preference_exclude' => ['I’ll leave %s out of the search.',
                '%s අයින් කරලා බලමු.', '%s nathuwa balamu.', 'හරි, search එකෙන් %s අයින් කරමු.'],
            'preference_allow' => ['I’ll include %s again.',
                '%s ආයෙත් සලකා බලමු.', '%s ayeth balamu.', '%s ආයෙත් consider කරමු.'],
            'preference_budget_flex' => ['I’ll keep your current budget for now. What is the highest amount you’d be comfortable spending?',
                'දැනට තියෙන අයවැය තියාගමු. වියදම් කරන්න කැමති උපරිම මුදල කීයද?',
                'Danata thiyena budget ekama thiyagamu. Oya wiyadam karanna kamathi maximum eka keeyada?',
                'දැනට තියෙන budget එක තියාගමු. වියදම් කරන්න කැමති maximum එක කීයද?'],
            'preference_accept' => ['I’ll consider both options (%s).',
                'විකල්ප දෙකම (%s) බලමු.', 'Options dekama (%s) balamu.', 'Options දෙකම (%s) බලමු.'],
            'preference_clear', 'preference_forget', 'preference_unrestrict' => ['Got it. I’ll keep that choice open.',
                'හරි. ඒ තේරීම විවෘතව තියමු.', 'Hari, e gana thawa options balamu.', 'හරි, ඒ choice එක open තියමු.'],
            'alternative_conflict' => ['Your current search is limited to %s. Should I check %s as an alternative?',
                'දැනට සෙවුම %s සඳහා සීමා වෙලා. විකල්පයක් විදිහට %s බලමුද?',
                'Dan search eka %s walata seema wela. Alternative ekak widiyata %s balamu da?',
                'දැනට search එක %s වලට සීමා වෙලා. Alternative එකක් විදිහට %s බලමුද?'],
            'alternative_empty' => ['I couldn’t find an available %s that fits what you’re looking for.',
                'දැනට ඔබේ සීමාවලට ගැළපෙන %s වාහනයක් හමු වුණේ නැහැ.',
                'Oyata galapena available %s ekak hambune naha.',
                'ඔයාට ගැළපෙන available %s එකක් හමු වුණේ නැහැ.'],
            'named_unverified' => ['I couldn’t find an available %s in the public listings. Its current status is unverified.',
                'ප්‍රසිද්ධ දැන්වීම්වල ලබාගත හැකි %s එකක් හමු වුණේ නැහැ. දැනට තත්ත්වය තහවුරු කර නැහැ.',
                'Public listings wala available %s ekak hambune naha. Dan status eka confirm karanna ba.',
                'Public listings වල available %s එකක් හමු වුණේ නැහැ. දැනට status එක confirm කරන්න බැහැ.'],
            'named_available' => ['The public inventory currently lists a %s as available.',
                'ප්‍රසිද්ධ ලැයිස්තුවේ %s එකක් දැනට ලබාගත හැකි ලෙස සටහන් වෙනවා.',
                'Public inventory eke %s ekak danata available kiyala thiyenawa.',
                'Public inventory එකේ %s එකක් දැනට available කියලා තියෙනවා.'],
            'named_multiple' => ['More than one %s is listed as available. Which listing would you like me to check?',
                '%s දැන්වීම් එකකට වඩා තියෙනවා. මොන දැන්වීමද බලන්න ඕනේ?',
                '%s listings ekakata wada thiyenawa. Monawa da balanna one?',
                '%s listings එකකට වඩා තියෙනවා. මොන listing එකද බලන්න ඕනේ?'],
            'luggage_acknowledged' => ['I’ll keep luggage room in mind. Check whether your usual bags fit with the rear seats upright.',
                'බඩු ඉඩත් සලකා බලන්නම්. පසුපස ආසන කෙළින් තබා ඔබේ බෑග් ගැළපෙනවාද බලන්න.',
                'Luggage ida mathaka thiyagannam. Rear seats kelin thiyala oya geniyana bags fit da balanna.',
                'Luggage ඉඩත් සලකා බලන්නම්. Rear seats කෙළින් තියලා ඔයාගේ bags fit ද බලන්න.'],
            'transmission_preference_saved' => ['I’ll give options with your preferred transmission priority.',
                'ඔබ කැමති ගියර් වර්ගයට මුල් තැන දෙන්නම්.',
                'Oya kamathi transmission type ekata mul thena dennam.',
                'ඔයා කැමති transmission එකට මුල් තැන දෙන්නම්.'],
            'fuel_unverified_reference' => ['Actual km/L is not verified in our inventory. Compare measured fuel use on roads like yours.',
                'සැබෑ කි.මී./ලීටර් අගය තහවුරු කර නැහැ. ඔබ යන මාර්ග වගේ මාර්ගවල මැනපු ඉන්ධන භාවිතය සසඳන්න.',
                'Actual km/L eka listing walin confirm wela naha. Oya yana parawal wage route ekaka mana balapu fuel use eka balanna.',
                'Actual km/L එක listings වලින් verify වෙලා නැහැ. ඔයා යන route එක වගේ පාරක මැනපු fuel use එක බලන්න.'],
            'annual_fuel_estimate' => ['At the same distance and assumptions every month, estimated annual fuel cost is LKR %s.',
                'එම උපකල්පන අනුව වාර්ෂික ඉන්ධන වියදම රු. %sක් පමණ වේ.',
                'Hama masema e dura saha assumptions ekama nam, awuruddakata LKR %s wage yanawa.',
                'හැම මාසෙම ඒ දුර සහ assumptions එකම නම්, අවුරුද්දකට LKR %sක් වගේ යනවා.'],
            'estimate_not_verified' => ['That is a hypothetical estimate based on your inputs. The listing does not verify that fuel economy or fuel price.',
                'ඒක ඔබ දුන් අගයන් අනුව කළ ඇස්තමේන්තුවක්. වාහනයේ ඉන්ධන භාවිතය හෝ සැබෑ මිල එයින් තහවුරු වන්නේ නැහැ.',
                'Eka oya dunna assumptions walin hadapu estimate ekak. Wahane actual fuel economy eka hari petrol mila hari confirm wela naha.',
                'ඒක ඔයා දුන්න assumptions අනුව estimate එකක්. Actual fuel economy එක හෝ petrol මිල තහවුරු වෙලා නැහැ.'],
            'estimate_ask_distance' => ['How far do you drive in a month?', 'ඔබ මාසයකට කොපමණ දුරක් පදවනවාද?',
                'Oya maseta km keeyak wage yanawada?', 'ඔයා monthly km කීයක් වගේ drive කරනවද?'],
            'estimate_ask_price' => ['What fuel price per litre should I use for the estimate?', 'ඇස්තමේන්තුවට ලීටරයක මිල කීයද?',
                'Estimate ekata litre ekaka mila keeyak kiyala gamuda?', 'Estimate එකට litre එකක මිල කීයක් ගමුද?'],
            'estimate_ask_economy' => ['What assumed km/L should I use?', 'ලීටරයකට කිලෝමීටර් කීයක් ලෙස ගනිමුද?',
                'Estimate ekata litre ekakata km keeyak kiyala gamuda?', 'Estimate එකට km/L කීයක් ගමුද?'],
            'monthly_fuel_estimate' => [
                'At %s km/month, assuming %s km/L and LKR %s per litre, you would use about %s litres and spend LKR %s per month.',
                'මාසයකට කි.මී. %sක්, ලීටරයකට කි.මී. %sක් සහ ලීටරයකට රු. %sක් ලෙස උපකල්පනය කළොත්, මාසයකට ලීටර් %sක් සහ රු. %sක් පමණ වැය වේ.',
                'Maseta %s km, %s km/L saha litre ekak LKR %s kiyala hithuwoth, maseta litres %s wage yanawa. Wiyadama LKR %s wage.',
                'Monthly %s km, %s km/L සහ litre එකකට LKR %s කියලා assume කළොත්, මාසෙට litres %sක් සහ LKR %sක් වගේ වැය වෙනවා.',
            ],
            'recall_budget' => ['Your budget is LKR %s.', 'ඔබේ මිල සීමාව රුපියල් %sයි.',
                'Oyage budget eka LKR %s.', 'ඔයාගේ budget එක LKR %s.'],
            'recall_transmission' => ['Transmission requirement', 'අවශ්‍ය ගියර් වර්ගය',
                'Oyata one transmission eka', 'අවශ්‍ය transmission එක'],
            'recall_fuel' => ['Fuel economy matters to you.', 'ඉන්ධන ඉතිරිය ඔබට වැදගත්.',
                'Fuel wiyadama adu wena eka oyata wedagath.', 'Fuel වියදම අඩු වීම ඔයාට වැදගත්.'],
            'recall_empty' => ['I don’t have that noted yet.', 'ඒ විස්තරය තවම සටහන් කරගෙන නැහැ.',
                'E wisthare thama mata note wela naha.', 'ඒ detail එක තවම note වෙලා නැහැ.'],
            'compact_fuel_budget' => ['A small, economical car makes sense. What price range should we look in?',
                'ඉන්ධන ඉතිරි කරන කුඩා වාහනයක් බලමු. ඔබේ මිල සීමාව කීයද?',
                'Hari, fuel wiyadama adu podi car ekak balamu. Oyage budget eka keeyada?',
                'Fuel වියදම අඩු පොඩි car එකක් බලමු. ඔයාගේ budget එක කීයද?'],
            'travel_budget_option' => ['The %s is still an option within your LKR %s budget.',
                'ඔබේ රුපියල් %2$s සීමාව තුළ %1$s සලකා බලන්න පුළුවන්.',
                'Oyage LKR %2$s budget ekata kalin pennapu %1$s eka balanna puluwan.',
                'ඔයාගේ LKR %2$s budget එකට කලින් පෙන්නපු %1$s එක සලකා බලන්න පුළුවන්.'],
            'updated_budget_cap' => ['I’ll use LKR %s as your revised budget.',
                'ඔබේ අලුත් මිල සීමාව LKR %s ලෙස ගන්නම්.',
                'Hari, aluth budget eka LKR %s kiyala balamu.',
                'හරි, අලුත් budget එක LKR %s කියලා බලමු.'],
            'plan_negotiation' => ['You can make that offer in an inquiry. The dealership would need to confirm the price.',
                'ඒ මිල යෝජනාව විමසීමකින් යවන්න පුළුවන්. මිල ගැන වෙළෙන්දාගේ තහවුරුව අවශ්‍යයි.',
                'E ganata offer ekak inquiry eken yawanna puluwan. Price eka dealership eken confirm karanna one.',
                'ඒ ගාණට offer එකක් inquiry එකෙන් යවන්න පුළුවන්. Price එක dealership එකෙන් confirm කරන්න ඕන.'],
            'repeat_explanation' => ['I’d consider it at the listed LKR %s if it fits your needs on a test drive. Check the things that matter to you in person before deciding.',
                'දැන්වීමේ මිල LKR %sයි. තීරණය කරන්න කලින් පරීක්ෂණ ධාවනයකදී ඔබේ අවශ්‍යතාවලට ගැළපෙනවාද බලන්න.',
                'Listing eke mila LKR %s. Ganna kalin test drive ekak karala oya balana dewalata galapenawada kiyala balanna.',
                'Listing price එක LKR %s. තීරණය කරන්න කලින් test drive එකකදී ඔයාගේ අවශ්‍යතාවලට ගැළපෙනවද බලන්න.'],
            'offer_inventory' => ['Of course. I can show you what’s available. Would you like to see all cars or narrow it down by model or budget?',
                'ඔව්, දැනට තියෙන වාහන පෙන්වන්න පුළුවන්. හැම වාහනයක්ම බලමුද, නැත්නම් මාදිලියක් හෝ මිල සීමාවක් අනුව බලමුද?',
                'Ow, danata thiyena cars pennanna puluwan. Okkoma balamu da, nathnam model ekak hari budget ekak hari anuwa balamu da?',
                'ඔව්, දැනට තියෙන cars පෙන්වන්න පුළුවන්. ඔක්කොම බලමුද, නැත්නම් model එකක් හෝ budget එකක් අනුව බලමුද?'],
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
            'mileage_difference' => ['The mileage difference is %s km.', 'ධාවන දුර වෙනස කි.මී. %sයි.',
                'Mileage wenasa %s km.', 'Mileage වෙනස %s km.'],
            'year_difference' => ['The model years are %s years apart.', 'නිෂ්පාදන වසර අතර වෙනස අවුරුදු %sයි.',
                'Manufacturing year wenasa awurudu %s.', 'Manufacturing year වෙනස %sයි.'],
            'empty' => ['Tell me which requirement you would consider changing and I can search again.',
                'වෙනස් කිරීමට කැමති අවශ්‍යතාව කියන්න. මට නැවත සෙවිය හැකියි.',
                'Wenas karanna kamathi requirement eka kiyanna. Ayeth search karanna puluwan.',
                'වෙනස් කරන්න කැමති requirement එක කියන්න. ආයෙත් search කරන්න පුළුවන්.'],
            'no_alternatives' => ['I couldn’t find another available vehicle that meets your requirements. Would you like to change one of them?',
                'ඔබේ අවශ්‍යතාවලට ගැළපෙන තවත් වාහනයක් හමු වුණේ නැහැ. සීමාවක් වෙනස් කරලා බලමුද?',
                'Oyage requirements walata galapena thawa available wahanayak hambune naha. Ekak wenas karala balamuda?',
                'ඔයාගේ requirements වලට ගැළපෙන තවත් available වාහනයක් හමු වුණේ නැහැ. Filter එකක් වෙනස් කරලා බලමුද?'],
            'seating_handover' => ['You need room for %d people. Ask our sales team to confirm seating and luggage space for the vehicles on your shortlist.',
                '%d දෙනෙකුට ඉඩ අවශ්‍යයි. ඔබ තෝරාගත් වාහනවල ආසන ගණන සහ බඩු ඉඩ අපේ විකුණුම් කණ්ඩායමෙන් තහවුරු කරගන්න.',
                '%d denekta ida one. Shortlist eke wahana wala seats saha luggage space sales team eken confirm karaganna.',
                '%d දෙනෙකුට ඉඩ ඕන. Shortlist එකේ වාහනවල seats සහ luggage space sales team එකෙන් confirm කරගන්න.'],
            'known_family_question' => ['I’d verify seating and luggage space before deciding if it fits your family. Do you usually carry much luggage?',
                'පවුලට ගැළපෙනවද තීරණය කරන්න කලින් ආසන සහ බඩු ඉඩ තහවුරු කරගන්න ඕන. සාමාන්‍යයෙන් බඩු ගොඩක් ගෙනියනවද?',
                'Family ekata galapenawada balanna seats saha luggage space confirm karaganna one. Samanyen luggage godak aran yanawada?',
                'Family එකට ගැළපෙනවද බලන්න seats සහ luggage space confirm කරගන්න ඕන. සාමාන්‍යයෙන් luggage ගොඩක් අරගෙන යනවද?'],
            'suitability_caveat' => ['Seating, luggage space and maintenance costs still need checking before deciding if it fits your needs.',
                'ඔබට ගැළපෙනවද තීරණය කිරීමට ආසන, බඩු ඉඩ සහ නඩත්තු වියදම් පරීක්ෂා කරන්න ඕන.',
                'Oyata galapenawada kiyala theeranaya karanna seats, luggage space saha maintenance cost balanna one.',
                'ඔයාට ගැළපෙනවද තීරණය කරන්න seats, luggage space සහ maintenance cost බලන්න ඕන.'],
            'hybrid_caveat' => ['Its hybrid drivetrain is relevant to your fuel-cost goal, especially in stop-and-go driving. Actual fuel use, seating, luggage space and maintenance costs are unverified.',
                'ඉන්ධන වියදම අඩු කිරීමේ අරමුණට දෙමුහුන් පද්ධතිය සලකා බැලිය හැකියි. සැබෑ ඉන්ධන භාවිතය, ආසන, බඩු ඉඩ සහ නඩත්තු වියදම් තහවුරු කර නැහැ.',
                'Traffic eke yaddi fuel cost eka balanna me hybrid setup eka relevant. Actual fuel use, seats, luggage space saha maintenance cost confirm wela naha.',
                'Traffic එකේ fuel cost goal එකට hybrid setup එක relevant. Actual fuel use, seats, luggage space සහ maintenance cost verified නැහැ.'],
            'commuting_automatic' => ['An automatic means fewer manual gear changes on your daily drive.',
                'ස්වයංක්‍රීය ගියර් නිසා දෛනික ගමන්වලදී අතින් ගියර් මාරු කරන්න අවශ්‍ය නැහැ.',
                'Automatic nisa daily gamanedi athin gear maru karanna one naha.',
                'Automatic නිසා daily ගමනේ අතින් gear මාරු කරන්න ඕන නැහැ.'],
            'confirm_compact_focus' => ['Would you prefer a smaller car that’s easier to park?',
                'නවත්වන්න පහසු කුඩා වාහනයකට ඔබ කැමතිද?', 'Park karanna lesi podi car ekakata oyata kamathida?',
                'Park කරන්න ලේසි පොඩි car එකකට ඔයා කැමතිද?'],
            'confirm_first_purchase' => ['Is this your first car? I can walk you through the basics.',
                'මේ ඔබේ මුල්ම වාහනයද? මුලින් බලන්න ඕන දේවල් ගැන කියන්න පුළුවන්.',
                'Me oyage palaweni car ekada? Mulinma balanna one dewal kiyala dennam.',
                'මේ ඔයාගේ first car එකද? මුලින් බලන්න ඕන දේවල් කියලා දෙන්නම්.'],
            'ask_driving_route' => ['Is most of your drive in town, on the highway, or a mix?',
                'ඔබ වැඩිපුර යන්නේ නගරයේද, අධිවේගී මාර්ගයේද, නැත්නම් දෙකේමද?',
                'Oya wadiyen yanne town traffic ekeda, highway ekeda, nathnam dekema da?',
                'ඔයා වැඩිපුර drive කරන්නේ town traffic එකේද, highway එකේද, නැත්නම් දෙකේමද?'],
            'purchase_budget' => ['I can help you find a vehicle. What budget are you working with? An approximate amount is fine.',
                'වාහනයක් හොයාගන්න උදව් කරන්න පුළුවන්. ඔබේ මිල සීමාව කීයද? ආසන්න මුදලක් වුණත් ඇති.',
                'Wahanayak hoyaganna udaw karannam. Oyata budget eka keeyada? Approximate ganak unath hari.',
                'වාහනයක් හොයාගන්න උදව් කරන්නම්. ඔයාගේ budget එක කීයද? Approximate ගාණක් වුණත් හරි.'],
            'purchase_preferences' => ['What matters most to you in the vehicle, such as how you’ll use it or the transmission?',
                'වාහනය තෝරද්දී ඔබට වැඩියෙන් වැදගත් මොකක්ද? උදාහරණයක් විදිහට, එය භාවිත කරන ආකාරය හෝ ගියර් වර්ගය.',
                'Wahane thoraddi oyata wedagathma de mokakda? Use karana widiya hari transmission eka hari kiyanna puluwan.',
                'වාහනය තෝරද්දී ඔයාට වැඩියෙන් වැදගත් මොකක්ද? පාවිච්චි කරන විදිහ හෝ transmission එක ගැන කියන්න පුළුවන්.'],
            'plan_budget' => ['What approximate price range are you comfortable with for the family car?',
                'පවුලේ වාහනයට ඔබට පහසු ආසන්න මිල සීමාව කීයද?',
                'Family car eka ganna oyage approximate budget eka keeyada?',
                'Family car එකට ඔයාගේ approximate budget එක කීයද?'],
            'plan_budget_pending' => ['I can narrow the shortlist once I know your price range. An approximate maximum is fine.',
                'මිල පරාසය දැනගත්තම ගැළපෙන වාහන තෝරන්න පුළුවන්. ආසන්න උපරිම මිලක් කිව්වම ඇති.',
                'Price range eka danagaththama shortlist eka hadanna puluwan. Approximate maximum ekak kiwwama athi.',
                'Price range එක දැනගත්තම shortlist එක හදන්න පුළුවන්. Approximate maximum එකක් කිව්වම ඇති.'],
            'approximate_cap' => ['Got it. Around LKR %s. I’ll look at vehicles up to that amount.',
                'හරි, රු. %sක් විතර. මුලින් ඒ මුදල දක්වා තියෙන වාහන බලමු.',
                'Hari, LKR %s wage. Mulin e ganata wenakan thiyena wahana balamu.',
                'හරි, LKR %s වගේ. මුලින් ඒ මුදල දක්වා available වාහන බලමු.'],
            'approximate_empty' => ['I found no available vehicles within that amount that match your requirements. Is there any flexibility in your budget?',
                'ඔබේ අවශ්‍යතාවලට ගැළපෙන වාහනයක් ඒ මුදල ඇතුළත හමු වුණේ නැහැ. වියදම් සීමාව වෙනස් කරන්න පුළුවන්ද?',
                'Oya requirements walata galapena available wahanayak e ganata hambune naha. Budget eka poddak wenas karanna puluwanda?',
                'ඒ budget එක ඇතුළත ඔයාගේ requirements වලට match වෙන available වාහනයක් හමු වුණේ නැහැ. Budget එකේ flexibility තියෙනවද?'],
            'plan_commute' => ['That distance matters when comparing running costs. Compare measured fuel use on roads like yours.',
                'ඒ දුර ධාවන වියදම් සසඳද්දී වැදගත්. ඔබ යන මාර්ග වගේ මාර්ගවල මැනපු ඉන්ධන භාවිතය බලන්න.',
                'E dura running cost compare karaddi wedagath. Oya yana route eka wage paraka mana balapu fuel use eka compare karanna.',
                'ඒ දුර running costs compare කරද්දී වැදගත්. ඔයා යන route එක වගේ පාරක measured fuel use එක බලන්න.'],
            'fuel_budget' => ['What price range would you like me to search?',
                'වාහන බලන්න ඔබේ මිල සීමාව කීයද?', 'Mona budget ekak athule da wahana balanna one?',
                'මොන budget එක ඇතුළේද වාහන බලන්න ඕන?'],
            'fuel_preserved_budget' => ['I’ll keep your search ceiling at LKR %s.',
                'වාහන සෙවීමේ උපරිම සීමාව රු. %s ලෙස තියාගන්නම්.',
                'Search eka LKR %s wenakan thiyagannam.',
                'Search එක LKR %s දක්වා තියාගන්නම්.'],
            'fuel_unverified' => ['The listing confirms the fuel type. It does not verify fuel use or running costs on your route.',
                'ලැයිස්තුවේ ඉන්ධන වර්ගය තහවුරුයි. ඔබ යන මාර්ගයේ සැබෑ ඉන්ධන භාවිතය හෝ වියදම තහවුරු කර නැහැ.',
                'Listing eke fuel type eka confirm. Oyage route eke actual fuel use hari running cost hari confirm wela naha.',
                'Listing එකේ fuel type එක verified. ඔයාගේ route එකේ actual fuel use හෝ running cost verified නැහැ.'],
            'fuel_fallback' => ['I couldn’t complete the detailed comparison this time. Here’s what you can check in general.',
                'විස්තරාත්මක සැසඳීම මේ වතාවේ සම්පූර්ණ කරන්න බැරි වුණා. සාමාන්‍යයෙන් මේ කරුණු බලන්න පුළුවන්.',
                'Detailed comparison eka me para complete karanna bari una. General widiyata me tika balanna puluwan.',
                'Detailed comparison එක මේ වතාවේ complete කරන්න බැරි වුණා. General විදිහට මේ කරුණු බලන්න පුළුවන්.'],
            'fuel_scope' => ['Are you looking for cars that may use less fuel, or asking about the running costs of a particular listing?',
                'ඔබ සොයන්නේ අඩු ඉන්ධන භාවිතයක් ඇති වාහනයක්ද, නැත්නම් යම් වාහනයක ධාවන වියදම ගැනද?',
                'Fuel aduwen yana car ekakda hoyanne, nathnam specific listing ekaka running cost eka ganada ahanne?',
                'Fuel use අඩු car එකක්ද හොයන්නේ, නැත්නම් specific listing එකක running cost ගැනද අහන්නේ?'],
            'confirm_fuel_focus' => ['Should I treat lower fuel costs as a preference for your shortlist?',
                'අඩු ඉන්ධන වියදම වාහන තේරීමේ කැමැත්තක් ලෙස සලකන්නද?',
                'Shortlist eka hadaddi fuel cost adu eka preference ekak widiyata balannada?',
                'Shortlist එකට fuel cost අඩු එක preference එකක් විදිහට බලන්නද?'],
            'confirm_maintenance_focus' => ['Should I treat lower maintenance costs as a preference for your shortlist?',
                'අඩු නඩත්තු වියදම වාහන තේරීමේ කැමැත්තක් ලෙස සලකන්නද?',
                'Shortlist eka hadaddi maintenance cost adu eka preference ekak widiyata balannada?',
                'Shortlist එකට maintenance cost අඩු එක preference එකක් විදිහට බලන්නද?'],
            'plan_acknowledge' => ['I’ll keep that in mind when we narrow the shortlist.',
                'වාහන තෝරාගැනීමේදී ඒ අවශ්‍යතාව සලකා බලන්නම්.',
                'Shortlist eka hadaddi eka mathaka thiyagannam.',
                'Shortlist එක හදද්දී ඒ requirement එක මතක තියාගන්නම්.'],
            'plan_luggage' => ['I don’t have verified boot capacity for the %s, so I can’t confirm there’s enough room. Check how your usual bags or stroller fit with the rear seats upright.',
                '%s රථයේ බඩු ඉඩ තහවුරු කර නැහැ. පසුපස ආසන සාමාන්‍ය තත්ත්වයේ තබා ඔබ ගෙනයන බෑග් හෝ ළමා කරත්තය ගැළපෙනවද බලන්න.',
                '%s eke boot space eka confirm wela naha, e nisa luggage walata athida kiyala sure kiyanna ba. Rear seats kelin thiyala oya geniyana bags hari stroller eka hari fit da balanna.',
                '%s එකේ boot capacity එක verified නැහැ. Rear seats upright තියලා ඔයාගේ bags හෝ stroller එක fit වෙනවද බලන්න.'],
            'plan_arrangement' => ['Contact the dealership to check availability and agree on a time. The inquiry form lets you review your message before sending it.',
                'ලබාගත හැකි වේලාවක් තහවුරු කරගන්න අලෙවි කණ්ඩායම අමතන්න. යැවීමට පෙර විමසීම සමාලෝචනය කරන්න පුළුවන්.',
                'Available time ekak confirm karaganna dealership ekata katha karanna. Inquiry eka yawanna kalin balala edit karanna puluwan.',
                'Available time එකක් confirm කරගන්න dealership එක අමතන්න. Inquiry එක send කරන්න කලින් බලලා edit කරන්න පුළුවන්.'],
            'plan_inquiry' => ['The inquiry can be prefilled for the %s.', '%s රථය සඳහා විමසීම සූදානම් කරගන්න පුළුවන්.',
                '%s ekata inquiry eka prefill karaganna puluwan.', '%s එකට inquiry එක prefill කරගන්න පුළුවන්.'],
        };
        return $copy[array_search($language, ['en', 'si', 'singlish', 'mixed'], true) ?: 0];
    }
}
