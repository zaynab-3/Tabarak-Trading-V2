<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>Receipt {{ $order->order_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #000; background: #f2f2f2; font: 14px/1.35 Arial, sans-serif; }
        .toolbar { max-width: 460px; margin: 0 auto; padding: 16px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .toolbar a, .toolbar button { min-height: 44px; padding: 10px 14px; border: 1px solid #000; border-radius: 6px; background: #fff; color: #000; font: inherit; text-decoration: none; cursor: pointer; display: inline-flex; align-items: center; }
        .toolbar button, .toolbar a[aria-current] { background: #000; color: #fff; font-weight: bold; }
        .toolbar p { margin: 0; width: 100%; font-size: 12px; }
        .receipt { width: {{ $width === 58 ? 48 : 72 }}mm; max-width: 100%; margin: 0 auto 16px; padding: 10px 2mm; background: #fff; font-size: {{ $width === 58 ? 10 : 11 }}px; overflow-wrap: anywhere; }
        h1 { font-size: 15px; margin: 0 0 4px; }
        h2 { font-size: 12px; margin: 0 0 3px; }
        p { margin: 2px 0; }
        .center { text-align: center; }
        .section { border-top: 1px dashed #000; margin-top: 8px; padding-top: 7px; }
        .address { white-space: pre-line; }
        .item { padding: 5px 0; border-bottom: 1px dotted #000; break-inside: avoid; page-break-inside: avoid; }
        .row { display: flex; justify-content: space-between; gap: 5px; align-items: baseline; }
        .amount { text-align: right; font-weight: bold; white-space: nowrap; }
        .total { font-size: 14px; font-weight: bold; margin-top: 5px; }
        .signature { height: 17px; border-bottom: 1px solid #000; margin-bottom: 5px; }
        .signatures { break-inside: avoid; page-break-inside: avoid; }
        .policy p { margin: 4px 0; }
        @page { margin: 0; }
        @media print {
            html, body { background: #fff; margin: 0; padding: 0; }
            .toolbar { display: none !important; }
            .receipt { margin: 0 auto; padding: 0 1mm; }
        }
    </style>
</head>
<body>
    @php
        $shipAddress = filled($order->shipping_address) ? $order->shipping_address : $order->billing_address;
        $policyLines = collect(preg_split('/\r\n|\r|\n/', (string) $company['policy']))->map(fn ($line) => trim($line))->filter();
        $paymentMethod = $order->payment_method?->value;
    @endphp

    <nav class="toolbar" aria-label="Receipt controls">
        <button type="button" id="print-receipt">Print receipt</button>
        <a href="{{ route('orders.receipt', ['order' => $order, 'width' => 80]) }}" @if ($width === 80) aria-current="page" @endif>80 mm</a>
        <a href="{{ route('orders.receipt', ['order' => $order, 'width' => 58]) }}" @if ($width === 58) aria-current="page" @endif>58 mm</a>
        <a href="{{ route('orders.show', $order) }}">View order</a>
        <p>Select the receipt width, then choose your printer and matching paper size in the print dialog.</p>
    </nav>

    <main class="receipt" aria-label="Invoice receipt">
        <header class="center">
            <h1>{{ $company['name'] }}</h1>
            <p>{{ $company['address_line_1'] }}</p>
            <p>{{ $company['address_line_2'] }}</p>
            <p>{{ $company['phone'] }}</p>
            <p>{{ $company['email'] }}</p>
        </header>

        <section class="section">
            <h2 class="center">INVOICE</h2>
            <p><strong>Invoice #:</strong> {{ $order->order_number }}</p>
            <p><strong>Order date:</strong> {{ $order->submitted_at?->timezone('America/Detroit')->format('m/d/Y') }}</p>
            <p><strong>Print date:</strong> {{ $printedAt->format('m/d/Y') }}</p>
        </section>
        <section class="section">
            <h2>Bill to</h2>
            <p><strong>{{ $order->customer_name }}</strong></p>
            <p class="address">{{ $order->billing_address }}</p>
            <p>{{ $order->customer_phone }}</p>
            <h2 style="margin-top: 6px">Ship to</h2>
            <p class="address">{{ $shipAddress }}</p>
            <p><strong>PO #:</strong> {{ $order->purchase_order_number ?: '—' }}</p>
            <p><strong>Delivery:</strong> {{ $order->delivery_date?->format('m/d/Y') ?: '—' }}</p>
            <p><strong>Payment:</strong> {{ $paymentMethod ? ucfirst($paymentMethod) : '—' }}</p>
            @if ($paymentMethod === 'check')
                <p><strong>Check #:</strong> {{ $order->check_number ?: '—' }}</p>
            @endif
        </section>
        <section class="section">
            <h2>Items</h2>
            @foreach ($order->items as $item)
                <div class="item">
                    <strong>{{ $item->product_name }}</strong>
                    @if ($item->product_sku)<p>SKU: {{ $item->product_sku }}</p>@endif
                    @if ($item->pack_label)<p>{{ $item->pack_label }}</p>@endif
                    <div class="row">
                        <span>{{ number_format($item->quantity) }} × ${{ number_format((float) $item->unit_price, 2) }}</span>
                        <span class="amount">${{ number_format((float) $item->line_total, 2) }}</span>
                    </div>
                </div>
            @endforeach
            <p class="row"><span>Subtotal</span><span class="amount">${{ number_format((float) $order->subtotal, 2) }}</span></p>
            <p class="row total"><span>Total (USD)</span><span class="amount">${{ number_format((float) $order->total, 2) }}</span></p>
        </section>
        <section class="section signatures">
            <p>By signing below, the receiving party acknowledges receipt of the merchandise and the Company Policy printed on this invoice.</p>
            <p>Received by:</p><div class="signature"></div>
            <p>Signature:</p><div class="signature"></div>
            <p>Delivered by:</p><div class="signature"></div>
            <p>Signature:</p><div class="signature"></div>
        </section>
        <section class="section policy">
            <h2>Company policy</h2>
            @foreach ($policyLines as $line)
                <p>{{ $line }}</p>
            @endforeach
            <p>Policy language is printed for business records and is subject to applicable law.</p>
        </section>
    </main>
    <script>
        document.getElementById('print-receipt').addEventListener('click', function () { window.print(); });
    </script>
</body>
</html>
