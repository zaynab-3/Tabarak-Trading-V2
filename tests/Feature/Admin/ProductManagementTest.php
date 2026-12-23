<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_creation_requires_valid_data(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.products.store'), ['status' => 'published'])
            ->assertSessionHasErrors('name');
    }

    public function test_admin_can_create_products_with_unique_server_generated_slugs(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $payload = ['name' => 'Sea Salt Cashews', 'category_id' => $category->id, 'status' => 'published', 'is_featured' => true];

        $this->actingAs($admin)->post(route('admin.products.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.products.store'), $payload)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['slug' => 'sea-salt-cashews']);
        $this->assertDatabaseHas('products', ['slug' => 'sea-salt-cashews-2']);
    }

    public function test_products_are_filtered_on_the_server(): void
    {
        $admin = User::factory()->admin()->create();
        Product::factory()->create(['name' => 'Coffee Beans']);
        Product::factory()->create(['name' => 'Roasted Almonds']);

        $this->actingAs($admin)->get(route('admin.products.index', ['search' => 'Coffee']))
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Products/Index')->has('products.data', 1)->where('products.data.0.name', 'Coffee Beans'));
    }

    public function test_net_weight_requires_a_valid_pair_and_is_saved_without_reordering_the_product(): void
    {
        $admin = User::factory()->admin()->create();
        $payload = ['name' => 'Loacker Classic', 'status' => 'published', 'allows_open_quantity' => true, 'pack_quantity' => 18];

        foreach ([
            [['weight_value' => 175], 'weight_unit'],
            [['weight_unit' => 'g'], 'weight_value'],
            [['weight_value' => 0, 'weight_unit' => 'g'], 'weight_value'],
            [['weight_value' => '1.234', 'weight_unit' => 'kg'], 'weight_value'],
        ] as [$fields, $error]) {
            $this->actingAs($admin)->post(route('admin.products.store'), $payload + $fields)
                ->assertSessionHasErrors($error);
        }

        $this->actingAs($admin)->post(route('admin.products.store'), $payload + ['weight_value' => 175, 'weight_unit' => 'g'])
            ->assertSessionHasNoErrors();
        $product = Product::query()->where('name', 'Loacker Classic')->firstOrFail();
        $this->assertSame('175.00', $product->weight_value);
        $this->assertSame('g', $product->weight_unit);
        $this->assertSame('175 g · case of 18 · Open quantity', \App\Support\ProductPackLabel::for($product));

        $product->update(['published_at' => now()->subDays(2)]);
        $publishedAt = $product->fresh()->published_at;
        $this->actingAs($admin)->put(route('admin.products.update', $product), $payload + ['weight_value' => '6.25', 'weight_unit' => 'oz'])
            ->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertSame('6.25', $product->weight_value);
        $this->assertSame('oz', $product->weight_unit);
        $this->assertTrue($publishedAt->equalTo($product->published_at));

        $this->actingAs($admin)->put(route('admin.products.update', $product), $payload + ['weight_value' => null, 'weight_unit' => null])
            ->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->weight_value);
        $this->assertNull($product->fresh()->weight_unit);
    }

    public function test_regular_user_cannot_create_a_product(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('admin.products.store'), ['name' => 'Blocked', 'status' => 'draft'])
            // Admin middleware intentionally hides protected routes from non-admins.
            ->assertNotFound();

        $this->assertDatabaseMissing('products', ['name' => 'Blocked']);
    }
}
