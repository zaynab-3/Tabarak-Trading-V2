<?php

namespace Tests\Feature\Admin;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\ProductDetailsRevision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BulkProductDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_details_respects_filters_and_catalogue_order(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $brand = Brand::factory()->create();
        $base = ['category_id' => $category->id, 'brand_id' => $brand->id];
        $missing = Product::factory()->create($base + ['catalogue_sort_order' => 10, 'weight_value' => null, 'weight_unit' => null, 'unit_price' => 12]);
        $unpriced = Product::factory()->create($base + ['catalogue_sort_order' => 20, 'unit_price' => null]);
        Product::factory()->create($base + ['catalogue_sort_order' => 30, 'unit_price' => 25]);
        Product::factory()->create(['weight_value' => null, 'weight_unit' => null, 'unit_price' => null]);

        $this->actingAs($admin)->get(route('admin.products.bulk.index', [
            'category' => $category->id, 'brand' => $brand->id, 'missing' => 'any',
        ]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Products/BulkDetails')
            ->has('products.data', 2)->where('products.data.0.id', $missing->id)
            ->where('products.data.0.revision', ProductDetailsRevision::for($missing))
            ->where('products.data.1.id', $unpriced->id));

        $this->actingAs($admin)->get(route('admin.products.bulk.index', ['category' => $category->id, 'missing' => 'weight']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.id', $missing->id));
    }

    public function test_bulk_updates_only_explicit_fields_and_does_not_publish_or_reorder(): void
    {
        $admin = User::factory()->admin()->create();
        $first = Product::factory()->create([
            'catalogue_sort_order' => 18, 'weight_value' => 175, 'weight_unit' => 'g', 'pack_quantity' => 18,
            'status' => ProductStatus::Published, 'unit_price' => null, 'published_at' => now()->subDays(4),
        ])->fresh();
        $draft = Product::factory()->create([
            'catalogue_sort_order' => 22, 'status' => ProductStatus::Draft, 'published_at' => null,
        ])->fresh();
        $other = Product::factory()->create(['unit_price' => 20]);
        $publishedAt = $first->published_at;
        $url = route('admin.products.bulk.index');

        $this->actingAs($admin)->from($url)->put(route('admin.products.bulk.update'), ['items' => [
            $this->item($first, ['unit_price' => '18.25']),
            $this->item($draft, ['weight_value' => '0.25', 'weight_unit' => 'kg', 'pack_quantity' => 10, 'unit_price' => 30]),
        ]])->assertRedirect($url)->assertSessionHasNoErrors();

        $first->refresh();
        $draft->refresh();
        $this->assertSame('18.25', $first->unit_price);
        $this->assertSame('175.00', $first->weight_value);
        $this->assertSame('g', $first->weight_unit);
        $this->assertSame(18, (int) $first->pack_quantity);
        $this->assertSame(18, $first->catalogue_sort_order);
        $this->assertTrue($publishedAt->equalTo($first->published_at));
        $this->assertSame(ProductStatus::Draft, $draft->status);
        $this->assertNull($draft->published_at);
        $this->assertSame(22, $draft->catalogue_sort_order);
        $this->assertSame('0.25', $draft->weight_value);
        $this->assertSame('kg', $draft->weight_unit);
        $this->assertSame(10, (int) $draft->pack_quantity);
        $this->assertSame('20.00', $other->fresh()->unit_price);

        $this->actingAs($admin)->from($url)->put(route('admin.products.bulk.update'), ['items' => [
            $this->item($first, ['weight_value' => null, 'weight_unit' => null, 'unit_price' => null]),
        ]])->assertSessionHasNoErrors();
        $this->assertNull($first->fresh()->weight_value);
        $this->assertNull($first->fresh()->weight_unit);
        $this->assertNull($first->fresh()->unit_price);
        $this->assertSame(18, (int) $first->fresh()->pack_quantity);
    }

    public function test_invalid_stale_and_duplicate_rows_are_rejected_atomically(): void
    {
        $admin = User::factory()->admin()->create();
        $first = Product::factory()->create(['unit_price' => 12])->fresh();
        $second = Product::factory()->create(['unit_price' => 13])->fresh();
        $valid = $this->item($first, ['unit_price' => 25]);
        $url = route('admin.products.bulk.update');

        foreach ([
            [$valid, $this->item($second, ['weight_value' => 120])],
            [$valid, $this->item($second, ['weight_value' => null, 'weight_unit' => 'g'])],
            [$valid, $this->item($second, ['unit_price' => '12.345'])],
            [$valid, $this->item($second, ['pack_quantity' => '12.5'])],
            [$valid, $this->item($second, ['status' => 'published'])],
            [$valid, $valid],
            [$valid, array_replace($this->item($second, ['unit_price' => 30]), ['revision' => str_repeat('0', 64)])],
            [$valid, array_replace($this->item($second, ['unit_price' => 30]), ['id' => 999999])],
        ] as $items) {
            $this->actingAs($admin)->putJson($url, ['items' => $items])->assertUnprocessable();
            $this->assertSame('12.00', $first->fresh()->unit_price);
            $this->assertSame('13.00', $second->fresh()->unit_price);
        }

        $stale = $this->item($second, ['unit_price' => 30]);
        $second->update(['unit_price' => 19]);
        $this->actingAs($admin)->putJson($url, ['items' => [$valid, $stale]])
            ->assertUnprocessable();
        $this->assertSame('12.00', $first->fresh()->unit_price);
        $this->actingAs(User::factory()->create())->putJson($url, ['items' => [$valid]])->assertNotFound();
    }

    private function item(Product $product, array $changes): array
    {
        return [
            'id' => $product->id,
            'revision' => ProductDetailsRevision::for($product),
            'changes' => $changes,
        ];
    }
}
