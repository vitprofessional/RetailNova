<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseProduct;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What the business owes its suppliers and how later payments settle it.
 *
 * "Due" is the same as the supplier list on mobile: the due of purchase invoices plus
 * older purchase lines that have no invoice header.
 */
class SupplierDues
{
    public const OVERDUE_DAYS = 30;

    public static function dueSql(string $supplier = 'suppliers.id'): string
    {
        return '((SELECT COALESCE(SUM(pi.due_amount), 0) FROM purchase_invoices pi WHERE pi.supplier_id = '.$supplier.')'
            .' + (SELECT COALESCE(SUM(pp.dueAmount), 0) FROM purchase_products pp WHERE pp.supplier = '.$supplier.' AND pp.purchase_invoice_id IS NULL))';
    }

    public static function totalPurchasesSql(string $supplier = 'suppliers.id'): string
    {
        return '((SELECT COALESCE(SUM(pi.grand_total), 0) FROM purchase_invoices pi WHERE pi.supplier_id = '.$supplier.')'
            .' + (SELECT COALESCE(SUM(COALESCE(pp.grandTotal, pp.totalAmount, 0)), 0) FROM purchase_products pp WHERE pp.supplier = '.$supplier.' AND pp.purchase_invoice_id IS NULL))';
    }

    public static function lastPurchaseAtSql(string $supplier = 'suppliers.id'): string
    {
        $invoice = '(SELECT MAX(pi.created_at) FROM purchase_invoices pi WHERE pi.supplier_id = '.$supplier.')';
        $legacy = '(SELECT MAX(pp.created_at) FROM purchase_products pp WHERE pp.supplier = '.$supplier.' AND pp.purchase_invoice_id IS NULL)';
        return '(CASE WHEN '.$invoice.' IS NULL THEN '.$legacy.' WHEN '.$legacy.' IS NULL THEN '.$invoice
            .' WHEN '.$invoice.' >= '.$legacy.' THEN '.$invoice.' ELSE '.$legacy.' END)';
    }

    public static function lastPurchaseAmountSql(string $supplier = 'suppliers.id'): string
    {
        $invoiceAt = '(SELECT MAX(pi.created_at) FROM purchase_invoices pi WHERE pi.supplier_id = '.$supplier.')';
        $legacyAt = '(SELECT MAX(pp.created_at) FROM purchase_products pp WHERE pp.supplier = '.$supplier.' AND pp.purchase_invoice_id IS NULL)';
        $invoiceAmount = '(SELECT COALESCE(pi.grand_total, 0) FROM purchase_invoices pi WHERE pi.supplier_id = '.$supplier
            .' ORDER BY pi.created_at DESC, pi.id DESC LIMIT 1)';
        $legacyAmount = '(SELECT COALESCE(pp.grandTotal, pp.totalAmount, 0) FROM purchase_products pp WHERE pp.supplier = '.$supplier
            .' AND pp.purchase_invoice_id IS NULL ORDER BY pp.created_at DESC, pp.id DESC LIMIT 1)';
        return '(CASE WHEN '.$legacyAt.' IS NULL OR ('.$invoiceAt.' IS NOT NULL AND '.$invoiceAt.' >= '.$legacyAt.') THEN '
            .$invoiceAmount.' ELSE '.$legacyAmount.' END)';
    }

    /** When the oldest purchase that still has money owing was made. */
    public static function oldestUnpaidAtSql(string $supplier = 'suppliers.id'): string
    {
        $invoice = '(SELECT MIN(pi.created_at) FROM purchase_invoices pi WHERE pi.supplier_id = '.$supplier.' AND pi.due_amount > 0.004)';
        $legacy = '(SELECT MIN(pp.created_at) FROM purchase_products pp WHERE pp.supplier = '.$supplier.' AND pp.purchase_invoice_id IS NULL AND pp.dueAmount > 0.004)';
        return '(CASE WHEN '.$invoice.' IS NULL THEN '.$legacy.' WHEN '.$legacy.' IS NULL THEN '.$invoice
            .' WHEN '.$invoice.' <= '.$legacy.' THEN '.$invoice.' ELSE '.$legacy.' END)';
    }

    public static function overdueSince(): string
    {
        return Carbon::now()->subDays(self::OVERDUE_DAYS)->toDateTimeString();
    }

