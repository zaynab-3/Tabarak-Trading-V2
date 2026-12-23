<?php

namespace Tests\Feature\Admin;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Product;
use App\Models\User;
use App\Services\Products\ProductDuplicateReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductDuplicateReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_alternate_packaging_is_flagged_but_known_variants_are_not_merged(): void
    {
        $brand = Brand::factory()->create(['name' => 'Loacker']);
        $base = ['brand_id' => $brand->id, 'sku' => null, 'weight_value' => 250, 'weight_unit' => 'g', 'pack_quantity' => 10];
        $original = Product::factory()->create(array_replace($base, ['name' => 'Loacker Quadratini Lemon (250g)']));
        $alternate = Product::factory()->create(array_replace($base, ['name' => 'Loacker Quadratini Lemon (250g) – alternate packaging', 'status' => ProductStatus::Draft]));
        Product::factory()->create(array_replace($base, ['name' => 'Loacker Quadratini Lemon (250g)', 'weight_value' => 175]));
        Product::factory()->create(array_replace($base, ['name' => 'Loacker Quadratini Lemon (250g)', 'pack_quantity' => 18]));
        Product::factory()->create(array_replace($base, ['name' => 'Loacker Quadratini Chocolate (250g)']));
        Product::factory()->create(array_replace($base, ['name' => 'Loacker Quadratini Lemon (250g)', 'status' => ProductStatus::Archived]));
        Product::factory()->create(array_replace($base, ['name' => 'Loacker Quadratini Lemon (250g)', 'brand_id' => Brand::factory()->create()->id]));

        $pairs = app(ProductDuplicateReview::class)->candidates();
        $this->assertCount(1, $pairs);
        $this->assertSame($original->id, $pairs->first()['first_id']);
        $this->assertSame($alternate->id, $pairs->first()['second_id']);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.products.duplicates.index'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Products/Duplicates')
                ->has('candidates.data', 1)->where('candidates.data.0.first.id', $original->id)
                ->where('candidates.data.0.second.id', $alternate->id));
        $this->assertDatabaseCount('products', 7);
        $this->assertSame(ProductStatus::Draft, $alternate->fresh()->status);
        $this->actingAs(User::factory()->create())->get(route('admin.products.duplicates.index'))->assertNotFound();
    }

    public function test_equivalent_metric_sizes_are_candidates_but_distinct_skus_are_not(): void
    {
        $brand = Brand::factory()->create();
        $a = Product::factory()->create(['brand_id' => $brand->id, 'name' => 'Sample Candy', 'sku' => null, 'weight_value' => 500, 'weight_unit' => 'g']);
        $b = Product::factory()->create(['brand_id' => $brand->id, 'name' => 'sample candy', 'sku' => null, 'weight_value' => 0.5, 'weight_unit' => 'kg']);
        $first = Product::factory()->create(['brand_id' => $brand->id, 'name' => 'Separate SKU', 'sku' => 'FIRST', 'weight_value' => 500, 'weight_unit' => 'g']);
        Product::factory()->create(['brand_id' => $brand->id, 'name' => 'Separate SKU', 'sku' => 'SECOND', 'weight_value' => 500, 'weight_unit' => 'g']);

        $pairs = app(ProductDuplicateReview::class)->candidates();
        $this->assertCount(1, $pairs);
        $this->assertSame($a->id, $pairs->first()['first_id']);
        $this->assertSame($b->id, $pairs->first()['second_id']);
        $this->assertDatabaseHas('products', ['id' => $first->id, 'sku' => 'FIRST']);
    }
}
