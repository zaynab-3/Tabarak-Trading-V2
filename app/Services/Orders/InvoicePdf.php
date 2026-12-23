<?php

namespace App\Services\Orders;

use App\Models\Order;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;
use Barryvdh\DomPDF\PDF;

class InvoicePdf
{
    public function __construct(private readonly InvoiceImageDataUri $images) {}

    public function make(Order $order): PDF
    {
        $order->loadMissing('items');

        return PdfFacade::loadView('pdf.order-invoice', [
            'order' => $order,
            'logo' => $this->images->logo(),
            'printedAt' => now('America/Detroit'),
            'company' => InvoiceCompanyDetails::get(),
        ])->setPaper('letter', 'portrait');
    }
}
