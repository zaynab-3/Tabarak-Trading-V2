<?php

namespace App\Actions\Products;

use App\DTOs\ProductData;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Services\Products\UniqueSlugGenerator;
use Illuminate\Support\Facades\DB;

class UpdateProduct
{
    public function __construct(private readonly UniqueSlugGenerator $slugs) {}

    public function handle(Product $product, ProductData $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            $attributes = $data->toAttributes();
            if ($data->status === ProductStatus::Published && $product->status === ProductStatus::Published && $product->published_at !== null) {
                $attributes['published_at'] = $product->published_at;
            }
            // Moving to a different category invalidates the previous
            // category's position; the item can be arranged in its new group.
            if ($product->category_id != $data->categoryId) {
                $attributes['catalogue_sort_order'] = null;
            }
            $product->update([
                ...$attributes,
                'slug' => $this->slugs->generate(Product::class, $data->name, $product->id),
            ]);

            return $product->refresh();
        });
    }
}
