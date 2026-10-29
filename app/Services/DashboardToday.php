<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Account;
use App\Models\Customer;
use App\Models\ExpenseEntry;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseProduct;
use App\Models\SaleReturn;
use App\Models\SaleProduct;
use App\Support\BusinessContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only figures for the mobile home screen: today's sales, cash received, today's due,
 * profit, low-stock products and the latest sales.
 *
 * Always limited to the signed-in user's own business (a platform owner without a business
 * sees the sole business of the installation, if there is exactly one).
 */
class DashboardToday
{
    /** Business-scoped figures for the desktop home design. */
    public function desktopSummary(?AdminUser $actor, ?Carbon $day = null): array
    {
        $day ??= Carbon::today();
        $businessId = BusinessContext::validId($actor?->businessId)
            ?? ($actor?->hasSuperAdminPrivileges() ? BusinessContext::soleBusinessId() : null);
        if (! $businessId) {
            return ['sales'=>0.0,'cash'=>0.0,'due'=>0.0,'profit'=>0.0,'count'=>0,'yesterday_sales'=>0.0,'recent'=>[],
                'series'=>['labels'=>[],'sales'=>[],'cash'=>[],'profit'=>[],'due'=>[]],
                'attention'=>['low_stock'=>0,'overdue'=>0,'held'=>0]];
        }

        $todaySales = $this->own(SaleProduct::query(), $businessId)->whereDate('date', $day->toDateString());
        $yesterdaySales = $this->own(SaleProduct::query(), $businessId)->whereDate('date', $day->copy()->subDay()->toDateString());
        $todaySaleIds = (clone $todaySales)->pluck('id');
        $dueSales = $this->own(SaleProduct::query(), $businessId)->whereRaw('CAST(COALESCE(invoiceDue, 0) AS DECIMAL(14,2)) > 0');
        $due = (float) (clone $dueSales)->sum('invoiceDue')
            + (float) \App\Models\Customer::query()->where('businessId', $businessId)->sum('openingBalance');
        $cashAccount = $this->own(Account::query(), $businessId)
            ->where('account_type', Account::TYPE_ASSET)->where('account_code', '1000')->first();
        if (! $cashAccount) {
            $cashAccount = $this->own(Account::query(), $businessId)
                ->where('account_type', Account::TYPE_ASSET)->whereRaw('LOWER(account_name) = ?', ['cash'])->first();
        }

        $labels = $sales = $cash = $profit = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $date = $day->copy()->subDays($offset);
            $daily = $this->own(SaleProduct::query(), $businessId)->whereDate('date', $date->toDateString());
            $ids = (clone $daily)->pluck('id');
            $labels[] = \App\Support\LocalizedNumber::digits($date->locale(app()->getLocale())->translatedFormat('D'));
            $sales[] = (float) (clone $daily)->sum('grandTotal');
            // Use daily sale payments as the cash-flow trend. The headline cash figure
            // below comes from the business cash account's current balance.
            $cash[] = (float) (clone $daily)->sum('paidAmount');
            $profit[] = $ids->isEmpty() ? 0.0 : (float) $this->own(InvoiceItem::query(), $businessId)->whereIn('saleId', $ids)->sum('profitTotal');
        }

        $lowStock = $this->own(Product::query(), $businessId)->with('stocks')->get(['id','name','quantity'])
            ->filter(fn (Product $product) => (int) $product->quantity > 0 && $product->total_stock < (int) $product->quantity)->count();
        $overdue = (clone $dueSales)->whereDate('date', '<=', $day->copy()->subDays(30)->toDateString())->count();
        $held = $this->own(SaleProduct::query(), $businessId)->whereIn('status', ['hold','Hold','on_hold'])->count();
        $productCount = $this->own(Product::query(), $businessId)->count();
        $todayPurchases = $this->own(PurchaseProduct::query(), $businessId)->whereDate('purchase_date', $day->toDateString());
        $todayExpense = (float) $this->own(ExpenseEntry::query(), $businessId)->whereDate('expense_date', $day->toDateString())->sum('amount');
        $todayReturns = $this->own(SaleReturn::query(), $businessId)->whereDate('created_at', $day->toDateString())->count();
        $dueCustomerSaleIds = (clone $dueSales)->whereNotNull('customerId')->distinct()->pluck('customerId');
        $dueCustomerCount = $this->own(Customer::query(), $businessId)->where(function ($query) use ($dueCustomerSaleIds) {
            $query->whereRaw('CAST(COALESCE(openingBalance, 0) AS DECIMAL(14,2)) > 0');
            if ($dueCustomerSaleIds->isNotEmpty()) $query->orWhereIn('id', $dueCustomerSaleIds);
        })->count();
        $monthSaleIds = $this->own(SaleProduct::query(), $businessId)
            ->whereBetween('date', [$day->copy()->startOfMonth()->toDateString(), $day->toDateString()])->pluck('id');
        $monthProfit = $monthSaleIds->isEmpty() ? 0.0 : (float) $this->own(InvoiceItem::query(), $businessId)->whereIn('saleId', $monthSaleIds)->sum('profitTotal');
        $recent = $this->own(SaleProduct::query()->with(['customer'])->withCount('items'), $businessId)
            ->orderByDesc('date')->orderByDesc('id')->limit(5)->get()
            ->map(fn (SaleProduct $sale) => [
                'id'=>(int)$sale->id,'invoice'=>(string)($sale->invoice ?? ''),
                'customer'=>Customer::displayLabel($sale->customer, $sale->customerId, $businessId),
                'total'=>(float)($sale->grandTotal ?? 0),'due'=>(float)($sale->invoiceDue ?? 0),
                'items'=>(int)$sale->items_count,'payment'=>$sale->paymentMethodLabel(),
                'date'=>$sale->date ? Carbon::parse($sale->date) : $sale->created_at,
            ])->all();

