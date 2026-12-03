<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Invoice;

class UpdateBillRequest extends SupplierInvoiceRequest
{
    protected function invoiceToIgnore(): ?string
    {
        $invoice = $this->route('bill');

        return $invoice instanceof Invoice ? $invoice->id : null;
    }
}
