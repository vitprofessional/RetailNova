<?php

declare(strict_types=1);

use App\Models\BusinessSetup;
use App\Models\Customer;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseProduct;
use App\Models\SaleProduct;
use App\Support\LocalizedNumber;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) config('database.connections.sqlite.database');
if (config('database.default') !== 'sqlite' || ! str_contains(str_replace('\\', '/', $database), '/tests-output/')) {
    throw new RuntimeException('Desktop dashboard fixtures may only run against a SQLite file under tests-output/.');
}

$businessId = (int) (BusinessSetup::query()->orderBy('id')->value('id') ?? 0);
if ($businessId < 1) {
    throw new RuntimeException('Seed a local audit business before running this fixture.');
}

$categories = [];
for ($index = 1; $index <= 8; $index++) {
    $oldName = 'ডেমো বিভাগ '.$index;
    $name = 'ডেমো বিভাগ '.LocalizedNumber::digits($index, 'bn');
    $category = App\Models\Category::withoutGlobalScopes()->where('businessId', $businessId)->whereIn('name', [$oldName, $name])->first() ?? new App\Models\Category();
    $category->forceFill(['businessId' => $businessId, 'name' => $name])->save();
    $categories[] = $category;
}

$products = [];
for ($index = 1; $index <= 30; $index++) {
    $oldName = 'ডেমো প্রোডাক্ট '.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
    $name = 'ডেমো প্রোডাক্ট '.LocalizedNumber::digits(str_pad((string) $index, 2, '0', STR_PAD_LEFT), 'bn');
    $product = Product::withoutGlobalScopes()->where('businessId', $businessId)->whereIn('name', [$oldName, $name])->first() ?? new Product();
    $product->forceFill([
        'businessId' => $businessId,
        'name' => $name,
        'brand' => 'ডেমো ব্র্যান্ড '.LocalizedNumber::digits((($index % 4) + 1), 'bn'),
        'category' => $categories[($index - 1) % 8]->getRawOriginal('name'),
        'unitName' => 'পিস',
        'quantity' => '5',
        'details' => null,
        'barCode' => 'D2FIX'.str_pad((string) $index, 6, '0', STR_PAD_LEFT),
    ])->save();
    $products[] = $product;

    $stockQuantity = $index % 7 === 0 ? 0 : (($index % 5) + 1);
    $buyPrice = 180 + ($index * 35);
    $salePrice = $buyPrice + (int) round($buyPrice * 0.3);
    $purchase = PurchaseProduct::withoutGlobalScopes()->firstOrNew([
        'businessId' => $businessId,
        'reference' => 'D2FIX-STOCK-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
    ]);
    $purchase->forceFill([
        'businessId' => $businessId,
        'productName' => $product->id,
        'supplier' => null,
        'invoice' => 'D2FIX-PUR-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
        'purchase_date' => Carbon::today()->toDateString(),
        'qty' => $stockQuantity,
        'buyPrice' => $buyPrice,
        'salePriceExVat' => $salePrice,
        'salePriceInVat' => null,
        'totalAmount' => $buyPrice * $stockQuantity,
        'grandTotal' => $buyPrice * $stockQuantity,
        'paidAmount' => $buyPrice * $stockQuantity,
        'dueAmount' => 0,
    ])->save();
    $stock = ProductStock::withoutGlobalScopes()->where('businessId', $businessId)->where('productId', $product->id)->first() ?? new ProductStock();
    $stock->forceFill(['businessId' => $businessId, 'productId' => $product->id, 'purchaseId' => $purchase->id, 'currentStock' => $stockQuantity])->save();
}

$customerNames = ['সাধারণ কাস্টমার', 'জামাল এন্টারপ্রাইজ', 'রহিম স্টোর', 'করিম ট্রেডার্স', 'নূর স্টোর'];
$customers = [];
foreach ($customerNames as $index => $name) {
    $customer = Customer::withoutGlobalScopes()->firstOrNew(['businessId' => $businessId, 'name' => $name]);
    $customer->forceFill(['businessId' => $businessId, 'name' => $name, 'mobile' => '01'.str_pad((string) (700000000 + $index), 9, '0', STR_PAD_LEFT), 'openingBalance' => $index === 2 ? 900 : 0])->save();
    $customers[] = $customer;
}

$today = Carbon::today();
$invoices = [];
for ($index = 1; $index <= 20; $index++) {
    $date = $index <= 10 ? $today->copy()->subDay() : $today->copy();
    $invoice = 'D2FIX-'.str_replace('-', '', $date->toDateString()).'-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT);
    $sale = SaleProduct::withoutGlobalScopes()->where('businessId', $businessId)->where('invoice', $invoice)->first() ?? new SaleProduct();
    $total = 650 + ($index * 215);
    $due = $index % 5 === 0 ? (int) round($total * .2) : 0;
    $sale->forceFill([
        'businessId' => $businessId,
        'date' => $date->toDateString(),
        'invoice' => $invoice,
        'customerId' => $customers[($index - 1) % count($customers)]->id,
        'grandTotal' => $total,
        'totalSale' => $total,
        'paidAmount' => $total - $due,
        'invoiceDue' => $due,
        'curDue' => $due,
        'status' => 'complete',
        'payment_method' => $index % 3 === 0 ? 'bkash' : 'cash',
    ])->save();
    $invoices[] = $sale;
}

InvoiceItem::withoutGlobalScopes()->where('businessId', $businessId)->whereIn('saleId', collect($invoices)->pluck('id'))->delete();
foreach ($invoices as $index => $sale) {
    foreach ([$products[$index % 30], $products[($index + 1) % 30]] as $product) {
        InvoiceItem::withoutGlobalScopes()->forceCreate([
            'businessId' => $businessId,
            'saleId' => (string) $sale->id,
            'qty' => 2,
            'salePrice' => 500 + $index * 10,
            'buyPrice' => 400 + $index * 8,
            'totalSale' => 1000 + $index * 20,
            'totalPurchase' => 800 + $index * 16,
            'profitTotal' => 200 + $index * 4,
            'profitMargin' => '20',
        ]);
    }
}

echo json_encode(['businessId' => $businessId, 'products' => count($products), 'categories' => count($categories), 'sales' => count($invoices), 'dateRange' => [$today->copy()->subDay()->toDateString(), $today->toDateString()]], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
