<?php

namespace App\Support;

final class ProductCaseQuantity
{
    public static function parse(mixed $value): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        // Never interpret a size, a multipack expression or a barcode as a count.
        if (! preg_match('/^(?:case of\s+)?(\d+)(?:\s*(?:count|ct\.?|per case|pcs? per case|pieces? per case|packs? per case))?$/i', trim((string) $value), $matches)) {
            return null;
        }

        $count = (int) $matches[1];

        return $count >= 1 && $count <= 100000 ? $count : null;
    }
}
