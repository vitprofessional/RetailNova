<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use OwenIt\Auditing\Auditable;

use App\Models\Concerns\ScopesByBusiness;

class InvoiceItem extends Model implements AuditableContract
{
    use Auditable, ScopesByBusiness, SoftDeletes;
    protected $fillable = [
        'saleId', 'purchaseId', 'qty', 'warranty_days', 'salePrice', 'discountAmount', 'buyPrice', 
        'totalSale', 'totalPurchase', 'profitTotal', 'profitMargin', 'isBackorder', 
        'vatPercent', 'vatAmount', 'salePriceIncVat', 'vatIncluded', 'businessId'
    ];

    protected $casts = [
        'qty' => 'integer',
        'salePrice' => 'decimal:2',
        'discountAmount' => 'decimal:2',
        'buyPrice' => 'decimal:2',
        'totalSale' => 'decimal:2',
        'totalPurchase' => 'decimal:2',
        'profitTotal' => 'decimal:2',
        'profitMargin' => 'decimal:2',
        'vatPercent' => 'decimal:2',
        'vatAmount' => 'decimal:2',
        'salePriceIncVat' => 'decimal:2',
        'isBackorder' => 'boolean',
        'vatIncluded' => 'boolean',
    ];

    /**
     * The line's discount after its quantity changes (a return or an edit): it keeps the same share
     * of the line, so the price per unit the customer paid stays the same.
     */
    public function discountForQuantity(int $newQty): float
    {
        $oldQty = (int) $this->getOriginal('qty') ?: (int) $this->qty;
        $discount = (float) ($this->discountAmount ?? 0);
        if ($discount <= 0 || $oldQty <= 0 || $newQty <= 0) {
            return 0.0;
        }
        return round($discount * $newQty / $oldQty, 2, PHP_ROUND_HALF_UP);
    }

    /** What the customer paid for one unit of this line, after its discount. */
    public function netUnitPrice(): float
    {
        $qty = max(1, (int) $this->qty);
        return ((float) $this->salePrice * $qty - (float) ($this->discountAmount ?? 0)) / $qty;
    }

    protected $auditExclude = [
        'updated_at'
    ];

    /**
     * Get the sale that owns the invoice item.
     */
    public function sale()
    {
        return $this->belongsTo(SaleProduct::class, 'saleId');
    }

    /**
     * Get the purchase for the invoice item.
     */
    public function purchase()
    {
        return $this->belongsTo(PurchaseProduct::class, 'purchaseId');
    }
}
