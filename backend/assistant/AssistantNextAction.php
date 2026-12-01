<?php
declare(strict_types=1);

final class AssistantNextAction
{
    public static function choose(string $message, array $updates, array $needs, bool $hasBudget, bool $hasListing): ?string
    {
        if ($hasBudget && $hasListing && preg_match('/\bbudget\b.{0,25}\b(?:wada|below|under)\b.{0,24}\b(?:adu\w*|keeyak|by|how much)\b|\bhow much\b.{0,24}\b(?:below|under)\b.{0,20}\bbudget\b/iu', $message)) {
            return 'budget_difference';
        }
        $fitQuestion = preg_match('/\b(?:enough|fit|athida|athiw[eai]\w*)\b|\b(?:how much|what is)\b.{0,40}\b(?:boot|trunk|luggage)\b|ප්‍රමාණවත්|ඇතිද|අල්ලයිද/iu', $message);
        if ($fitQuestion && ($updates['luggage'] ?? false)) {
            return 'luggage';
        }
        if (preg_match('/\b(?:test[ -]drive|inspection)\b.{0,35}\b(?:book|arrange|ganna|karanna|puluwanda|appointment)\b|\b(?:book|arrange|request|take|schedule)\b.{0,30}\b(?:test[ -]drive|inspection)\b|\b(?:buy|purchase|inspect|view)\b.{0,20}\b(?:this|that|it)\b|test drive.{0,40}පුළුවන්ද|පරීක්ෂාවකට.{0,22}වේලාවක්/iu', $message)) {
            return 'arrangement';
        }
        $essential = array_intersect_key($updates, ['familySize' => true, 'passengers' => true, 'dailyKm' => true, 'weeklyKm' => true, 'monthlyKm' => true,
            'childSeat' => true, 'luggage' => true, 'environment' => true, 'comfort' => true]);
        $personal = preg_match('/\b(?:recommend|suitable|galapena|hoda|hodha|good)\b|ගැළපෙන|හොඳ|නිර්දේශ/iu', $message);
        if ($essential === [] && !($personal && ($updates['familyUse'] ?? false))) {
            return null;
        }
        $browsing = preg_match('/^\s*(?:show|list|browse|find)\b.{0,32}\bavailable\b/iu', $message);
        $compound = preg_match('/\b(?:must|require\w*|only|except|prefer|automatic|manual|hybrid|diesel|electric|newer|older|toyota|honda|nissan|suzuki|mazda|mitsubishi|hyundai|kia)\b|\b\d+\s*seats?\b|අනිවාර්ය/iu', $message);
        if ($browsing || AssistantNeeds::explanation($message)
            || preg_match('/\b(?:compare|versus|alternatives?|other options)\b|සසඳන්න/iu', $message)) {
            return null;
        }
        if (!$hasBudget && ($personal || ($needs['awaitingBudget'] ?? false))) {
            return 'ask_budget';
        }
        if ($compound) {
            return null;
        }
        if ($hasBudget && $hasListing && (isset($updates['monthlyKm']) || isset($updates['weeklyKm']))
            && !preg_match('/[?]\s*$/u', $message)) {
            return 'travel_update';
        }
        if (!$personal) {
            return preg_match('/[?]\s*$|^\s*(?:what|how|why|which|is|are|can|could)\b/iu', $message) ? null : 'acknowledge';
        }
        if ($hasBudget && $hasListing && isset($updates['dailyKm'])) {
            return 'commute_update';
        }
        return $hasBudget ? 'recommend' : null;
    }
}
