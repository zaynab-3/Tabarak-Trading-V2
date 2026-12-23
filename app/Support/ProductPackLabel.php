<?php

namespace App\Support;

use App\Models\Product;

final class ProductPackLabel
{
    public static function for(Product $product): string
    {
        $weight = ProductNetWeight::label($product->weight_value, $product->weight_unit);
        $case = $product->pack_quantity ? 'case of '.$product->pack_quantity : null;
        $quantity = $product->allows_open_quantity ? 'Open quantity' : null;

        return collect([$weight, $case, $quantity])->filter()->join(' · ') ?: 'Wholesale format';
    }
}
