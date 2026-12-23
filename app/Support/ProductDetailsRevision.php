<?php

namespace App\Support;

use App\Models\Product;

final class ProductDetailsRevision
{
    public static function for(Product $product): string
    {
        return hash('sha256', json_encode([
            (int) $product->id, $product->name,
            $product->brand_id === null ? null : (int) $product->brand_id,
            $product->category_id === null ? null : (int) $product->category_id,
            $product->status->value, $product->weight_value, $product->weight_unit,
            $product->pack_quantity === null ? null : (int) $product->pack_quantity,
            $product->unit_price,
        ], JSON_THROW_ON_ERROR));
    }
}
