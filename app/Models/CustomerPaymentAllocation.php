<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The share of a customer payment that was applied to one sale. */
class CustomerPaymentAllocation extends Model
{
    protected $fillable = ['customer_payment_id', 'sale_product_id', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(CustomerPayment::class, 'customer_payment_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(SaleProduct::class, 'sale_product_id')->withTrashed();
    }
}
