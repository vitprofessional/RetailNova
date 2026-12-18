<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\SaleProduct;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What customers owe and how later payments settle it.
 *
 * "Due" follows the sale screen's previous-due rule: grand total minus paid
 * amount over the customer's live (not cancelled) sales.
 */
class CustomerDues
{
    /** Days after which an unpaid sale counts as overdue. */
    public const OVERDUE_DAYS = 30;

    public static function dueSql(string $customerColumn = 'customers.id'): string
    {
        return '(SELECT COALESCE(SUM(COALESCE(sp.grandTotal, 0) - COALESCE(sp.paidAmount, 0)), 0) FROM sale_products sp '
            .'WHERE sp.customerId = '.$customerColumn.' AND sp.deleted_at IS NULL)';
    }

    public static function totalPurchasesSql(string $customerColumn = 'customers.id'): string
    {
        return '(SELECT COALESCE(SUM(COALESCE(sp.grandTotal, 0)), 0) FROM sale_products sp '
            .'WHERE sp.customerId = '.$customerColumn.' AND sp.deleted_at IS NULL)';
    }

    public static function lastSaleAtSql(string $customerColumn = 'customers.id'): string
    {
        return '(SELECT MAX(sp.created_at) FROM sale_products sp WHERE sp.customerId = '.$customerColumn.' AND sp.deleted_at IS NULL)';
    }

    public static function lastSaleAmountSql(string $customerColumn = 'customers.id'): string
    {
        return '(SELECT COALESCE(sp.grandTotal, 0) FROM sale_products sp WHERE sp.customerId = '.$customerColumn
            .' AND sp.deleted_at IS NULL ORDER BY sp.created_at DESC, sp.id DESC LIMIT 1)';
    }

    /** When the oldest sale that still has money owing was made. */
    public static function oldestUnpaidAtSql(string $customerColumn = 'customers.id'): string
    {
        return '(SELECT MIN(sp.created_at) FROM sale_products sp WHERE sp.customerId = '.$customerColumn
            .' AND sp.deleted_at IS NULL AND (COALESCE(sp.grandTotal, 0) - COALESCE(sp.paidAmount, 0)) > 0.004)';
    }

    public static function overdueSince(): string
    {
        return Carbon::now()->subDays(self::OVERDUE_DAYS)->toDateTimeString();
    }

    /** Unpaid live sales of a customer, oldest first (the order payments settle them). */
    public function unpaidSales(Customer $customer)
    {
        return SaleProduct::withoutGlobalScope('business')
            ->where('businessId', $customer->businessId)
            ->where('customerId', $customer->id)
            ->whereRaw('(COALESCE(grandTotal, 0) - COALESCE(paidAmount, 0)) > 0.004')
            ->orderBy('created_at')->orderBy('id');
    }

    public function dueFor(Customer $customer): float
    {
        return round((float) $this->unpaidSales($customer)->get()
            ->sum(fn (SaleProduct $sale) => (float) $sale->grandTotal - (float) $sale->paidAmount), 2);
    }

    /**
     * Records a payment and spreads it over the customer's unpaid sales, oldest first.
     * A payment larger than what is owed is refused, so nothing is left unexplained.
     */
    public function receive(Customer $customer, float $amount, string $method, ?string $paidAt, ?string $note, ?AdminUser $receiver): CustomerPayment
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('customers.payment_amount_required')]);
        }
        if (!in_array($method, CustomerPayment::METHODS, true)) {
            throw ValidationException::withMessages(['payment_method' => __('customers.payment_method_invalid')]);
        }

        return DB::transaction(function () use ($customer, $amount, $method, $paidAt, $note, $receiver) {
            $sales = $this->unpaidSales($customer)->lockForUpdate()->get();
            $owed = round($sales->sum(fn (SaleProduct $sale) => (float) $sale->grandTotal - (float) $sale->paidAmount), 2);
            if ($owed <= 0) {
                throw ValidationException::withMessages(['amount' => __('customers.payment_nothing_due')]);
            }
            if ($amount - $owed > 0.004) {
                throw ValidationException::withMessages(['amount' => __('customers.payment_exceeds_due', ['due' => number_format($owed, 2)])]);
            }

            $payment = CustomerPayment::query()->create([
                'businessId' => $customer->businessId,
                'customer_id' => $customer->id,
                'amount' => $amount,
                'payment_method' => $method,
                'paid_at' => $paidAt ?: Carbon::today()->toDateString(),
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'received_by' => $receiver?->id,
            ]);

            $left = $amount;
            foreach ($sales as $sale) {
                if ($left <= 0.004) {
                    break;
                }
                $grand = (float) $sale->grandTotal;
                $saleDue = round($grand - (float) $sale->paidAmount, 2);
                $share = round(min($saleDue, $left), 2);
                $sale->paidAmount = round((float) $sale->paidAmount + $share, 2);
                $sale->curDue = max(0, round($grand - (float) $sale->paidAmount, 2));
                $sale->invoiceDue = $sale->curDue;
                $sale->save();
                $payment->allocations()->create(['sale_product_id' => $sale->id, 'amount' => $share]);
                $left = round($left - $share, 2);
            }

            return $payment;
        });
    }
}