        return [
            'sales'=>(float)(clone $todaySales)->sum('grandTotal'),
            'cash'=>(float) ($cashAccount?->current_balance ?? 0),
            'yesterday_sales'=>(float)(clone $yesterdaySales)->sum('grandTotal'),
            'due'=>$due,
            'profit'=>$todaySaleIds->isEmpty() ? 0.0 : (float)$this->own(InvoiceItem::query(),$businessId)->whereIn('saleId',$todaySaleIds)->sum('profitTotal'),
            'count'=>$todaySaleIds->count(),'recent'=>$recent,
            'month_profit'=>$monthProfit,
            'quick'=>[
                'today_purchases'=>(clone $todayPurchases)->count(),
                'products'=>$productCount,
                'due_customers'=>$dueCustomerCount,
                'today_expense'=>$todayExpense,
                'today_returns'=>$todayReturns,
            ],
            'series'=>['labels'=>$labels,'sales'=>$sales,'cash'=>$cash,'profit'=>$profit,
                'due'=>$this->dailyDueSeries($businessId, $day)],
            'attention'=>['low_stock'=>$lowStock,'overdue'=>$overdue,'held'=>$held],
        ];
    }

    public function summary(?AdminUser $actor, ?Carbon $day = null): array
    {
        $day ??= Carbon::today();
        // Without an own business (platform user, several businesses) the home shows nothing.
        $businessId = BusinessContext::validId($actor?->businessId) ?? BusinessContext::soleBusinessId() ?? BusinessContext::NO_BUSINESS;

        $todaySales = $this->own(SaleProduct::query(), $businessId)->whereDate('date', $day->toDateString());
        $saleIds = (clone $todaySales)->pluck('id');

        $stock = $this->own(ProductStock::query(), $businessId)
            ->selectRaw('productId, SUM(currentStock) as total')
            ->groupBy('productId')
            ->pluck('total', 'productId');
        $products = $this->own(Product::query(), $businessId)->get(['id', 'name', 'quantity']);
        $low = $products
            ->map(fn (Product $product) => [
                'name' => $product->name,
                'stock' => (int) ($stock[$product->id] ?? 0),
                'alert' => (int) $product->quantity,
            ])
            ->filter(fn ($row) => $row['alert'] > 0 && $row['stock'] < $row['alert'])
            ->sortBy('stock')
            ->values();

        return [
            'sales' => (float) (clone $todaySales)->sum('grandTotal'),
            'cash' => (float) (clone $todaySales)->sum('paidAmount'),
            'due' => (float) (clone $todaySales)->sum('invoiceDue'),
            'profit' => (float) $this->own(InvoiceItem::query(), $businessId)->whereIn('saleId', $saleIds)->sum('profitTotal'),
            'count' => $saleIds->count(),
            'low_stock_count' => $low->count(),
            'out_of_stock_count' => $low->where('stock', '<=', 0)->count(),
            'low_stock' => $low->take(3)->all(),
            'recent' => $this->own(SaleProduct::query()->with('customer'), $businessId)
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->map(fn (SaleProduct $sale) => [
                    'id' => $sale->id,
                    'invoice' => (string) $sale->invoice,
                    'customer' => optional($sale->customer)->name,
                    'total' => (float) $sale->grandTotal,
                    'due' => (float) $sale->invoiceDue,
                    'date' => $sale->date ? Carbon::parse($sale->date) : $sale->created_at,
                ])
                ->all(),
        ];
    }

    /** The tenant scope already limits business users; this also pins platform users to one business. */
    private function own(Builder $query, int $businessId): Builder
    {
        return $query->withoutGlobalScope('business')->where($query->getModel()->qualifyColumn('businessId'), $businessId);
    }

    /** New invoice dues per day for the dashboard's seven-day due trend. */
    private function dailyDueSeries(int $businessId, Carbon $day): array
    {
        $values = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $date = $day->copy()->subDays($offset)->toDateString();
            $values[] = (float) $this->own(SaleProduct::query(), $businessId)
                ->whereDate('date', $date)->sum('invoiceDue');
        }
        return $values;
    }
}