    /** Unpaid purchases of a supplier (invoices and older lines), oldest first. */
    public function unpaid(Supplier $supplier, bool $lock = false): Collection
    {
        $invoices = PurchaseInvoice::withoutGlobalScopes()->where('businessId', $supplier->businessId)
            ->where('supplier_id', $supplier->id)->where('due_amount', '>', 0.004)
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()
            ->map(fn ($i) => ['kind' => 'invoice', 'model' => $i, 'due' => (float) $i->due_amount, 'at' => $i->created_at]);
        $lines = PurchaseProduct::withoutGlobalScopes()->where('businessId', $supplier->businessId)
            ->where('supplier', $supplier->id)->whereNull('purchase_invoice_id')->where('dueAmount', '>', 0.004)
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()
            ->map(fn ($l) => ['kind' => 'line', 'model' => $l, 'due' => (float) $l->dueAmount, 'at' => $l->created_at]);

        return $invoices->concat($lines)->sortBy(fn ($u) => [optional($u['at'])->timestamp ?? 0, $u['model']->id])->values();
    }

    public function dueFor(Supplier $supplier): float
    {
        return round($this->unpaid($supplier)->sum('due'), 2);
    }

    /**
     * Records a payment to a supplier and spreads it over unpaid purchases, oldest first.
     * The invoice's lines are kept in step so line-based supplier reports stay right.
     */
    public function pay(Supplier $supplier, float $amount, string $method, ?string $paidAt, ?string $note, ?AdminUser $payer): SupplierPayment
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('suppliers.payment_amount_required')]);
        }
        if (!in_array($method, SupplierPayment::METHODS, true)) {
            throw ValidationException::withMessages(['payment_method' => __('suppliers.payment_method_invalid')]);
        }

        return DB::transaction(function () use ($supplier, $amount, $method, $paidAt, $note, $payer) {
            $units = $this->unpaid($supplier, true);
            $owed = round($units->sum('due'), 2);
            if ($owed <= 0) {
                throw ValidationException::withMessages(['amount' => __('suppliers.payment_nothing_due')]);
            }
            if ($amount - $owed > 0.004) {
                throw ValidationException::withMessages(['amount' => __('suppliers.payment_exceeds_due', ['due' => number_format($owed, 2)])]);
            }

            $payment = SupplierPayment::query()->create([
                'businessId' => $supplier->businessId,
                'supplier_id' => $supplier->id,
                'amount' => $amount,
                'payment_method' => $method,
                'paid_at' => $paidAt ?: Carbon::today()->toDateString(),
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'paid_by' => $payer?->id,
            ]);

            $left = $amount;
            foreach ($units as $unit) {
                if ($left <= 0.004) {
                    break;
                }
                $share = round(min($unit['due'], $left), 2);
                if ($unit['kind'] === 'invoice') {
                    $invoice = $unit['model'];
                    $invoice->paid_amount = round((float) $invoice->paid_amount + $share, 2);
                    $invoice->due_amount = max(0, round((float) $invoice->grand_total - (float) $invoice->paid_amount, 2));
                    $invoice->save();
                    $this->spreadOverLines($invoice, $share);
                    $payment->allocations()->create(['purchase_invoice_id' => $invoice->id, 'amount' => $share]);
                } else {
                    $line = $unit['model'];
                    $line->paidAmount = round((float) $line->paidAmount + $share, 2);
                    $line->dueAmount = max(0, round((float) $line->grandTotal - (float) $line->paidAmount, 2));
                    $line->save();
                    $payment->allocations()->create(['purchase_product_id' => $line->id, 'amount' => $share]);
                }
                $left = round($left - $share, 2);
            }

            return $payment;
        });
    }

    /** Applies an invoice payment to its lines that still have money owing, in order. */
    private function spreadOverLines(PurchaseInvoice $invoice, float $amount): void
    {
        $left = (int) round($amount * 100);
        $lines = PurchaseProduct::withoutGlobalScopes()->where('purchase_invoice_id', $invoice->id)
            ->where('dueAmount', '>', 0.004)->orderBy('id')->lockForUpdate()->get();
        foreach ($lines as $line) {
            if ($left <= 0) {
                break;
            }
            $lineDue = (int) round((float) $line->dueAmount * 100);
            $share = min($lineDue, $left);
            $line->paidAmount = round((float) $line->paidAmount + $share / 100, 2);
            $line->dueAmount = round(($lineDue - $share) / 100, 2);
            $line->save();
            $left -= $share;
        }
    }
}
