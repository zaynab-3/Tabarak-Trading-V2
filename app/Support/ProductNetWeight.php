<?php

namespace App\Support;

use App\Enums\WeightUnit;

final class ProductNetWeight
{
    /** @return array{0: float|null, 1: string|null} */
    public static function parse(?string $text): array
    {
        // Accept one explicit measurement only. A multipack, range or conflicting
        // measurements must be reviewed rather than silently selecting a number.
        if (! preg_match('/^(?:net\s+(?:weight|content|volume)\s*:?\s*)?(\d+(?:[.,]\d{1,2})?)\s*(fl\.?\s*oz\.?|fluid\s+ounces?|grams?|kilograms?|millilit(?:er|re)s?|lit(?:er|re)s?|ounces?|pounds?|lbs?\.?|kg|g|ml|l|oz)\s*$/i', trim((string) $text), $matches)) {
            return [null, null];
        }

        $value = (float) str_replace(',', '.', $matches[1]);
        $unit = match (strtolower($matches[2])) {
            'g', 'gram', 'grams' => 'g',
            'kg', 'kilogram', 'kilograms' => 'kg',
            'ml', 'milliliter', 'milliliters', 'millilitre', 'millilitres' => 'ml',
            'l', 'liter', 'liters', 'litre', 'litres' => 'l',
            'oz', 'ounce', 'ounces' => 'oz',
            'lb', 'lbs', 'lb.', 'lbs.', 'pound', 'pounds' => 'lb',
            default => 'fl oz',
        };

        return $value > 0 && $value <= 99999999.99 ? [$value, $unit] : [null, null];
    }

    public static function label(mixed $value, ?string $unit): ?string
    {
        if (! is_numeric($value) || (float) $value <= 0 || $unit === null || ! WeightUnit::tryFrom($unit)) {
            return null;
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.').' '.$unit;
    }
}
