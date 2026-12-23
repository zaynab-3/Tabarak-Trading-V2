<?php

namespace App\Http\Controllers\Storefront;

use App\Actions\Orders\PlaceOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StoreOrderRequest;
use App\Models\Order;
use App\Services\Orders\InvoiceCompanyDetails;
use App\Services\Orders\InvoicePdf;
use App\Services\Orders\OrderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, PlaceOrder $action): RedirectResponse
    {
        $order = $action->handle(
            customerName: trim((string) $request->validated('customer_name')),
            customerPhone: (string) $request->validated('customer_phone'),
            purchaseOrderNumber: $request->validated('purchase_order_number'),
            billingAddress: $request->validated('billing_address'),
            shippingAddress: $request->validated('shipping_address'),
        );

        return redirect()->route('orders.show', $order)
            ->with('success', 'Order sent to Tabarak Trading.');
    }

    public function show(Order $order, OrderPresenter $presenter): Response
    {
        $order->load('items');

        return Inertia::render('Storefront/OrderShow', ['order' => $presenter->detail($order)]);
    }

    public function invoice(Order $order, Request $request, InvoicePdf $invoice): SymfonyResponse
    {
        $pdf = $invoice->make($order);
        $filename = $order->order_number.'.pdf';

        $response = $request->boolean('inline')
            ? $pdf->stream($filename)
            : $pdf->download($filename);

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function receipt(Order $order, Request $request): SymfonyResponse
    {
        $data = $request->validate(['width' => ['nullable', 'in:58,80']]);
        $order->loadMissing('items');

        return response()->view('orders.receipt', [
            'order' => $order,
            'width' => (int) ($data['width'] ?? 80),
            'company' => InvoiceCompanyDetails::get(),
            'printedAt' => now('America/Detroit'),
        ], 200, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
