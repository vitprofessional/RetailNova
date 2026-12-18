<?php

namespace Tests\Feature;

use App\Models\InvoiceItem;
use App\Models\SaleProduct;
use App\Models\SaleReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSaleFixtures;
use Tests\TestCase;

/** A discount on one line of a sale: stored on the line, taken off the totals, kept fair on returns. */
class SaleItemDiscountTest extends TestCase
{
    use BuildsSaleFixtures;
    use RefreshDatabase { refreshDatabase as private refreshIsolatedDatabase; }

    public function refreshDatabase()
    {
        if (!app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Item discount tests require testing + SQLite :memory:.');
        }
        $this->refreshIsolatedDatabase();
    }

    public function test_a_line_discount_is_stored_and_taken_off_the_sale_totals(): void
    {
        $this->actingAs($this->actor('admin'), 'admin');
        $inventory = $this->inventory();
        $productId = $inventory['purchase']->productName;

        // 3 × 150 = 450, line discount 30, bill discount 20 → 400
        $sale = $this->sell($inventory, 3, false, null, [
            'itemDiscount' => [$productId => '30', 777777 => ''], 'discountAmount' => 20, 'paidAmount' => 400,
        ])->fresh();

        $line = InvoiceItem::query()->where('saleId', $sale->id)->firstOrFail();
        $this->assertEquals(30, (float) $line->discountAmount);
        $this->assertEquals(420, (float) $line->totalSale);
        $this->assertEquals(120, (float) $line->profitTotal, '420 charged − 300 cost');
        $this->assertEquals(420, (float) $sale->totalSale);
        $this->assertEquals(20, (float) $sale->discountAmount);
        $this->assertEquals(400, (float) $sale->grandTotal);
        $this->assertEquals(0, (float) $sale->invoiceDue);

        $this->get(route('invoiceGenerate', ['id' => $sale->id]))->assertOk()->assertSee(__('invoices.line_discount'));
    }

    public function test_a_line_discount_larger_than_the_line_or_for_another_product_is_refused(): void
    {
        $this->actingAs($this->actor('admin'), 'admin');
        $inventory = $this->inventory();
        $productId = $inventory['purchase']->productName;

        $this->postJson(route('saveSale'), $this->salePayload($inventory, 2, false, null, ['itemDiscount' => [$productId => '301']]))
            ->assertStatus(422)->assertJsonValidationErrors("itemDiscount.$productId");
        $this->postJson(route('saveSale'), $this->salePayload($inventory, 2, false, null, ['itemDiscount' => [999999 => '5']]))
            ->assertStatus(422)->assertJsonValidationErrors('itemDiscount.999999');
        $this->postJson(route('saveSale'), $this->salePayload($inventory, 2, false, null, ['itemDiscount' => [$productId => '-1']]))
            ->assertStatus(422);
        $this->assertSame(0, SaleProduct::query()->count());
    }

    public function test_a_return_refunds_the_discounted_price_and_the_rest_keeps_its_share(): void
    {
        $this->actingAs($this->actor('admin'), 'admin');
        $inventory = $this->inventory();
        $productId = $inventory['purchase']->productName;
        // 3 × 150 = 450 with 30 off → 140 per unit paid
        $sale = $this->sell($inventory, 3, false, null, ['itemDiscount' => [$productId => '30'], 'paidAmount' => 420]);

        $this->post(route('saleReturnSave'), [
            'customerId' => $sale->customerId, 'totalQty' => [1], 'saleId' => [$sale->id],
            'productId' => [$productId], 'purchaseId' => [$inventory['purchase']->id], 'adjustAmount' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertEquals(140, (float) SaleReturn::query()->value('totalReturnAmount'));
        $line = InvoiceItem::query()->where('saleId', $sale->id)->firstOrFail();
        $this->assertSame(2, (int) $line->qty);
        $this->assertEquals(20, (float) $line->discountAmount);
        $this->assertEquals(280, (float) $line->totalSale);
    }
}
