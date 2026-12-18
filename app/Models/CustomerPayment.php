<?php

namespace App\Models;

use App\Models\Concerns\ScopesByBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money received later from a customer against their unpaid sales (App\Services\CustomerDues). */
class CustomerPayment extends Model
{
    use ScopesByBusiness;

    public const METHODS = ['cash', 'bkash', 'nagad', 'bank'];

    protected $fillable = ['businessId', 'customer_id', 'amount', 'payment_method', 'paid_at', 'note', 'received_by'];

    protected $casts = ['amount' => 'decimal:2', 'paid_at' => 'date'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(CustomerPaymentAllocation::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'received_by');
    }
}
