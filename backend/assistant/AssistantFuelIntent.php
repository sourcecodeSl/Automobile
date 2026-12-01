<?php
declare(strict_types=1);

final class AssistantFuelIntent
{
    public static function educational(string $message): bool
    {
        return preg_match('/^\s*(?:how (?:does|do)|why (?:does|do)|is|are)\s+(?:an?\s+)?hybrids?\b.{0,65}\b(?:fuel|traffic|city driving)\b[.!?\s]*$/iu', $message) === 1
            && preg_match('/\b(?:and|but)\b/iu', $message) !== 1;
    }

    public static function assess(string $message): string
    {
        if (self::educational($message)) {
            return 'education';
        }
        // Separate a measured-consumption question from a preference about running costs.
        $fuel = preg_match('/\b(?:fuel|petrol|diesel|gasoline|litres?|liters?|mpg)\b|ඉන්ධන|පෙට්‍රල්|ලීටර/iu', $message);
        if ($fuel && preg_match('/\b(?:exact|actual|real[ -]world|how many|what is its|what is the fuel (?:economy|consumption)|how much does (?:it|this|that)|mpg)\b|km\s*\/\s*l\b|ලීටරයකට.{0,25}කීයද/iu', $message)) {
            return 'measured';
        }
        $economy = preg_match('/\b(?:economical|fuel[- ](?:efficient|saving)|fuel economy|sav(?:e|ing)\s+(?:on\s+)?(?:fuel|petrol))\b|ඉන්ධන\s+කාර්යක්ෂම/iu', $message);
        $cost = preg_match('/\b(?:costs?|expenses?|spend\w*|bills?|price|wiyadam\w*|gana(?:k|n|th)|yana gana)\b|වියදම|වැය/iu', $message);
        $saving = preg_match('/\b(?:reduc\w*|sav\w*|low(?:er)?|less|adu|manag\w*)\b|අඩු|ඉතිරි/iu', $message);
        $avoidsHighUse = preg_match('/\b(?:not|no|nathi|nati|næthi)\b|නැති|නොයන/iu', $message)
            && preg_match('/\b(?:loku|wedi|wadi|bonn\w*|guzzl\w*|burn\w*|expensive|much)\b|වැඩි|ගොඩක්/iu', $message);
        $distancePerUnit = preg_match('/\b(?:litres?|liters?)\b|ලීටර/iu', $message)
            && preg_match('/\b(?:far\w*|distance|godak|godda\w*|dura|more miles)\b|දුර/iu', $message);
        if ($economy || ($fuel && (($cost && $saving) || $avoidsHighUse || $distancePerUnit))) {
            if (!preg_match('/\b(?:fuel economy|fuel costs?)\s+(?:doesn.t matter|isn.t important)\b/iu', $message)) {
                return 'preference';
            }
        }
        return $fuel && $cost ? 'uncertain' : 'none';
    }

    public static function hasExplicitFilter(string $message): bool
    {
        return preg_match('/\b(?:only|must|require\w*|except|automatic|manual|toyota|honda|nissan|suzuki|mazda|mitsubishi|hyundai|kia)\b|\b\d+\s*seats?\b|පමණක්|අනිවාර්ය/iu', $message) === 1;
    }
}
