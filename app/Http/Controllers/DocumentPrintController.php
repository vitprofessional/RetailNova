<?php

namespace App\Http\Controllers;

use App\Models\BusinessSetup;
use App\Models\Customer;
use App\Models\InvoiceItem;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseProduct;
use App\Models\ProductSerial;
use App\Models\PurchaseReturn;
use App\Models\Quotation;
use App\Models\SaleProduct;
use App\Models\SaleReturn;
use App\Models\ServiceInvoice;
use App\Models\Supplier;
use App\Support\LocalizedNumber;
use App\Support\MobileDateTime;
use App\Services\PurchaseWorkflow;
use App\Services\DocumentPdfRenderer;
use Illuminate\Http\Request;

class DocumentPrintController extends Controller
{
    public function print(Request $request, string $type, int $id, PurchaseWorkflow $workflow)
    {
        [$receipt, $business, $templateType] = $this->documentViewModel($type, $id, $workflow);

        $paper = $request->query('size', $request->query('printer', $business?->default_invoice_printer ?: 'thermal80'));
        $paper = in_array($paper, ['a4', 'thermal80', 'thermal58'], true) ? $paper : 'thermal80';

        return view('documents.print', compact('receipt', 'business', 'type', 'templateType', 'paper'));
    }

    public function pdf(Request $request, string $type, int $id, PurchaseWorkflow $workflow, DocumentPdfRenderer $renderer)
    {
        [$receipt, $business, $templateType] = $this->documentViewModel($type, $id, $workflow);
        $paper = $request->query('size', $business?->default_invoice_printer ?: 'thermal80');
        $paper = in_array($paper, ['a4', 'thermal80', 'thermal58'], true) ? $paper : 'thermal80';

        return $renderer->response($receipt, $business, $templateType, $paper);
    }

    private function documentViewModel(string $type, int $id, PurchaseWorkflow $workflow): array
    {
        abort_unless(in_array($type, [
            'sale-invoice', 'purchase-invoice', 'quotation', 'service-invoice',
            'sale-return', 'purchase-return', 'customer-ledger', 'supplier-ledger',
        ], true), 404);

        [$receipt, $business] = match ($type) {
            'sale-invoice' => $this->saleInvoice($id),
            'purchase-invoice' => $this->purchaseInvoice($id, $workflow),
            'quotation' => $this->quotation($id),
            'service-invoice' => $this->serviceInvoice($id),
            'sale-return' => $this->saleReturn($id),
            'purchase-return' => $this->purchaseReturn($id),
            'customer-ledger' => $this->contactLedger('customer', $id),
            'supplier-ledger' => $this->contactLedger('supplier', $id),
        };

        $templateType = match ($type) {
            'sale-return', 'purchase-return' => 'return',
            'customer-ledger', 'supplier-ledger' => 'ledger',
            default => $type,
        };

        return [$receipt, $business, $templateType];
    }

