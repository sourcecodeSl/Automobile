<?php
declare(strict_types=1);

final class LkrPrice
{
    public const DECIMAL = '^(?:0|[1-9][0-9]{0,11})[.][0-9]{2}$';
    public const LAKH_UNIT = 'lakhs?|laksh|laks?|laksas?|lakshas?|[ලl]ක්ෂ';
    private const MAX_CENTS = 99_999_999_999_999;

    public static function normalize(string $expression): string
    {
        if (strlen($expression) > 160 || preg_match('//u', $expression) !== 1) {
            throw new InvalidArgumentException('Invalid LKR amount');
        }
        $expression = preg_replace('/[\s\p{Z}]+/u', ' ', str_replace(["\u{200C}", "\u{200D}"], '', $expression));
        $expression = trim($expression);
        $expression = preg_replace_callback('/^(one|two|three|four|five|six|seven|eight|nine|ten)\s+(?=(?:million|lakh|crore)s?(?:\s|$))/i',
            static fn (array $match): string => (array_search(strtolower($match[1]),
                ['one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'], true) + 1) . ' ', $expression);
        $number = '(?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]+)(?:[.][0-9]+)?';
        $currency = '(?:LKR|Rs[.]?|rupees?|රු[.]?|රුපියල්)';
        if (preg_match("~^(?:$currency\s*($number)|($number)\s*$currency)$~iuD", $expression, $match)) {
            return self::scaled(($match[1] ?? '') !== '' ? $match[1] : $match[2], 2);
        }
        $units = [
            7 => self::LAKH_UNIT,
            8 => 'millions?|mn|m|මිලියන',
            9 => 'crores?|koti|කෝටි',
        ];
        $wordAmounts = [
            'ලක්ෂ සියයක්' => '10000000.00', 'ලක්ෂ සියය' => '10000000.00', 'laksha siyak' => '10000000.00',
            'කෝටියක්' => '10000000.00', 'one crore' => '10000000.00',
            'කෝටි එකහමාරක්' => '15000000.00',
        ];
        if (isset($wordAmounts[strtolower($expression)])) {
            return $wordAmounts[strtolower($expression)];
        }
        foreach ($units as $places => $unit) {
            $suffix = $places === 7 ? 'k|ක්' : 'ක්';
            if (preg_match("~^(?:$currency\s*)?(?:($number)\s*(?:$unit)|(?:$unit)\s*($number)(?:$suffix)?)(?:\s*$currency)?$~iuD",
                $expression, $match)) {
                return self::scaled(($match[1] ?? '') !== '' ? $match[1] : $match[2], $places);
            }
        }
        throw new InvalidArgumentException('Invalid or ambiguous LKR amount');
    }

    private static function scaled(string $number, int $places): string
    {
        [$whole, $fraction] = array_pad(explode('.', str_replace(',', '', $number), 2), 2, '');
        $fraction = rtrim($fraction, '0');
        if (strlen($fraction) > $places) {
            throw new InvalidArgumentException('Amount is smaller than one cent');
        }
        $digits = ltrim($whole . str_pad($fraction, $places, '0'), '0');
        if (strlen($digits) > 14) {
            throw new InvalidArgumentException('Amount exceeds the inventory price range');
        }
        return self::format((int) $digits);
    }

    public static function cents(string $value): int
    {
        if (preg_match('~' . self::DECIMAL . '~D', $value) !== 1) {
            throw new InvalidArgumentException('Use an exact LKR decimal string');
        }
        return (int) str_replace('.', '', $value);
    }

    public static function format(int $cents): string
    {
        if ($cents < 0 || $cents > self::MAX_CENTS) {
            throw new InvalidArgumentException('Amount exceeds the inventory price range');
        }
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function display(string $amount): string
    {
        [$whole, $fraction] = explode('.', $amount, 2);
        return number_format((int) $whole) . '.' . $fraction;
    }
}
