<?php
declare(strict_types=1);

final class AssistantVehicleInformation
{
    private const SIGNALS = [
        'tank' => '\b(?:fuel tank|tank capacity|tank ek(?:a|e)|tank size)\b|ඉන්ධන ටැංකි',
        'battery' => '\bbattery\s+(?:eke\s+)?(?:health|condition|state of health)\b|බැටරි(?:යේ)?\s+තත්ත්වය',
        'boot' => '\b(?:boot|trunk|luggage|cargo)\s+(?:space|capacity|size)\b|බඩු ඉඩ',
        'seats' => '\b(?:seating capacity|seat count|how many (?:seats|people)|seats? keeyak|kee denek)\b|ආසන\s+(?:ගණන|කීයක්)',
        'maintenance' => '\b(?:maintenance|servicing|service)\s+costs?\b|නඩත්තු\s+වියද',
        'service_history' => '\b(?:service|maintenance)\s+(?:history|records?)\b|සේවා\s+(?:ඉතිහාසය|වාර්තා)',
        'accident_history' => '\b(?:accident (?:history|records?)|crash history|(?:been|involved) in an accident)\b|අනතුරු\s+(?:ඉතිහාසය|වාර්තා)',
        'safety' => '\b(?:safety features|airbags?|safety rating|isofix)\b|ආරක්ෂක\s+පහසුකම්',
        'resale' => '\b(?:resale value|resale price|resell)\b|නැවත\s+විකිණීමේ\s+මිල',
        'warranty' => '\bwarrant(?:y|ies)\b|වගකීම',
        'fuel' => '\b(?:fuel economy|fuel consumption|km\s*/\s*l|mpg)\b|(?:\b(?:litres?|liters?)\b|ලීටර).{0,50}(?:\b(?:km|kilomet(?:er|re)s?|kochchara|dura|keeyak)\b|කිලෝමීටර්)|\b(?:km|kilomet(?:er|re)s?)\b.{0,25}\b(?:per|a)\s+lit(?:re|er)\b|\b(?:petrol|fuel)\s+kochchara\s+karan\w*|\beconomical\b.{0,30}\btraffic\b|ඉන්ධන\s+පරිභෝජනය',
    ];

    public static function topics(): array
    {
        return array_keys(self::SIGNALS);
    }

    public static function contextualQuestion(string $message, bool $hasContext): ?string
    {
        $direct = preg_match('/\b(?:this|that|it|its|meka|eka|eke|me wahane)\b|මේ\s+(?:වාහන|car)|ඒක|ඒ\s+වාහන/iu', $message);
        if ((!$direct && !$hasContext)
            || !preg_match('/\?|\b(?:how|what|does|is|can|keeyak|kiyada|karanawada|thiyenawada|puluwanda)\b|කීයක්|කීයද|කරනවද/iu', $message)
            || preg_match('/\b(?:compare|and|also|saha|only|except|must)\b|සහ|පමණක්|#\d|\?.+\S/iu', trim($message))) {
            return null;
        }
        $matches = array_keys(array_filter(self::SIGNALS, static fn (string $pattern): bool => preg_match("~$pattern~iu", $message) === 1));
        return count($matches) === 1 && ($direct || $matches[0] === 'fuel') ? $matches[0] : null;
    }

