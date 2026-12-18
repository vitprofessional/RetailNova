<?php

namespace App\Services;

use Illuminate\Support\Facades\Route;

/** Desktop departments are a reorganized view of the same role-aware navigation source. */
class DesktopNavigation
{
    public function sections(): array
    {
        $source = collect(app(BusinessNavigation::class)->groups())
            ->flatMap(fn (array $group) => $group['items'])
            ->keyBy('route');
        $take = static function (array $routes) use ($source) {
            return collect($routes)->map(fn ($route) => $source->get($route))
                ->filter(fn ($item) => $item && Route::has($item['route']))
                ->unique('route')->values()->all();
        };
        $sale = $take(['newsale', 'saleList', 'returnSaleList', 'quotation.create', 'provideService']);
        $service = $take(['provideService', 'serviceProvideList', 'addServiceName']);
        $purchase = $take(['addPurchase', 'purchaseList', 'returnPurchaseList']);
        $inventory = $take(['productlist', 'addProduct', 'stockProduct', 'addCategory', 'barcode.index', 'damageProductList']);
        $contacts = $source->get('addCustomer');
        $customer = $contacts ? $take(['addCustomer']) : [];
        $supplier = $take(['addSupplier']);
        $expenses = $take(['expense.create', 'expense.list', 'expense.categories']);
        $cashbox = $take(['account.chart', 'account.transactions']);
        $reports = $take(['reports.business', 'reports.sales', 'reports.purchases', 'reports.stock', 'reports.topCustomers', 'reports.payableReceivable', 'account.reports', 'expense.reports']);
        $settings = $take(['addBusinessSetupPage', 'business.locations', 'sales.settings.edit', 'language.settings.edit', 'admin.manage.users.index', 'documentation.index', 'audits.index', 'admin.super.users.index', 'admin.super.subscriptions.plans', 'admin.super.subscriptions.index', 'admin.super.stores.index', 'admin.super.gateways.index']);
        if (Route::has('admin.profile.show')) {
            $settings[] = ['route' => 'admin.profile.show', 'key' => 'my_profile', 'active' => ['admin.profile.*']];
        }

        $rows = [
            ['id'=>'dashboard','key'=>'desktop.nav_home','icon'=>'ri-home-5-line','primary'=>'dashboard','items'=>$take(['dashboard'])],
            ['id'=>'sale','key'=>'desktop.nav_sales','icon'=>'ri-shopping-bag-3-line','primary'=>'newsale','items'=>$sale],
            ['id'=>'parchase','key'=>'desktop.nav_purchase','icon'=>'ri-inbox-archive-line','primary'=>'addPurchase','items'=>$purchase],
            ['id'=>'category','key'=>'desktop.nav_products_stock','icon'=>'ri-archive-line','primary'=>'productlist','items'=>$inventory],
            ['id'=>'customers','key'=>'desktop.nav_customers','icon'=>'ri-group-line','primary'=>'addCustomer','items'=>$customer],
            ['id'=>'suppliers','key'=>'desktop.nav_suppliers','icon'=>'ri-truck-line','primary'=>'addSupplier','items'=>$supplier],
            ['id'=>'expenses','key'=>'desktop.nav_expenses','icon'=>'ri-bill-line','primary'=>'expense.list','items'=>$expenses],
            ['id'=>'cashbox','key'=>'desktop.nav_cashbox','icon'=>'ri-safe-2-line','primary'=>'account.transactions','items'=>$cashbox],
            ['id'=>'reports','key'=>'desktop.nav_reports','icon'=>'ri-bar-chart-box-line','primary'=>'reports.business','items'=>$reports],
            ['id'=>'settings','key'=>'desktop.nav_settings','icon'=>'ri-settings-3-line','primary'=>'addBusinessSetupPage','items'=>$settings],
        ];

        // Pages that belong to a tab without being in the menu themselves (edit, view, print pages).
        $alsoActive = [
            'newsale' => ['invoiceGenerate', 'editSaleItems', 'sale.edit', 'sale.invoice.*'],
            'saleList' => ['viewSale', 'editSale'],
            'returnSaleList' => ['returnSale', 'saleReturnDetails'],
            'purchaseList' => ['purchaseView', 'editPurchase', 'purchase.invoice.*', 'purchase-invoices.*'],
            'returnPurchaseList' => ['returnPurchase', 'returnPurchase.*'],
            'addCategory' => ['addBrand', 'addProductUnit', 'editCategory', 'editBrand', 'editProductUnit'],
            'damageProductList' => ['damageProduct', 'damageProductView'],
            'productlist' => ['editProduct'],
            'addCustomer' => ['editCustomer'],
            'addSupplier' => ['editSupplier'],
            'expense.list' => ['expense.edit'],
            'reports.business' => ['reports.index'],
        ];
        $contactType = request()->routeIs('contact.ledger') ? (string) request()->route('type') : null;
        if ($contactType === 'customer') {
            $alsoActive['addCustomer'][] = 'contact.ledger';
        } elseif ($contactType === 'supplier') {
            $alsoActive['addSupplier'][] = 'contact.ledger';
        }

        return array_map(function (array $row) use ($service, $alsoActive) {
            $row['items'] = collect($row['items'])->unique('route')->map(function (array $item) use ($alsoActive) {
                if (isset($alsoActive[$item['route']])) {
                    $item['active'] = array_values(array_unique(array_merge($item['active'] ?? [$item['route']], $alsoActive[$item['route']])));
                }
                return $item;
            })->values()->all();
            $row['primary_item'] = collect($row['items'])->firstWhere('route', $row['primary'])
                ?? ($row['items'][0] ?? null);
            $row['active'] = collect($row['items'])->contains(fn ($item) => request()->routeIs(...$item['active']));
            if ($row['id'] === 'sale') {
                $row['active'] = $row['active'] || request()->routeIs('serviceProvideList', 'addServiceName');
            }
            $row['tabs'] = $row['items'];
            if ($row['id'] === 'sale') {
                $row['inner_tabs'] = $service;
                // The service landing page is a single sales tab; its nested destinations appear only there.
                $row['tabs'] = collect($row['items'])->reject(fn ($item) => in_array($item['route'], ['serviceProvideList', 'addServiceName'], true))->values()->all();
            }
            if ($row['id'] === 'category') {
                $row['tabs'] = collect($row['items'])->map(function (array $item) {
                    if ($item['route'] === 'addCategory') {
                        $item['desktop_key'] = 'tab_categories_brands';
                    } elseif ($item['route'] === 'damageProductList') {
                        $item['desktop_key'] = 'tab_damaged_products';
                    }

                    return $item;
                })->all();
            }
            return $row;
        }, $rows);
    }
}