    private function saleInvoice(int $id): array
    {
        $sale = SaleProduct::with(['business', 'customer', 'items.purchase.product.unitModel'])->findOrFail($id);
        $actor = auth('admin')->user();
        abort_unless($actor, 403);
        if (!in_array(strtolower((string) $actor->role), ['admin', 'superadmin'], true)
            && (int) $sale->salespersonId !== (int) $actor->id) {
            abort(403);
        }

        $serials = ProductSerial::query()->where('saleId', $sale->id)->orderBy('id')->get()->groupBy('purchaseId');
        $items = $sale->items->map(function (InvoiceItem $line) use ($serials) {
            $row = $this->line(
                $line->purchase?->product?->name ?? __('invoices.item').' #'.$line->purchaseId,
                $line->qty, $line->salePrice, $line->totalSale ?? ((float) $line->qty * (float) $line->salePrice),
                $serials->get($line->purchaseId, collect())->pluck('serialNumber')->values()->all(),
            );
            if ((float) ($line->discountAmount ?? 0) > 0) {
                $row['detail'] .= ' · '.__('invoices.line_discount').' −'.LocalizedNumber::money($line->discountAmount);
            }
            return $row;
        })->all();
        $total = (float) ($sale->grandTotal ?? $sale->totalSale ?? 0);
        $paid = (float) ($sale->paidAmount ?? 0);
        $due = (float) ($sale->curDue ?? $sale->invoiceDue ?? max(0, $total - $paid));
        $receipt = $this->receipt(
            __('common.status').' · '.__($due <= 0 ? 'purchases.paid' : ($paid > 0 ? 'purchases.partial' : 'purchases.due')),
            $total, __('common.invoice'), (string) $sale->invoice,
            __('invoices.bill_to'), Customer::displayLabel($sale->customer, $sale->customerId, $sale->businessId),
            $sale->customer?->mobile, $items,
            [
                ['label' => __('invoices.subtotal'), 'amount' => LocalizedNumber::money((float) $sale->items->sum(fn ($line) => (float) ($line->totalSale ?? ((float) $line->qty * (float) $line->salePrice))))],
                ...(float) ($sale->discountAmount ?? 0) > 0 ? [['label' => __('common.discount'), 'amount' => LocalizedNumber::money($sale->discountAmount)]] : [],
                ['label' => __('common.grand_total'), 'amount' => LocalizedNumber::money($total), 'is_total' => true],
                ['label' => __('invoices.paid'), 'amount' => LocalizedNumber::money($paid)],
                ['label' => __('invoices.due'), 'amount' => LocalizedNumber::money($due)],
            ],
        );
        if ($method = $sale->paymentMethodLabel()) {
            array_splice($receipt['totals'], 3, 0, [['label' => __('sales.payment_method'), 'amount' => $method]]);
        }

        return [$receipt, $sale->business];
    }

    private function purchaseInvoice(int $id, PurchaseWorkflow $workflow): array
    {
        $invoice = $workflow->header($id)->load(['supplier', 'items.product']);
        $items = $invoice->items->map(fn (PurchaseProduct $line) => $this->line(
            $line->product?->name ?? __('common.product'), $line->qty, $line->buyPrice,
            $line->totalAmount ?? ((float) $line->qty * (float) $line->buyPrice),
            ProductSerial::query()->where('purchaseId', $line->id)->orderBy('id')->pluck('serialNumber')->all(),
        ))->all();
        $business = BusinessSetup::query()->find($invoice->businessId);
        return [$this->receipt(
            __('purchases.payment_status').' · '.__(((float) $invoice->due_amount <= 0) ? 'purchases.paid' : (((float) $invoice->paid_amount > 0) ? 'purchases.partial' : 'purchases.due')),
            $invoice->grand_total, __('purchases.invoice'), (string) $invoice->invoice,
            __('purchases.supplier'), $invoice->supplier?->name ?: __('mobile.suppliers'), $invoice->supplier?->mobile,
            $items,
            [
                ['label' => __('common.subtotal'), 'amount' => LocalizedNumber::money($invoice->total_amount)],
                ...(float) $invoice->discount_amount > 0 ? [['label' => __('common.discount'), 'amount' => LocalizedNumber::money($invoice->discount_amount)]] : [],
                ['label' => __('common.grand_total'), 'amount' => LocalizedNumber::money($invoice->grand_total), 'is_total' => true],
                ['label' => __('invoices.paid'), 'amount' => LocalizedNumber::money($invoice->paid_amount)],
                ['label' => __('invoices.due'), 'amount' => LocalizedNumber::money($invoice->due_amount)],
            ],
        ), $business];
    }

    private function quotation(int $id): array
    {
        $quote = Quotation::with(['customer', 'items.product'])->findOrFail($id);
        $items = $quote->items->map(fn ($line) => $this->line(
            $line->product?->name ?: ($line->description ?: __('common.product')),
            $line->qty, $line->unit_price, $line->line_total,
        ))->all();
        $business = BusinessSetup::query()->find($quote->businessId);
        return [$this->receipt(
            __('common.status').' · '.(\Illuminate\Support\Facades\Lang::has('common.'.$quote->status) ? __('common.'.$quote->status) : $quote->status),
            $quote->grand_total, __('common.quotation'), (string) $quote->quote_number,
            __('common.bill_to'), Customer::displayLabel($quote->customer, $quote->customer_id, $quote->businessId), $quote->customer?->mobile,
            $items,
            [
                ['label' => __('invoices.subtotal'), 'amount' => LocalizedNumber::money($quote->subtotal)],
                ...(float) $quote->discount_total > 0 ? [['label' => __('common.discount'), 'amount' => LocalizedNumber::money($quote->discount_total)]] : [],
                ['label' => __('common.grand_total'), 'amount' => LocalizedNumber::money($quote->grand_total), 'is_total' => true],
            ],
        ), $business];
    }

