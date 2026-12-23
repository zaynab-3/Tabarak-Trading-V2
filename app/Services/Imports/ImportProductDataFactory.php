<?php

namespace App\Services\Imports;

use App\DTOs\ProductData;
use App\Enums\ProductStatus;
use App\Models\ImportItem;
use App\Models\Product;
use App\Support\ProductCaseQuantity;
use App\Support\ProductNetWeight;
use Illuminate\Support\Str;

class ImportProductDataFactory
{
    public function __construct(private readonly ImportTaxonomyResolver $taxonomy) {}

    /** @param array<string, mixed> $overrides */
    public function make(ImportItem $item, array $overrides = []): ProductData
    {
        $metadata = $item->suggested_metadata ?? [];
        [$weightValue, $weightUnit] = ProductNetWeight::parse($item->suggested_weight);

        // A manual correction replaces the whole pair, including deliberate clearing.
        if (array_key_exists('weight_value', $overrides) || array_key_exists('weight_unit', $overrides)) {
            $weightValue = $overrides['weight_value'] ?? null;
            $weightUnit = $overrides['weight_unit'] ?? null;
        }

        $packQuantity = array_key_exists('pack_quantity', $overrides)
            ? $overrides['pack_quantity']
            : ProductCaseQuantity::parse($metadata['pack_quantity'] ?? null);

        $brandName = array_key_exists('brand', $overrides)
            ? (filled($overrides['brand']) ? trim((string) $overrides['brand']) : null)
            : $item->suggested_brand;

        $sku = array_key_exists('sku', $overrides)
            ? $overrides['sku']
            : $this->availableSku($metadata['sku'] ?? null);

        return ProductData::fromArray([
            'name' => $overrides['name'] ?? $item->suggested_name,
            'brand_id' => $this->taxonomy->brandId($brandName),
            'category_id' => array_key_exists('category_id', $overrides)
                ? (filled($overrides['category_id']) ? (int) $overrides['category_id'] : null)
                : $this->taxonomy->categoryId($item->suggested_category),
            'sku' => $sku,
            'short_description' => array_key_exists('short_description', $overrides)
                ? $overrides['short_description']
                : (filled($metadata['description'] ?? null) ? Str::limit(trim((string) $metadata['description']), 500, '') : null),
            'description' => array_key_exists('description', $overrides)
                ? $overrides['description']
                : null,
            'weight_value' => $weightValue,
            'weight_unit' => $weightUnit,
            'unit_price' => $overrides['unit_price'] ?? null,
            'pack_quantity' => $packQuantity,
            'allows_open_quantity' => (bool) ($overrides['allows_open_quantity'] ?? false),
            'unit_label' => $packQuantity ? 'case' : null,
            'status' => ProductStatus::Published->value,
            'is_featured' => false,
        ]);
    }

    private function availableSku(mixed $value): ?string
    {
        $sku = trim((string) $value);

        return $sku !== '' && ! Product::query()->where('sku', $sku)->exists() ? $sku : null;
    }
}
