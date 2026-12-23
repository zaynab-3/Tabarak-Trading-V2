<?php

namespace App\Services\Products;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Support\ProductNetWeight;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class ProductDuplicateReview
{
    /**
     * Return candidates, not confirmed duplicates. Do not strip flavors,
     * sizes, counts, or product family names.
     *
     * @return Collection<int, array{first_id: int, second_id: int, reason: string}>
     */
    public function candidates(): Collection
    {
        $products = Product::query()->where('status', '!=', ProductStatus::Archived)
            ->orderBy('id')->get(['id', 'name', 'brand_id', 'sku', 'weight_value', 'weight_unit', 'pack_quantity']);
        $groups = $products->groupBy(fn (Product $product) => ($product->brand_id ?? 'unbranded').':'.$this->nameKey($product->name));
        $pairs = collect();

        foreach ($groups as $group) {
            $group = $group->values();
            for ($i = 0; $i < $group->count(); $i++) {
                for ($j = $i + 1; $j < $group->count(); $j++) {
                    $first = $group[$i];
                    $second = $group[$j];
                    if (! $this->compatible($first, $second)) {
                        continue;
                    }
                    $pairs->push([
                        'first_id' => $first->id,
                        'second_id' => $second->id,
                        'reason' => $this->normalized($first->name) === $this->normalized($second->name)
                            ? 'Matching product name'
                            : 'Same product name with an alternate-packaging label',
                    ]);
                }
            }
        }

        return $pairs;
    }

    private function normalized(string $name): string
    {
        return Str::of($name)->lower()->replaceMatches('/[^\p{L}\p{N}]+/u', ' ')->squish()->toString();
    }

    private function nameKey(string $name): string
    {
        // Only strip the explicit alternative-packaging suffix. Every other
        // token, including pack/size/flavor labels, remains part of identity.
        return trim((string) preg_replace('/\s+(?:alternate|alternative) packaging$/u', '', $this->normalized($name)));
    }

    private function compatible(Product $first, Product $second): bool
    {
        if (filled($first->sku) && filled($second->sku) && strcasecmp($first->sku, $second->sku) !== 0) {
            return false;
        }

        if ($first->pack_quantity !== null && $second->pack_quantity !== null
            && (int) $first->pack_quantity !== (int) $second->pack_quantity) {
            return false;
        }

        $firstWeight = $this->weightKey($first);
        $secondWeight = $this->weightKey($second);

        return $firstWeight === null || $secondWeight === null || $firstWeight === $secondWeight;
    }

    private function weightKey(Product $product): ?string
    {
        if (ProductNetWeight::label($product->weight_value, $product->weight_unit) === null) {
            return null;
        }

        $value = (float) $product->weight_value;
        $unit = $product->weight_unit;
        if ($unit === 'kg' || $unit === 'l') {
            $value *= 1000;
            $unit = $unit === 'kg' ? 'g' : 'ml';
        }

        return number_format($value, 2, '.', '').' '.$unit;
    }
}
