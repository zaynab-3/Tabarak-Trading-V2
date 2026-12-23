<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogueOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_and_admin_follow_category_and_product_positions_with_stable_pagination(): void
    {
        $first = Category::factory()->create(['name' => 'European Candy Bar', 'sort_order' => 10]);
        $second = Category::factory()->create(['name' => 'Wafers', 'sort_order' => 20]);
        $brand = Brand::factory()->create(['name' => 'Loacker']);
        $later = Product::factory()->create(['category_id' => $second->id, 'brand_id' => $brand->id, 'name' => 'A Wafer', 'catalogue_sort_order' => 1]);
        $products = collect(range(12, 1))->map(fn ($rank) => Product::factory()->create([
            'category_id' => $first->id, 'brand_id' => $brand->id, 'name' => sprintf('Chocolate %02d', $rank),
            'catalogue_sort_order' => $rank, 'published_at' => now()->subDays($rank),
        ]))->sortBy('catalogue_sort_order')->values();
        $unranked = Product::factory()->create(['category_id' => $first->id, 'brand_id' => $brand->id, 'name' => 'A New Product']);
        $draft = Product::factory()->create(['category_id' => $first->id, 'catalogue_sort_order' => 0, 'status' => 'draft']);

        $this->get(route('shop'))->assertInertia(fn (Assert $page) => $page->component('Storefront/Shop')
            ->where('filters.sort', 'catalogue')->has('products.data', 12)
            ->where('products.data.0.id', $products[0]->id)->where('products.data.11.id', $products[11]->id));
        $this->get(route('shop', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 2)->where('products.data.0.id', $unranked->id)->where('products.data.1.id', $later->id));
        $this->get(route('shop', ['category' => $second->id]))->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)->where('products.data.0.id', $later->id));
        $this->get(route('shop', ['sort' => 'name-asc']))->assertInertia(fn (Assert $page) => $page
            ->where('products.data.0.id', $unranked->id));
        // Explicit newest order remains available independently of catalogue rank.
        $later->update(['published_at' => now()->subMinute()]);
        $this->get(route('shop', ['sort' => 'newest']))->assertInertia(fn (Assert $page) => $page
            ->where('products.data.0.id', $later->id));

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.products.index'))
            ->assertInertia(fn (Assert $page) => $page->where('filters.sort', 'catalogue')
                ->where('products.data.0.id', $draft->id)->where('products.data.1.id', $products[0]->id));
    }

    public function test_reordering_is_category_scoped_atomic_and_rejects_stale_lists(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $foreign = Product::factory()->create(['catalogue_sort_order' => 7]);
        $a = Product::factory()->create(['category_id' => $category->id, 'catalogue_sort_order' => 10, 'unit_price' => 25]);
        $b = Product::factory()->create(['category_id' => $category->id, 'catalogue_sort_order' => 20, 'status' => 'draft']);
        $c = Product::factory()->create(['category_id' => $category->id, 'catalogue_sort_order' => 30, 'status' => 'archived']);
        $url = route('admin.products.order.index', ['category_id' => $category->id]);
        $response = $this->actingAs($admin)->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Order')->has('products', 3)->where('products.0.id', $a->id));
        $revision = $response->viewData('page')['props']['revision'];
        $payload = ['category_id' => $category->id, 'revision' => $revision, 'ids' => [$c->id, $b->id, $a->id]];
        $update = route('admin.products.order.update');

        foreach ([[$a->id, $b->id], [$a->id, $b->id, $foreign->id], [$a->id, $a->id, $c->id]] as $invalid) {
            $this->actingAs($admin)->putJson($update, array_replace($payload, ['ids' => $invalid]))->assertUnprocessable();
            $this->assertSame(10, $a->fresh()->catalogue_sort_order);
        }
        $this->actingAs(User::factory()->create())->putJson($update, $payload)->assertNotFound();
        $before = $a->fresh()->published_at;
        $this->actingAs($admin)->put($update, $payload)->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertSame(3, $a->fresh()->catalogue_sort_order);
        $this->assertSame(2, $b->fresh()->catalogue_sort_order);
        $this->assertSame(1, $c->fresh()->catalogue_sort_order);
        $this->assertSame(7, $foreign->fresh()->catalogue_sort_order);
        $this->assertSame('25.00', $a->fresh()->unit_price);
        $this->assertTrue($before->equalTo($a->fresh()->published_at));
        $this->assertSame('draft', $b->fresh()->status->value);
        $this->actingAs($admin)->putJson($update, $payload)->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->assertSame(3, $a->fresh()->catalogue_sort_order);
    }

    public function test_backfill_uses_exact_reviewed_image_paths_and_preserves_manual_positions(): void
    {
        $ranks = json_decode(file_get_contents(database_path('data/catalogue-20261223-order.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(471, $ranks);
        $this->assertSame(range(1, 471), array_values($ranks));
        $paths = array_keys($ranks);
        // This filename has source-row prefix 029, but actual catalogue rank 15.
        $this->assertStringContainsString('/029-', $paths[14]);
        $products = Product::factory()->count(3)->create();
        foreach ([$paths[14], $paths[0], 'catalogue/other-unrelated.webp'] as $i => $path) {
            $mediaId = DB::table('media')->insertGetId([
                'disk' => 'public', 'path' => $path, 'original_name' => basename($path),
                'mime_type' => 'image/webp', 'extension' => 'webp', 'size' => 100, 'sort_order' => 999,
            ]);
            DB::table('product_images')->insert(['product_id' => $products[$i]->id, 'media_id' => $mediaId, 'is_primary' => true]);
        }
        $products[1]->update(['catalogue_sort_order' => 400]);
        $migration = require database_path('migrations/2026_12_23_000200_backfill_catalogue_sort_order.php');
        $migration->up();
        $this->assertSame(15, $products[0]->fresh()->catalogue_sort_order);
        $this->assertSame(400, $products[1]->fresh()->catalogue_sort_order);
        $this->assertNull($products[2]->fresh()->catalogue_sort_order);
        $products[0]->update(['catalogue_sort_order' => 42]);
        $migration->up();
        $this->assertSame(42, $products[0]->fresh()->catalogue_sort_order);
    }

    public function test_moving_product_to_another_category_clears_its_old_position(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create(['catalogue_sort_order' => 50]);
        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'name' => $product->name, 'category_id' => $category->id, 'status' => 'published',
            'weight_value' => 175, 'weight_unit' => 'g',
        ])->assertSessionHasNoErrors();
        $this->assertSame($category->id, $product->fresh()->category_id);
        $this->assertNull($product->fresh()->catalogue_sort_order);
    }
}