    public static function explanation(string $topic, string $language, string $vehicle, ?string $environment): string
    {
        [$label, $tip] = match ($topic) {
            'tradeoffs' => [['listing-specific drawbacks', 'මෙම වාහනයේ අඩුපාඩු', 'me listing eke adupadu', 'මේ listing එකේ අඩුපාඩු'],
                ['For your family trips, check rear-seat comfort and luggage space. For daily driving, compare measured fuel use and review the service records.',
                    'පවුලේ ගමන් සඳහා පසුපස ආසන පහසුව සහ බඩු ඉඩ බලන්න. දෛනික ගමනට ඉන්ධන භාවිතය හා සේවා වාර්තා සසඳන්න.',
                    'Family trips walata rear seats saha luggage space balanna. Daily drive ekata fuel use saha service records compare karanna.',
                    'Family trips වලට rear seats සහ luggage space බලන්න. Daily drive එකට fuel use සහ service records සසඳන්න.']],
            'fuel' => [['actual fuel economy (km/L)', 'සැබෑ ඉන්ධන පරිභෝජනය (km/L)', 'actual fuel economy eka (km/L)', 'actual fuel economy එක (km/L)'],
                ['Compare measured fuel use on a route like yours.', 'ඔබ යන මාර්ගය වගේ මාර්ගයක මැනපු ඉන්ධන භාවිතය සසඳන්න.', 'Oya yana parawal wage route ekaka mana balapu fuel use eka compare karanna.', 'ඔයා යන route එක වගේ පාරක මැනපු fuel use එක compare කරන්න.']],
            'tank' => [['fuel tank capacity', 'ඉන්ධන ටැංකියේ ධාරිතාව', 'fuel tank capacity eka', 'fuel tank capacity එක'],
                ['Check the owner’s manual for the exact model and trim.', 'නිවැරදි මාදිලියේ හිමිකරුගේ අත්පොත බලන්න.', 'Hari model ekai trim ekai balala owner’s manual eka check karanna.', 'හරි model එකට සහ trim එකට අදාළ owner’s manual එක බලන්න.']],
            'battery' => [['battery health', 'බැටරියේ තත්ත්වය', 'battery health eka', 'battery health එක'],
                ['Ask for a recent battery diagnostic report.', 'අලුත් බැටරි පරීක්ෂණ වාර්තාවක් ඉල්ලන්න.', 'Aluth battery diagnostic report ekak illanna.', 'Recent battery diagnostic report එකක් ඉල්ලන්න.']],
            'boot' => [['boot capacity', 'බඩු ඉඩේ ධාරිතාව', 'boot capacity eka', 'boot capacity එක'],
                ['Check your usual bags with the rear seats upright.', 'පසුපස ආසන සාමාන්‍ය තත්ත්වයේ තබා ඔබේ බඩු ගැළපෙනවාද බලන්න.', 'Rear seats kelin thiyala oya geniyana bags fit da balanna.', 'Rear seats කෙළින් තියලා ඔයාගේ bags fit ද බලන්න.']],
            'seats' => [['seating capacity', 'ආසන ගණන', 'seating capacity eka', 'seating capacity එක'],
                ['Check the registered seat count and seat belts.', 'ලියාපදිංචි ආසන ගණන සහ ආසන පටි පරීක්ෂා කරන්න.', 'Registered seats gana saha seat belts tika balanna.', 'Registered seat count එකයි seat belts ටිකයි බලන්න.']],
            'maintenance' => [['maintenance costs', 'නඩත්තු වියදම', 'maintenance cost eka', 'maintenance cost එක'],
                ['Ask a workshop for separate routine service and repair estimates.', 'සාමාන්‍ය සේවා සහ අලුත්වැඩියා සඳහා වෙන වෙනම ඇස්තමේන්තු ඉල්ලන්න.', 'Routine service ekatai repairs walatai wen wenama estimate ganna.', 'Routine service සහ repairs වලට වෙන වෙනම estimates ගන්න.']],
            'service_history' => [['service history', 'සේවා ඉතිහාසය', 'service history eka', 'service history එක'],
                ['Check dated invoices against the vehicle’s chassis number and recorded mileage.', 'සේවා බිල්පත් වාහනයේ චැසි අංකය සහ ධාවන දුර සමඟ සසඳන්න.', 'Service bills chassis number ekai recorded mileage ekai ekka balanna.', 'Service bills, chassis number එක සහ recorded mileage එක එක්ක සසඳන්න.']],
            'accident_history' => [['accident history', 'අනතුරු ඉතිහාසය', 'accident history eka', 'accident history එක'],
                ['Review the available records and arrange an independent inspection for signs of past repairs.', 'ලබාගත හැකි වාර්තා බලලා පෙර අලුත්වැඩියා සඳහා ස්වාධීන පරීක්ෂාවක් කරගන්න.', 'Records balala kalin repair karapu lakunu thiyenawada kiyala independent inspection ekak karaganna.', 'Records බලලා කලින් repairs ගැන independent inspection එකක් කරගන්න.']],
            'safety' => [['safety equipment', 'ආරක්ෂක පහසුකම්', 'safety equipment eka', 'safety equipment එක'],
                ['Check the exact trim and confirm the equipment on the vehicle you inspect.', 'නිවැරදි මාදිලිය අනුව වාහනයේ ඇති ආරක්ෂක උපකරණ පරීක්ෂා කරන්න.', 'Hari trim eka balala wahane thiyena safety equipment tika check karanna.', 'Exact trim එක බලලා වාහනයේ තියෙන safety equipment check කරන්න.']],
            'resale' => [['resale value', 'නැවත විකිණීමේ මිල', 'resale value eka', 'resale value එක'],
                ['Compare recent sales of similar vehicles by year, condition and mileage.', 'සමාන වසර, තත්ත්වය සහ ධාවන දුර ඇති වාහනවල මෑත විකුණුම් මිල සසඳන්න.', 'Samana year, condition saha mileage thiyena wahana wala recent sale prices balanna.', 'Year, condition සහ mileage සමාන වාහනවල recent sale prices සසඳන්න.']],
            'warranty' => [['warranty coverage', 'වගකීම් ආවරණය', 'warranty coverage eka', 'warranty coverage එක'],
                ['Ask for the written terms, including expiry and transfer conditions.', 'කල් ඉකුත් වන දිනය සහ පැවරීමේ කොන්දේසි ඇතුළත් ලිඛිත වගකීම ඉල්ලන්න.', 'Expiry date ekai transfer karanna puluwanda kiyalai written terms wala balanna.', 'Expiry date එක සහ transfer conditions ලිඛිත terms වලින් බලන්න.']],
        };
        $index = array_search($language, ['en', 'si', 'singlish', 'mixed'], true);
        $intro = match ($language) {
            'si' => '%s වාහනයේ %s තහවුරු කළ තොරතුරු දැන්වීමේ නැහැ.',
            'singlish' => '%s eke %s listing eken confirm karanna ba.',
            'mixed' => '%s එකේ %s listings වලින් confirm කරන්න බැහැ.',
            default => 'The listing for the %s doesn’t verify its %s.',
        };
        if ($topic === 'fuel' && $environment === 'city') {
            $tip = ['For your city driving, compare measured fuel use in stop-and-go traffic.',
                'ඔබේ නගර ගමන් සඳහා තදබදයේ මැනපු ඉන්ධන භාවිතය සසඳන්න.',
                'Oya town eke yanawa nisa, traffic eke mana balapu fuel use eka compare karanna.',
                'ඔයා town එකේ යන නිසා, traffic එකේ මැනපු fuel use එක compare කරන්න.'];
        }
        return sprintf($intro, $vehicle, $label[$index]) . ' ' . $tip[$index];
    }
}