    private function serviceInvoice(int $id): array
    {
        $invoice = ServiceInvoice::with('items')->findOrFail($id);
        $customer = $invoice->customer_id ? Customer::query()->find($invoice->customer_id) : null;
        $business = BusinessSetup::query()->find($invoice->businessId);
        $items = $invoice->items->map(fn ($line) => $this->line(
            $line->service_name, $line->qty, $line->rate, $line->line_total,
        ))->all();
        return [$this->receipt(
            __('common.status').' · '.__('common.service_invoice'), $invoice->total_amount,
            __('common.service_invoice'), (string) $invoice->invoice_number,
            __('invoices.bill_to'), Customer::displayLabel($customer, $invoice->customer_id, $invoice->businessId), $customer?->mobile,
            $items, [['label' => __('invoices.total'), 'amount' => LocalizedNumber::money($invoice->total_amount), 'is_total' => true]],
        ), $business];
    }

    private function saleReturn(int $id): array
    {
        $return = SaleReturn::with(['sale.business', 'sale.customer', 'sale.items', 'items.product', 'items.purchase'])->findOrFail($id);
        $sale = $return->sale;
        $business = $sale?->business;
        $items = $return->items->map(function ($line) use ($sale) {
            $rate = $sale?->items->firstWhere('purchaseId', $line->purchaseId)?->salePrice
                ?? $line->purchase?->salePriceExVat;
            return $this->line($line->product?->name ?: __('common.product'), $line->qty, $rate,
                $rate === null ? null : (float) $line->qty * (float) $rate);
        })->all();
        return [$this->receipt(__('common.status').' · '.__('common.return'), $return->totalReturnAmount,
            __('common.return'), (string) ($sale?->invoice ?: $return->id), __('invoices.bill_to'),
            Customer::displayLabel($sale?->customer, $sale?->customerId, $return->businessId), $sale?->customer?->mobile,
            $items, [['label' => __('common.total'), 'amount' => LocalizedNumber::money($return->totalReturnAmount), 'is_total' => true]],
        ), $business];
    }

    private function purchaseReturn(int $id): array
    {
        $return = PurchaseReturn::with(['purchase.invoiceHeader', 'purchase.supplier', 'returnItems.product'])->findOrFail($id);
        $purchase = $return->purchase;
        $business = BusinessSetup::query()->find($return->businessId);
        $supplier = $purchase ? Supplier::query()->find($purchase->supplier) : null;
        $purchaseLines = PurchaseProduct::query()->whereIn('id', $return->returnItems->pluck('purchaseId'))->get()->keyBy('id');
        $items = $return->returnItems->map(function ($line) use ($purchaseLines) {
            $rate = $purchaseLines->get($line->purchaseId)?->buyPrice;
            return $this->line($line->product?->name ?: __('common.product'), $line->qty, $rate,
                $rate === null ? null : (float) $line->qty * (float) $rate);
        })->all();
        return [$this->receipt(__('common.status').' · '.__('common.return'), $return->totalReturnAmount,
            __('common.return'), (string) ($purchase?->invoice ?: $return->id), __('purchases.supplier'),
            $supplier?->name ?: __('mobile.suppliers'), $supplier?->mobile,
            $items, [['label' => __('common.total'), 'amount' => LocalizedNumber::money($return->totalReturnAmount), 'is_total' => true]],
        ), $business];
    }

