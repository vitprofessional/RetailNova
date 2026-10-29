<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\BusinessSetup;
use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseProduct;
use App\Models\SaleProduct;
use App\Models\InvoiceItem;
use App\Models\ProductSerial;
use App\Models\SaleReturn;
use App\Models\ReturnSaleItem;
use App\Models\PurchaseReturn;
use App\Models\ReturnPurchaseItem;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\ServiceInvoice;
use App\Models\ServiceInvoiceItem;
use App\Models\Supplier;
use App\Support\LocalizedNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Smalot\PdfParser\Parser as PdfParser;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MobileInvoiceVariantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_purchase_invoice_renders_its_product_line_without_qr_print_markup(): void
    {
        [$business, $actor] = $this->businessAndActor();
        $supplier = Supplier::forceCreate(['name' => 'Mobile Supplier', 'businessId' => $business->id]);
        $product = Product::forceCreate(['name' => 'Mobile Purchase Cable', 'businessId' => $business->id]);
        $invoice = PurchaseInvoice::forceCreate([
            'businessId' => $business->id, 'supplier_id' => $supplier->id,
            'invoice' => 'MOBILE-PURCHASE-1', 'purchase_date' => '2026-10-24',
            'total_amount' => 24, 'grand_total' => 24, 'due_amount' => 24,
        ]);
        PurchaseProduct::forceCreate([
            'businessId' => $business->id, 'productName' => $product->id,
            'supplier' => (string) $supplier->id, 'invoice' => $invoice->invoice,
            'purchase_date' => '2026-10-24', 'qty' => 2, 'buyPrice' => 12,
            'salePriceExVat' => 18, 'vatPercent' => 0, 'totalAmount' => 24,
            'purchase_invoice_id' => $invoice->id,
        ]);

        $this->actingAs($actor, 'admin')
            ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Mobile')
            ->get(route('purchase.invoice.show', $invoice->id))
            ->assertOk()->assertSee('data-mobile-document-receipt', false)
            ->assertSee('data-rn-print-document', false)->assertSee('data-document-qr', false)
            ->assertSee('value="thermal80"', false)->assertSee('value="thermal58"', false)
            ->assertSee(asset('vendor/rn-qr.js'), false)->assertSee(asset('js/rn-mobile-documents.js'), false)
            ->assertSee('data-document-share', false)->assertSee('name="share-format" value="pdf" checked', false)
            ->assertSee('name="share-format" value="png"', false)
            ->assertDontSee('data-receipt-action="copy"', false)
            ->assertSee('Mobile Purchase Cable')->assertDontSee(__('purchases.no_items'))
            ->assertDontSee('invoice-qr-section')->assertDontSee('data-invoice-qr')
            ->assertDontSee('id="purchaseInvoicePrint"', false)->assertDontSee('<div class="invoice-header">', false);

        $this->get(route('documents.print', ['type' => 'purchase-invoice', 'id' => $invoice->id]).'?size=thermal58')
            ->assertOk()->assertSee('data-paper="thermal58"', false)
            ->assertSee('Mobile Purchase Cable')->assertDontSee('rn-m-header', false);
    }

    public function test_mobile_quotation_and_service_invoice_render_their_lines_without_qr_markup(): void
    {
        [$business, $actor] = $this->businessAndActor();
        $customer = Customer::forceCreate(['name' => 'Mobile Invoice Customer', 'businessId' => $business->id]);
        $product = Product::forceCreate(['name' => 'Mobile Quote Product', 'businessId' => $business->id]);
        $quote = Quotation::forceCreate([
            'businessId' => $business->id, 'quote_number' => 'MOBILE-QUOTE-1',
            'customer_id' => $customer->id, 'date' => '2026-10-24', 'status' => 'draft',
            'subtotal' => 30, 'discount_total' => 0, 'grand_total' => 30,
        ]);
        QuotationItem::forceCreate([
            'businessId' => $business->id, 'quotation_id' => $quote->id,
            'product_id' => $product->id, 'description' => 'Mobile quote line',
            'qty' => 1, 'unit_price' => 30, 'discount_percent' => 0,
            'discount_amount' => 0, 'line_total' => 30,
        ]);
        $serviceInvoice = ServiceInvoice::forceCreate([
            'businessId' => $business->id, 'invoice_number' => 'MOBILE-SERVICE-1',
            'customer_id' => $customer->id, 'is_walkin' => false, 'total_amount' => 40,
        ]);
        ServiceInvoiceItem::forceCreate([
            'businessId' => $business->id, 'invoice_id' => $serviceInvoice->id,
            'service_name' => 'Mobile Screen Repair', 'rate' => 40, 'qty' => 1,
            'line_total' => 40,
        ]);

        $this->actingAs($actor, 'admin')->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Mobile');
        $this->get(route('quotation.show', $quote->id))->assertOk()
            ->assertSee('data-mobile-document-receipt', false)->assertSee('Mobile Quote Product')
            ->assertSee('data-rn-print-document', false)
            ->assertSee('Mobile quote line')->assertDontSee('invoice-qr-section')->assertDontSee('data-invoice-qr')
            ->assertDontSee('<div class="invoice-header">', false);
        $this->get(route('serviceInvoiceView', $serviceInvoice->id))->assertOk()
            ->assertSee('data-mobile-document-receipt', false)->assertSee('Mobile Screen Repair')
            ->assertSee('data-rn-print-document', false)
            ->assertDontSee('invoice-qr-section')->assertDontSee('data-invoice-qr')
            ->assertDontSee('rn-m-service-invoice-header', false);

        $this->get(route('documents.print', ['type' => 'quotation', 'id' => $quote->id]).'?size=a4')
            ->assertOk()->assertSee('data-paper="a4"', false)->assertSee('Mobile Quote Product');
        $this->get(route('documents.print', ['type' => 'service-invoice', 'id' => $serviceInvoice->id]).'?size=thermal80')
            ->assertOk()->assertSee('data-paper="thermal80"', false)->assertSee('Mobile Screen Repair');
    }

    public function test_shared_document_print_route_covers_sale_returns_ledgers_and_tenant_scope(): void
    {
        [$business, $actor] = $this->businessAndActor();
        $customer = Customer::forceCreate(['name' => 'Print Customer', 'businessId' => $business->id]);
        $supplier = Supplier::forceCreate(['name' => 'Print Supplier', 'businessId' => $business->id]);
        $product = Product::forceCreate(['name' => 'Print Product', 'businessId' => $business->id]);
        $purchase = PurchaseProduct::forceCreate([
            'businessId' => $business->id, 'productName' => $product->id, 'supplier' => (string) $supplier->id,
            'invoice' => 'PRINT-PURCHASE-1', 'purchase_date' => '2026-10-24', 'qty' => 2,
            'buyPrice' => 10, 'salePriceExVat' => 15, 'totalAmount' => 20,
        ]);
        $sale = SaleProduct::forceCreate([
            'businessId' => $business->id, 'invoice' => 'PRINT-SALE-1', 'date' => '2026-10-24',
            'customerId' => $customer->id, 'grandTotal' => 30, 'totalSale' => 30, 'paidAmount' => 20,
            'invoiceDue' => 10, 'curDue' => 10, 'salespersonId' => $actor->id,
        ]);
        InvoiceItem::forceCreate([
            'businessId' => $business->id, 'saleId' => $sale->id, 'purchaseId' => $purchase->id,
            'qty' => 2, 'salePrice' => 15, 'buyPrice' => 10, 'totalSale' => 30,
            'totalPurchase' => 20, 'profitTotal' => 10,
        ]);
        ProductSerial::forceCreate([
            'businessId' => $business->id, 'purchaseId' => $purchase->id, 'saleId' => $sale->id,
            'productId' => $product->id, 'serialNumber' => 'PRINT-SERIAL-1', 'status' => 'sold',
        ]);
        $saleReturn = SaleReturn::forceCreate(['businessId' => $business->id, 'saleId' => $sale->id, 'totalReturnAmount' => 5]);
        ReturnSaleItem::forceCreate([
            'businessId' => $business->id, 'returnId' => $saleReturn->id, 'saleId' => $sale->id,
            'productId' => $product->id, 'purchaseId' => $purchase->id, 'customerId' => $customer->id, 'qty' => 1,
        ]);
        $purchaseReturn = PurchaseReturn::forceCreate([
            'businessId' => $business->id, 'purchaseId' => $purchase->id, 'totalReturnAmount' => 4,
        ]);
        ReturnPurchaseItem::forceCreate([
            'businessId' => $business->id, 'returnId' => $purchaseReturn->id,
            'purchaseId' => $purchase->id, 'supplierId' => $supplier->id, 'productId' => $product->id, 'qty' => 1,
        ]);

        $this->actingAs($actor, 'admin');
        $this->get(route('invoiceGenerate', $sale->id))->assertOk()
            ->assertSee('data-rn-print-document', false)->assertSee('PRINT-SERIAL-1')
            ->assertDontSee('class="rn-print-document__logo"', false);
        foreach ([
            ['sale-invoice', $sale->id, 'Print Product'],
            ['sale-return', $saleReturn->id, 'Print Product'],
            ['purchase-return', $purchaseReturn->id, 'Print Product'],
            ['customer-ledger', $customer->id, 'Print Customer'],
            ['supplier-ledger', $supplier->id, 'Print Supplier'],
        ] as [$type, $id, $expected]) {
            $this->get(route('documents.print', ['type' => $type, 'id' => $id]).'?size=thermal80')
                ->assertOk()->assertSee('data-paper="thermal80"', false)->assertSee($expected);
        }

        $otherBusiness = BusinessSetup::forceCreate(['businessName' => 'Other Print Shop', 'businessType' => 'computer_shop']);
        $otherSale = SaleProduct::forceCreate([
            'businessId' => $otherBusiness->id, 'invoice' => 'PRIVATE-PRINT-SALE', 'date' => '2026-10-24',
            'grandTotal' => 10, 'totalSale' => 10, 'paidAmount' => 0, 'invoiceDue' => 10,
        ]);
        $this->get(route('documents.print', ['type' => 'sale-invoice', 'id' => $otherSale->id]))->assertNotFound();
    }

    public function test_every_document_type_and_paper_size_renders_a_persistent_preview_for_auto_and_manual_print(): void
    {
        [$business, $actor] = $this->businessAndActor();
        $customer = Customer::forceCreate(['name' => 'Preview Customer', 'businessId' => $business->id]);
        $supplier = Supplier::forceCreate(['name' => 'Preview Supplier', 'businessId' => $business->id]);
        $product = Product::forceCreate(['name' => 'Preview Product', 'businessId' => $business->id]);
        $purchase = PurchaseProduct::forceCreate([
            'businessId' => $business->id, 'productName' => $product->id, 'supplier' => (string) $supplier->id,
            'invoice' => 'PREVIEW-PURCHASE', 'purchase_date' => '2026-10-25', 'qty' => 2,
            'buyPrice' => 100, 'salePriceExVat' => 150, 'totalAmount' => 200,
        ]);
        $purchaseInvoice = PurchaseInvoice::forceCreate([
            'businessId' => $business->id, 'supplier_id' => $supplier->id, 'invoice' => 'PREVIEW-PURCHASE',
            'purchase_date' => '2026-10-25', 'total_amount' => 200, 'grand_total' => 200,
            'paid_amount' => 100, 'due_amount' => 100,
        ]);
        $purchase->purchase_invoice_id = $purchaseInvoice->id;
        $purchase->save();
        $sale = SaleProduct::forceCreate([
            'businessId' => $business->id, 'invoice' => 'PREVIEW-SALE', 'date' => '2026-10-25',
            'customerId' => $customer->id, 'grandTotal' => 300, 'totalSale' => 300, 'paidAmount' => 150,
            'invoiceDue' => 150, 'curDue' => 150, 'salespersonId' => $actor->id,
        ]);
        InvoiceItem::forceCreate([
            'businessId' => $business->id, 'saleId' => $sale->id, 'purchaseId' => $purchase->id,
            'qty' => 2, 'salePrice' => 150, 'buyPrice' => 100, 'totalSale' => 300,
            'totalPurchase' => 200, 'profitTotal' => 100,
        ]);
        ProductSerial::forceCreate([
            'businessId' => $business->id, 'purchaseId' => $purchase->id, 'saleId' => $sale->id,
            'productId' => $product->id, 'serialNumber' => 'PRINT-SERIAL-1', 'status' => 'sold',
        ]);
        $quote = Quotation::forceCreate([
            'businessId' => $business->id, 'quote_number' => 'PREVIEW-QUOTE', 'customer_id' => $customer->id,
            'date' => '2026-10-25', 'status' => 'draft', 'subtotal' => 300, 'discount_total' => 0, 'grand_total' => 300,
        ]);
        QuotationItem::forceCreate([
            'businessId' => $business->id, 'quotation_id' => $quote->id, 'product_id' => $product->id,
            'description' => 'Preview Product', 'qty' => 2, 'unit_price' => 150, 'discount_percent' => 0,
            'discount_amount' => 0, 'line_total' => 300,
        ]);
        $service = ServiceInvoice::forceCreate([
            'businessId' => $business->id, 'invoice_number' => 'PREVIEW-SERVICE', 'customer_id' => $customer->id,
            'is_walkin' => false, 'total_amount' => 300,
        ]);
        ServiceInvoiceItem::forceCreate([
            'businessId' => $business->id, 'invoice_id' => $service->id, 'service_name' => 'Screen Repair',
            'rate' => 150, 'qty' => 2, 'line_total' => 300,
        ]);
        $saleReturn = SaleReturn::forceCreate(['businessId' => $business->id, 'saleId' => $sale->id, 'totalReturnAmount' => 150]);
        ReturnSaleItem::forceCreate(['businessId' => $business->id, 'returnId' => $saleReturn->id, 'saleId' => $sale->id,
            'productId' => $product->id, 'purchaseId' => $purchase->id, 'customerId' => $customer->id, 'qty' => 1]);
        $purchaseReturn = PurchaseReturn::forceCreate(['businessId' => $business->id, 'purchaseId' => $purchase->id, 'totalReturnAmount' => 100]);
        ReturnPurchaseItem::forceCreate(['businessId' => $business->id, 'returnId' => $purchaseReturn->id,
            'purchaseId' => $purchase->id, 'supplierId' => $supplier->id, 'productId' => $product->id, 'qty' => 1]);

        $this->actingAs($actor, 'admin');
        $documents = [
            ['sale-invoice', $sale->id], ['purchase-invoice', $purchaseInvoice->id], ['quotation', $quote->id],
            ['service-invoice', $service->id], ['sale-return', $saleReturn->id], ['purchase-return', $purchaseReturn->id],
            ['customer-ledger', $customer->id], ['supplier-ledger', $supplier->id],
        ];
        foreach ($documents as [$type, $id]) {
            foreach (['a4', 'thermal80', 'thermal58'] as $size) {
                $this->get(route('documents.pdf', ['type' => $type, 'id' => $id, 'size' => $size]))
                    ->assertOk()->assertHeader('Content-Type', 'application/pdf');
                foreach ([false, true] as $autoprint) {
                    $url = route('documents.print', ['type' => $type, 'id' => $id]).'?'.http_build_query(['size' => $size, 'autoprint' => $autoprint ? 1 : 0]);
                    $response = $this->get($url)->assertOk()->assertSee('data-rn-document-preview', false)
                        ->assertSee('data-rn-print-document', false)->assertSee('data-document-back', false)
                        ->assertSee('data-document-open-share', false)->assertSee(__('documents.paper_size'));
                    $this->assertNotSame('', trim(strip_tags($response->getContent())), "{$type}/{$size}/autoprint=".(int) $autoprint.' must render visible document text.');
                    if (str_contains($type, 'ledger')) {
                        $response->assertSee(__('documents.current_balance'))->assertSee(__('documents.deposit'))
                            ->assertDontSee(__('common.thank_you_for_your_business'));
                    } else {
                        $response->assertSee(__('documents.quantity'))->assertSee(__('documents.rate'))
                            ->assertSee(__('documents.amount'));
                        if ($type === 'sale-invoice') {
                            $response->assertSee('PRINT-SERIAL-1')->assertSee(__('common.s_n'));
                        }
                    }
                }
            }
        }
    }

    public function test_pdf_route_returns_embedded_hind_siliguri_and_enforces_document_business_scope(): void
    {
        [$business, $actor] = $this->businessAndActor();
        $customer = Customer::forceCreate(['name' => 'PDF Customer', 'businessId' => $business->id]);
        $product = Product::forceCreate(['name' => 'বাংলা যুক্তবর্ণ প্রোডাক্ট', 'businessId' => $business->id]);
        $purchase = PurchaseProduct::forceCreate([
            'businessId' => $business->id, 'productName' => $product->id,
            'supplier' => '0', 'invoice' => 'PDF-PURCHASE-1', 'purchase_date' => '2026-10-27',
            'qty' => 12, 'buyPrice' => 1250, 'salePriceExVat' => 1500, 'totalAmount' => 15000,
        ]);
        $sale = SaleProduct::forceCreate([
            'businessId' => $business->id, 'invoice' => 'SAL20261027000007', 'date' => '2026-10-27',
            'customerId' => $customer->id, 'grandTotal' => 15000, 'totalSale' => 15000,
            'paidAmount' => 0, 'invoiceDue' => 15000, 'curDue' => 15000, 'salespersonId' => $actor->id,
        ]);
        InvoiceItem::forceCreate([
            'businessId' => $business->id, 'saleId' => $sale->id, 'purchaseId' => $purchase->id,
            'qty' => 12, 'salePrice' => 1250, 'buyPrice' => 1000, 'totalSale' => 15000,
            'totalPurchase' => 12000, 'profitTotal' => 3000,
        ]);

        $this->actingAs($actor, 'admin');
        $thermalPdfForText = null;
        $thermalPdfs = [];
        foreach (['a4', 'thermal80', 'thermal58'] as $size) {
            $response = $this->get(route('documents.pdf', ['type' => 'sale-invoice', 'id' => $sale->id, 'size' => $size]));
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'inline; filename="SAL20261027000007'.match ($size) {
                    'thermal80' => '-80mm', 'thermal58' => '-58mm', default => '',
                }.'.pdf"');
            $pdf = $response->getContent();
            $this->assertStringStartsWith('%PDF-', $pdf);
            $this->assertStringContainsString('HindSiliguri', $pdf, 'PDF should embed and identify the configured Hind Siliguri font.');
            if ($size === 'thermal80') $thermalPdfForText = $pdf;
            if (in_array($size, ['thermal80', 'thermal58'], true)) $thermalPdfs[$size] = $pdf;

            if (getenv('RN_Q11_CAPTURE') === '1') {
                $directory = base_path('tests-output/q11');
                if (! is_dir($directory)) mkdir($directory, 0775, true);
                file_put_contents($directory.'/sale-'.$size.'.pdf', $pdf);
            }
        }
        $this->assertNotNull($thermalPdfForText);
        foreach ($thermalPdfs as $size => $pdf) {
            $temporaryThermalPdf = tempnam(sys_get_temp_dir(), 'rn-q11-pages-');
            try {
                file_put_contents($temporaryThermalPdf, $pdf);
                $pageCountScript = 'require $argv[1]; $parser = new \\Smalot\\PdfParser\\Parser(); echo count($parser->parseFile($argv[2])->getPages());';
                $pageCountProcess = new Process([PHP_BINARY, '-d', 'memory_limit=512M', '-r', $pageCountScript, base_path('vendor/autoload.php'), $temporaryThermalPdf]);
                $pageCountProcess->run();
                $this->assertTrue($pageCountProcess->isSuccessful(), "Could not inspect {$size} PDF page count: ".$pageCountProcess->getErrorOutput());
                $this->assertSame('1', trim($pageCountProcess->getOutput()), "{$size} thermal receipt must fit on one page without a detached footer page.");
            } finally {
                if (is_file($temporaryThermalPdf)) unlink($temporaryThermalPdf);
            }
        }
        $temporaryPdf = tempnam(sys_get_temp_dir(), 'rn-q11-');
        try {
            file_put_contents($temporaryPdf, $thermalPdfForText);
            $parserScript = 'require $argv[1]; $parser = new \\Smalot\\PdfParser\\Parser(); echo $parser->parseFile($argv[2])->getText();';
            $parserProcess = new Process([PHP_BINARY, '-d', 'memory_limit=512M', '-r', $parserScript, base_path('vendor/autoload.php'), $temporaryPdf]);
            $parserProcess->run();
            $this->assertTrue($parserProcess->isSuccessful(), 'PDF text parser failed: '.$parserProcess->getErrorOutput());
            $text = preg_replace('/\s+/u', '', $parserProcess->getOutput());
            $this->assertStringContainsString(LocalizedNumber::money(15000), (string) $text, 'The searchable PDF text must contain the invoice grand total.');
        } finally {
            if (is_file($temporaryPdf)) unlink($temporaryPdf);
        }

        $foreignBusiness = BusinessSetup::forceCreate(['businessName' => 'Foreign PDF Shop', 'businessType' => 'computer_shop']);
        $foreignSale = SaleProduct::forceCreate([
            'businessId' => $foreignBusiness->id, 'invoice' => 'PRIVATE-PDF-1', 'date' => '2026-10-27',
            'grandTotal' => 5, 'totalSale' => 5, 'paidAmount' => 0, 'invoiceDue' => 5,
        ]);
        $this->get(route('documents.pdf', ['type' => 'sale-invoice', 'id' => $foreignSale->id]))->assertNotFound();
    }

    public function test_bangla_receipt_pdfs_render_three_products_in_each_paper_size(): void
    {
        [$business, $actor] = $this->businessAndActor();
        $business->businessName = 'বাংলা পরীক্ষার দোকান';
        $business->save();
        $actor->preferred_locale = 'bn';
        $actor->save();
        $customer = Customer::forceCreate(['name' => 'সাধারণ কাস্টমার', 'businessId' => $business->id]);
        $definitions = [
            ['name' => 'উচ্চক্ষমতাসম্পন্ন প্রযুক্তি প্রিন্টার যুক্তবর্ণসহ দীর্ঘ পরীক্ষামূলক প্রোডাক্টের নাম এবং বাণিজ্যিক ব্যবহারের জন্য অতিরিক্ত সংযুক্ত অংশ', 'qty' => 1, 'rate' => 1000],
            ['name' => 'Ωmega Adapter', 'qty' => 2, 'rate' => 2000],
            ['name' => '১২ ভোল্ট ব্যাটারি', 'qty' => 12, 'rate' => 1250],
        ];
        $invoiceLines = [];
        foreach ($definitions as $index => $definition) {
            $product = Product::forceCreate(['name' => $definition['name'], 'businessId' => $business->id]);
            $purchase = PurchaseProduct::forceCreate([
                'businessId' => $business->id, 'productName' => $product->id,
                'supplier' => '0', 'invoice' => 'BN-PDF-PURCHASE-'.$index,
                'purchase_date' => '2026-10-28', 'qty' => $definition['qty'],
                'buyPrice' => $definition['rate'], 'salePriceExVat' => $definition['rate'],
                'totalAmount' => $definition['qty'] * $definition['rate'],
            ]);
            $invoiceLines[] = [$purchase, $definition];
        }
        $sale = SaleProduct::forceCreate([
            'businessId' => $business->id, 'invoice' => 'SALBN202610280001', 'date' => '2026-10-28',
            'customerId' => $customer->id, 'grandTotal' => 20000, 'totalSale' => 20000,
            'paidAmount' => 5000, 'invoiceDue' => 15000, 'curDue' => 15000, 'salespersonId' => $actor->id,
        ]);
        foreach ($invoiceLines as [$purchase, $definition]) {
            $amount = $definition['qty'] * $definition['rate'];
            InvoiceItem::forceCreate([
                'businessId' => $business->id, 'saleId' => $sale->id, 'purchaseId' => $purchase->id,
                'qty' => $definition['qty'], 'salePrice' => $definition['rate'], 'buyPrice' => $definition['rate'],
                'totalSale' => $amount, 'totalPurchase' => $amount, 'profitTotal' => 0,
            ]);
        }

        $this->actingAs($actor, 'admin');
        app()->setLocale('bn');
        $directory = base_path('tests-output/q11/bn');
        if (getenv('RN_Q11_CAPTURE') === '1' && ! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        foreach (['a4', 'thermal80', 'thermal58'] as $size) {
            $response = $this->get(route('documents.pdf', ['type' => 'sale-invoice', 'id' => $sale->id, 'size' => $size]))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $pdf = $response->getContent();
            $this->assertStringContainsString('HindSiliguri', $pdf);
            if ($size === 'a4') {
                $document = (new \Smalot\PdfParser\Parser())->parseContent($pdf);
                $text = preg_replace('/\s+/u', '', $document->getText());
                $this->assertCount(1, $document->getPages(), 'The long-name A4 receipt should remain on one page.');
                $this->assertStringContainsString('ΩmegaAdapter', (string) $text);
                $this->assertStringContainsString('৳১৫,০০০', (string) $text);
            }
            if (getenv('RN_Q11_CAPTURE') === '1') {
                file_put_contents($directory.'/sale-'.$size.'.pdf', $pdf);
            }
        }

        $this->assertSame('৳১৫,০০০', LocalizedNumber::money(15000, 'bn'));
    }

    public function test_large_logo_is_resized_cached_and_pdf_succeeds_on_all_paper_sizes(): void
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagecreatefromstring')) {
            $this->markTestSkipped('GD is required for PDF logo resizing coverage.');
        }

        [$business, $actor] = $this->businessAndActor();
        $sale = SaleProduct::forceCreate([
            'businessId' => $business->id, 'invoice' => 'LARGE-LOGO-1', 'date' => '2026-10-28',
            'grandTotal' => 0, 'totalSale' => 0, 'paidAmount' => 0, 'invoiceDue' => 0,
            'salespersonId' => $actor->id,
        ]);
        $this->actingAs($actor, 'admin');

        $sourceDirectory = public_path('uploads/business');
        if (! is_dir($sourceDirectory)) mkdir($sourceDirectory, 0775, true);
        $sourceName = 'pdf-logo-test-'.bin2hex(random_bytes(6)).'.png';
        $sourcePath = $sourceDirectory.'/'.$sourceName;
        $this->writeLargePngWithMetadata($sourcePath, 4000, 3 * 1024 * 1024);
        $this->assertGreaterThanOrEqual(3 * 1024 * 1024, filesize($sourcePath));
        $business->forceFill(['businessLogo' => 'uploads/business/'.$sourceName])->save();
        $cachePattern = storage_path('app/pdf-logos/'.$business->id.'-*.png');

        try {
            foreach (['a4' => 600, 'thermal80' => 300, 'thermal58' => 300] as $size => $maxWidth) {
                $this->get(route('documents.pdf', ['type' => 'sale-invoice', 'id' => $sale->id, 'size' => $size]))
                    ->assertOk()->assertHeader('Content-Type', 'application/pdf');
                $cacheVariant = $size === 'a4' ? 'a4' : 'thermal';
                $cacheFiles = glob(storage_path('app/pdf-logos/'.$business->id.'-*-'.$cacheVariant.'.png')) ?: [];
                $this->assertNotEmpty($cacheFiles, "Expected a resized logo cache for {$size}. Found: ".implode(', ', array_map('basename', glob($cachePattern) ?: [])));
                $this->assertCount(1, $cacheFiles, "Expected one reusable {$cacheVariant} logo cache.");
                $cachePath = $cacheFiles[0];
                $image = getimagesize($cachePath);
                $this->assertSame(IMAGETYPE_PNG, $image[2]);
                $this->assertLessThanOrEqual($maxWidth, $image[0]);
                $this->assertSame($image[0], $image[1], 'The square logo should retain its aspect ratio.');
                $cachedImage = imagecreatefrompng($cachePath);
                $rgba = imagecolorsforindex($cachedImage, imagecolorat($cachedImage, 5, 5));
                $this->assertGreaterThan(0, $rgba['alpha'], 'PNG transparency should be retained in the cached logo.');

                if ($size === 'thermal80') {
                    $this->assertSame($rgba['red'], $rgba['green'], 'Thermal logo should be grayscale.');
                    $this->assertSame($rgba['green'], $rgba['blue'], 'Thermal logo should be grayscale.');
                }
                imagedestroy($cachedImage);
            }

            $cacheFiles = glob($cachePattern) ?: [];
            $this->assertCount(2, $cacheFiles, 'A4 and thermal logo variants should each be cached once.');
            $before = array_map('hash_file', array_fill(0, count($cacheFiles), 'sha256'), $cacheFiles);
            $this->get(route('documents.pdf', ['type' => 'sale-invoice', 'id' => $sale->id, 'size' => 'a4']))->assertOk();
            $afterFiles = glob($cachePattern) ?: [];
            $after = array_map('hash_file', array_fill(0, count($afterFiles), 'sha256'), $afterFiles);
            $this->assertSame($before, $after, 'A repeated request should reuse the existing resized cache.');
            $this->assertCount(2, $afterFiles);
        } finally {
            if (is_file($sourcePath)) unlink($sourcePath);
            foreach (glob($cachePattern) ?: [] as $cacheFile) unlink($cacheFile);
            foreach (glob(storage_path('app/pdf-logos/'.$business->id.'-*.png.lock')) ?: [] as $lockFile) unlink($lockFile);
        }
    }

    public function test_invalid_configured_logo_is_logged_and_omitted_without_failing_pdf(): void
    {
        [$business, $actor] = $this->businessAndActor();
        $sale = SaleProduct::forceCreate([
            'businessId' => $business->id, 'invoice' => 'BROKEN-LOGO-1', 'date' => '2026-10-28',
            'grandTotal' => 0, 'totalSale' => 0, 'paidAmount' => 0, 'invoiceDue' => 0,
            'salespersonId' => $actor->id,
        ]);
        $sourceDirectory = public_path('uploads/business');
        if (! is_dir($sourceDirectory)) mkdir($sourceDirectory, 0775, true);
        $sourceName = 'pdf-logo-broken-'.bin2hex(random_bytes(6)).'.png';
        $sourcePath = $sourceDirectory.'/'.$sourceName;
        file_put_contents($sourcePath, 'not a PNG image');
        $cacheLockPath = storage_path('app/pdf-logos/'.$business->id.'-'.hash('sha256', $sourcePath.'|'.filemtime($sourcePath)).'-a4.png.lock');
        $business->forceFill(['businessLogo' => 'uploads/business/'.$sourceName])->save();
        Log::spy();

        try {
            $this->actingAs($actor, 'admin')
                ->get(route('documents.pdf', ['type' => 'sale-invoice', 'id' => $sale->id, 'size' => 'a4']))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
            Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool =>
                str_contains($message, 'without logo') && $context['business_id'] === $business->id
            )->once();
        } finally {
            if (is_file($sourcePath)) unlink($sourcePath);
            if (is_file($cacheLockPath)) unlink($cacheLockPath);
        }
    }

    private function writeLargePngWithMetadata(string $path, int $dimension, int $metadataBytes): void
    {
        $script = <<<'PHP'
$path = $argv[1];
$dimension = (int) $argv[2];
$metadataBytes = (int) $argv[3];
$image = imagecreatetruecolor($dimension, $dimension);
imagealphablending($image, false);
imagesavealpha($image, true);
$color = imagecolorallocatealpha($image, 180, 40, 120, 48);
imagefill($image, 0, 0, $color);
imagepng($image, $path, 6);
imagedestroy($image);
$png = file_get_contents($path);
$endChunk = strrpos($png, "\x00\x00\x00\x00IEND");
if ($endChunk === false) exit(2);
$payload = "Comment\0".str_repeat('L', $metadataBytes);
$chunkType = 'tEXt';
$chunkData = pack('N', strlen($payload)).$chunkType.$payload.hash('crc32b', $chunkType.$payload, true);
file_put_contents($path, substr($png, 0, $endChunk).$chunkData.substr($png, $endChunk));
PHP;
        $process = new Process([PHP_BINARY, '-d', 'memory_limit=256M', '-r', $script, $path, (string) $dimension, (string) $metadataBytes]);
        $process->run();
        $this->assertTrue($process->isSuccessful(), 'Could not create the large logo fixture: '.$process->getErrorOutput());
    }

    private function businessAndActor(): array
    {
        $business = BusinessSetup::forceCreate(['businessName' => 'Mobile Invoice Shop', 'businessType' => 'computer_shop']);
        $actor = AdminUser::forceCreate([
            'fullName' => 'Mobile Invoice Admin', 'mail' => uniqid('mobile-invoice-', true).'@example.test',
            'password' => bcrypt('test-only'), 'role' => 'admin', 'businessId' => $business->id,
        ]);

        return [$business, $actor];
    }
}
