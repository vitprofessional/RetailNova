<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The share of a supplier payment applied to one purchase invoice (or one older purchase line). */
class SupplierPaymentAllocation extends Model
{
    protected $fillable = ['supplier_payment_id', 'purchase_invoice_id', 'purchase_product_id', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class, 'supplier_payment_id');
    }
}