    private function contactLedger(string $type, int $id): array
    {
        $actor = auth('admin')->user();
        abort_unless($actor, 403);
        $contact = ($type === 'customer' ? Customer::query() : Supplier::query())->findOrFail($id);
        $business = BusinessSetup::query()->findOrFail($contact->businessId);
        abort_unless((int) $actor->businessId === (int) $contact->businessId || $actor->hasSuperAdminPrivileges(), 404);
        $entries = [];
        if ($type === 'customer') {
            foreach (SaleProduct::query()->where('customerId', $contact->id)->orderBy('date')->get() as $sale) {
                $gross = (float) ($sale->grandTotal ?? $sale->totalSale ?? 0);
                $paid = (float) ($sale->paidAmount ?? 0);
                $entries[] = ['date_value' => $sale->date, 'description' => $sale->invoice ?: __('common.invoice').' #'.$sale->id,
                    'sale_purchase_value' => $gross, 'deposit_value' => $paid];
            }
        } else {
            foreach (PurchaseInvoice::query()->where('supplier_id', $contact->id)->orderBy('purchase_date')->get() as $invoice) {
                $entries[] = ['date_value' => $invoice->purchase_date, 'description' => $invoice->invoice ?: __('purchases.invoice').' #'.$invoice->id,
                    'sale_purchase_value' => (float) $invoice->grand_total, 'deposit_value' => (float) $invoice->paid_amount];
            }
            foreach (PurchaseProduct::query()->where('supplier', (string) $contact->id)->whereNull('purchase_invoice_id')->orderBy('purchase_date')->get() as $line) {
                $entries[] = ['date_value' => $line->purchase_date, 'description' => $line->invoice ?: __('common.product'),
                    'sale_purchase_value' => (float) ($line->totalAmount ?? 0), 'deposit_value' => (float) ($line->paidAmount ?? 0)];
            }
        }
        usort($entries, fn ($a, $b) => (string) $a['date_value'] <=> (string) $b['date_value']);
        $balance = (float) ($contact->openingBalance ?? 0);
        $rows = [];
        if ($balance != 0.0) {
            $rows[] = ['date' => '', 'description' => __('mobile.previous_due'), 'sale_purchase' => '—', 'deposit' => '—', 'balance' => LocalizedNumber::money($balance)];
        }
        foreach ($entries as $entry) {
            $balance += $entry['sale_purchase_value'] - $entry['deposit_value'];
            $rows[] = ['date' => MobileDateTime::date($entry['date_value']), 'description' => $entry['description'],
                'sale_purchase' => LocalizedNumber::money($entry['sale_purchase_value']),
                'deposit' => LocalizedNumber::money($entry['deposit_value']), 'balance' => LocalizedNumber::money($balance)];
        }
        $receipt = $this->receipt(__('mobile.ledger_'.$type), $balance, __('mobile.ledger_'.$type), (string) $contact->name,
            __('mobile.ledger_'.$type), $contact->name, $contact->mobile, [], []);
        $receipt['ledger'] = true;
        $receipt['ledger_rows'] = $rows;
        $receipt['current_balance'] = LocalizedNumber::money($balance);
        return [$receipt, $business];
    }

    private function line(string $title, mixed $quantity, mixed $rate, mixed $amount, array $serials = []): array
    {
        $localizedQuantity = $quantity === null ? '—' : LocalizedNumber::count($quantity);
        $localizedRate = $rate === null ? '—' : LocalizedNumber::money($rate);
        return [
            'title' => $title,
            'quantity' => $localizedQuantity,
            'rate' => $localizedRate,
            'amount' => $amount === null ? '—' : LocalizedNumber::money($amount),
            'detail' => $quantity === null ? '—' : $localizedQuantity.' × '.$localizedRate,
            'serials' => $serials,
        ];
    }

    private function receipt(string $status, mixed $amount, string $documentLabel, string $number, string $partyLabel,
        string $partyName, ?string $partyMeta, array $items, array $totals): array
    {
        return [
            'status' => $status,
            'amount' => LocalizedNumber::money($amount),
            'document_label' => $documentLabel,
            'document_number' => $number,
            'party_label' => $partyLabel,
            'party_name' => $partyName,
            'party_meta' => $partyMeta,
            'items' => $items,
            'totals' => $totals,
            'empty_label' => __('invoices.no_items_found'),
        ];
    }
}
