<?php

namespace App\Models;

use App\Models\Concerns\ScopesByBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money paid later to a supplier against unpaid purchases (App\Services\SupplierDues). */
class SupplierPayment extends Model
{
    use ScopesByBusiness;

    public const METHODS = ['cash', 'bkash', 'nagad', 'bank'];

    protected $fillable = ['businessId', 'supplier_id', 'amount', 'payment_method', 'paid_at', 'note', 'paid_by'];

    protected $casts = ['amount' => 'decimal:2', 'paid_at' => 'date'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'paid_by');
    }
}
