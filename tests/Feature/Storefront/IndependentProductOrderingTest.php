<?php

namespace Tests\Feature\Storefront;

use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\Product;
use App\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndependentProductOrderingTest extends TestCase
{
    use RefreshDatabase;

    public function test_variants_and_sizes_keep_independent_quantities_and_invoice_lines(): void
    {
        $boys = Product::factory()->create([
            'name' => 'Kinder Joy Boys', 'unit_price' => '18.00',
            'weight_value' => 20, 'pack_quantity' => 24,
            'stock_quantity' => 15, 'allows_open_quantity' => false,
        ]);
        $girls = Product::factory()->create([
            'name' => 'Kinder Joy Girls', 'brand_id' => $boys->brand_id,
            'category_id' => $boys->category_id, 'unit_price' => '18.00',
            'weight_value' => 20, 'pack_quantity' => 24,
            'stock_quantity' => 20, 'allows_open_quantity' => false,
        ]);
        $large = Product::factory()->create([
            'name' => 'Kinder Joy Boys', 'brand_id' => $boys->brand_id,
            'category_id' => $boys->category_id, 'unit_price' => '30.00',
            'weight_value' => 40, 'pack_quantity' => 12,
            'stock_quantity' => null, 'allows_open_quantity' => true,
        ]);

        $this->postJson(route('cart.items.store', $boys), ['quantity' => 2])->assertOk();
        $this->postJson(route('cart.items.store', $girls), ['quantity' => 5])->assertOk();
        $this->postJson(route('cart.items.store', $large), ['quantity' => 1])->assertOk();
        $this->postJson(route('cart.items.store', $boys), ['quantity' => 1])
            ->assertOk()->assertJsonPath('cart.item_count', 9)
            ->assertJsonPath('cart.subtotal', '174.00');

        $items = app(CartService::class)->summary()['items']->keyBy('product.id');
        $this->assertSame(3, $items[$boys->id]['quantity']);
        $this->assertSame(5, $items[$girls->id]['quantity']);
        $this->assertSame(1, $items[$large->id]['quantity']);

        $this->post(route('orders.store'), [
            'customer_name' => 'Sample Market',
            'customer_phone' => '+1 (248) 555-1234',
            'billing_address' => '14319 Ford Rd, Dearborn, MI',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame('174.00', $order->total);
        $this->assertCount(3, $order->items);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id, 'product_id' => $boys->id, 'quantity' => 3,
            'pack_label' => '20 g · case of 24', 'line_total' => '54.00',
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id, 'product_id' => $girls->id, 'quantity' => 5,
            'line_total' => '90.00',
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id, 'product_id' => $large->id, 'quantity' => 1,
            'pack_label' => '40 g · case of 12 · Open quantity', 'line_total' => '30.00',
        ]);
        $this->assertSame(12, $boys->fresh()->stock_quantity);
        $this->assertSame(15, $girls->fresh()->stock_quantity);
    }

    public function test_quantity_limit_rejects_additions_instead_of_silently_truncating(): void
    {
        $open = Product::factory()->create([
            'unit_price' => '1.00', 'allows_open_quantity' => true,
        ]);
        $stocked = Product::factory()->create([
            'unit_price' => '1.00', 'stock_quantity' => 3, 'allows_open_quantity' => false,
        ]);

        $this->postJson(route('cart.items.store', $open), ['quantity' => 998])->assertOk();
        $this->postJson(route('cart.items.store', $open), ['quantity' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->postJson(route('cart.items.store', $stocked), ['quantity' => 2])->assertOk();
        $this->postJson(route('cart.items.store', $stocked), ['quantity' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('cart');

        $items = app(CartService::class)->summary()['items']->keyBy('product.id');
        $this->assertSame(998, $items[$open->id]['quantity']);
        $this->assertSame(2, $items[$stocked->id]['quantity']);
    }

    public function test_unpriced_and_draft_variants_cannot_be_added(): void
    {
        $draft = Product::factory()->create(['status' => ProductStatus::Draft, 'unit_price' => '18.00']);
        $unpriced = Product::factory()->create(['unit_price' => null]);

        foreach ([$draft, $unpriced] as $product) {
            $this->postJson(route('cart.items.store', $product), ['quantity' => 1])
                ->assertUnprocessable()->assertJsonValidationErrors('cart');
        }
        $this->assertSame(0, app(CartService::class)->summary()['item_count']);
    }
}
