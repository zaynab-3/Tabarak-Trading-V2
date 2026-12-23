<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\CompanyPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoiceReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_uses_saved_invoice_values_at_both_paper_widths(): void
    {
        $order = $this->makeOrder();

        foreach ([58 => 48, 80 => 72] as $width => $printableWidth) {
            $response = $this->get(route('orders.receipt', ['order' => $order, 'width' => $width]));
            $response->assertOk()
                ->assertViewHas('width', $width)
                ->assertSee('width: '.$printableWidth.'mm;', false)
                ->assertSee($order->order_number)
                ->assertSee('Sample & Market')
                ->assertSee('PO-1184')
                ->assertSee('11/15/2026')
                ->assertSee('Check #:')
                ->assertSee('8851')
                ->assertSee('Kinder Joy Girls')
                ->assertSee('20 g · case of 24')
                ->assertSee('3 × $18.00')
                ->assertSee('$54.00')
                ->assertSee(CompanyPolicy::lines()[0])
                ->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        }

        $this->get(route('orders.receipt', $order))->assertOk()->assertViewHas('width', 80);
    }

    public function test_receipt_rejects_invalid_widths_and_unknown_order_tokens(): void
    {
        $order = $this->makeOrder();

        $this->getJson(route('orders.receipt', ['order' => $order, 'width' => 99]))
            ->assertUnprocessable()->assertJsonValidationErrors('width');
        $this->get(route('orders.receipt', ['order' => Str::uuid()->toString()]))->assertNotFound();
    }

    private function makeOrder(): Order
    {
        $order = Order::query()->create([
            'order_number' => 'TT-RECEIPT-001',
            'public_token' => (string) Str::uuid(),
            'customer_name' => 'Sample & Market',
            'customer_phone' => '+12485551234',
            'purchase_order_number' => 'PO-1184',
            'billing_address' => "14319 Ford Rd\nDearborn, MI",
            'delivery_date' => '2026-11-15',
            'payment_method' => 'check',
            'check_number' => '8851',
            'status' => OrderStatus::Pending,
            'currency' => 'USD',
            'subtotal' => '54.00',
            'total' => '54.00',
            'submitted_at' => now(),
        ]);
        $order->items()->create([
            'product_name' => 'Kinder Joy Girls',
            'product_sku' => 'KJ-20',
            'pack_label' => '20 g · case of 24',
            'quantity' => 3,
            'unit_price' => '18.00',
            'line_total' => '54.00',
            'stock_reserved' => 0,
        ]);

        return $order;
    }
}
