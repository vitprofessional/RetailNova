<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\SaleProduct;
use App\Services\BusinessNavigation;
use App\Support\BusinessContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class DesktopQuickSearchController extends Controller
{
    public function __invoke(Request $request, BusinessNavigation $navigation)
    {
        $query = trim((string) $request->query('q', ''));
        if (mb_strlen($query) < 2) {
            return response()->json(['results' => []]);
        }

        $actor = auth('admin')->user();
        abort_unless($actor, 401);
        // Quick search must never become a cross-business lookup, including for a
        // platform account that has not selected an authorized business context.
        $businessId = BusinessContext::validId($actor->businessId)
            ?? ($actor->hasSuperAdminPrivileges() ? BusinessContext::soleBusinessId() : null);
        abort_unless($businessId, 403);
        $like = '%'.$query.'%';
        $results = [];

        Product::query()->where('businessId', $businessId)
            ->where(fn ($builder) => $builder->where('name', 'like', $like)->orWhere('barCode', 'like', $like))
            ->limit(5)->get(['id', 'name', 'barCode'])->each(function ($product) use (&$results) {
                $results[] = ['type' => __('desktop.product'), 'label' => $product->name,
                    'detail' => $product->barCode ?: null, 'url' => route('editProduct', $product->id)];
            });

        Customer::query()->where('businessId', $businessId)->where('name', 'like', $like)
            ->limit(5)->get(['id', 'name', 'mobile'])->each(function ($customer) use (&$results) {
                $results[] = ['type' => __('desktop.customer'), 'label' => $customer->name,
                    'detail' => $customer->mobile, 'url' => route('editCustomer', $customer->id)];
            });

        SaleProduct::query()->where('businessId', $businessId)->where('invoice', 'like', $like)
            ->latest('id')->limit(5)->get(['id', 'invoice'])->each(function ($sale) use (&$results) {
                $results[] = ['type' => __('desktop.sale_invoice'), 'label' => (string) $sale->invoice,
                    'url' => route('invoicePage', ['id' => $sale->id])];
            });

        PurchaseInvoice::query()->where('businessId', $businessId)->where('invoice', 'like', $like)
            ->latest('id')->limit(5)->get(['id', 'invoice'])->each(function ($purchase) use (&$results) {
                $results[] = ['type' => __('desktop.purchase_invoice'), 'label' => (string) $purchase->invoice,
                    'url' => route('purchaseView', $purchase->id)];
            });

        foreach ($navigation->groups() as $group) {
            foreach ($group['items'] as $item) {
                if (! Route::has($item['route'])) {
                    continue;
                }
                $label = __('navigation.'.$item['key']);
                if (mb_stripos($label, $query) !== false) {
                    $results[] = ['type' => __('desktop.page'), 'label' => $label, 'url' => route($item['route'])];
                }
            }
        }

        return response()->json(['results' => array_slice($results, 0, 20)]);
    }
}
