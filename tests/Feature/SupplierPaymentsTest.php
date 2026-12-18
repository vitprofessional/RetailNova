<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\BusinessSetup;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupplierPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private const DESKTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36';

    public function test_payment_settles_the_oldest_purchase_first_and_keeps_lines_in_step(): void
    {
        [$business, $actor] = $this->shop('Pay Shop');
        $supplier = Supplier::forceCreate(['name' => 'Rahman Traders', 'businessId' => $business->id]);
        $old = $this->invoice($business->id, $supplier->id, 'P-OLD', 1000, 400, now()->subDays(40), [600, 400]);
        $new = $this->invoice($business->id, $supplier->id, 'P-NEW', 500, 0, now()->subDays(2), [500]);
        $legacy = $this->legacyLine($business->id, $supplier->id, 300, 100, now()->subDays(90));

        $this->actingAs($actor, 'admin')->withHeader('User-Agent', self::DESKTOP)
            ->post(route('suppliers.payment.store', ['id' => $supplier->id]), ['amount' => 900, 'payment_method' => 'bank', 'note' => 'cheque 12'])
            ->assertRedirect(route('contact.ledger', ['type' => 'supplier', 'id' => $supplier->id]));

        // Oldest first: the legacy line (200), then P-OLD (600), then 100 of P-NEW.
        $this->assertEquals(0, (float) DB::table('purchase_products')->where('id', $legacy)->value('dueAmount'));
        $this->assertEquals(1000, (float) DB::table('purchase_invoices')->where('id', $old)->value('paid_amount'));
        $this->assertEquals(0, (float) DB::table('purchase_invoices')->where('id', $old)->value('due_amount'));
        $this->assertEquals(0, (float) DB::table('purchase_products')->where('purchase_invoice_id', $old)->sum('dueAmount'));
        $this->assertEquals(1000, (float) DB::table('purchase_products')->where('purchase_invoice_id', $old)->sum('paidAmount'));
        $this->assertEquals(400, (float) DB::table('purchase_invoices')->where('id', $new)->value('due_amount'));
        $this->assertEquals(400, (float) DB::table('purchase_products')->where('purchase_invoice_id', $new)->sum('dueAmount'));
        $payment = SupplierPayment::query()->firstOrFail();
        $this->assertSame(3, $payment->allocations()->count());

        $this->get(route('contact.ledger', ['type' => 'supplier', 'id' => $supplier->id]))
            ->assertOk()->assertSee(__('suppliers.pay_supplier'))->assertSee('cheque 12');
    }

    public function test_overpaying_or_paying_with_nothing_owed_is_refused(): void
    {
        [$business, $actor] = $this->shop('Over Shop');
        $supplier = Supplier::forceCreate(['name' => 'Owed', 'businessId' => $business->id]);
        $this->invoice($business->id, $supplier->id, 'P-1', 100, 60, now(), [100]);
        $clear = Supplier::forceCreate(['name' => 'Clear', 'businessId' => $business->id]);
        $this->invoice($business->id, $clear->id, 'P-2', 100, 100, now(), [100]);

        $this->actingAs($actor, 'admin');
        $this->post(route('suppliers.payment.store', ['id' => $supplier->id]), ['amount' => 41, 'payment_method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('suppliers.payment.store', ['id' => $clear->id]), ['amount' => 1, 'payment_method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('suppliers.payment.store', ['id' => $supplier->id]), ['amount' => 5, 'payment_method' => 'card'])->assertSessionHasErrors('payment_method');
        $this->assertSame(0, SupplierPayment::query()->withoutGlobalScopes()->count());
    }

    public function test_another_business_supplier_cannot_be_paid(): void
    {
        [$business, $actor] = $this->shop('Mine');
        $other = BusinessSetup::forceCreate(['businessName' => 'Theirs']);
        $foreign = Supplier::forceCreate(['name' => 'Foreign', 'businessId' => $other->id]);
        $this->invoice($other->id, $foreign->id, 'P-F', 100, 0, now(), [100]);

        $this->actingAs($actor, 'admin')
            ->post(route('suppliers.payment.store', ['id' => $foreign->id]), ['amount' => 10, 'payment_method' => 'cash'])
            ->assertNotFound();
    }

    public function test_desktop_supplier_list_shows_what_is_owed_and_filters(): void
    {
        [$business, $actor] = $this->shop('List Shop');
        $late = Supplier::forceCreate(['name' => 'Late Supplier', 'mobile' => '01811000001', 'businessId' => $business->id]);
        $clear = Supplier::forceCreate(['name' => 'Clear Supplier', 'businessId' => $business->id]);
        $this->invoice($business->id, $late->id, 'L-1', 2000, 500, now()->subDays(45), [2000]);
        $this->invoice($business->id, $clear->id, 'L-2', 700, 700, now()->subDays(3), [700]);

        $this->actingAs($actor, 'admin')->withHeader('User-Agent', self::DESKTOP);
        $this->get(route('addSupplier'))->assertOk()->assertSeeInOrder(['Late Supplier', 'Clear Supplier'])
            ->assertSee('৳1,500')->assertSee(__('suppliers.pay'));
        $this->get(route('addSupplier', ['status' => 'overdue']))->assertOk()->assertSee('Late Supplier')->assertDontSee('Clear Supplier');
        $this->get(route('addSupplier', ['status' => 'settled']))->assertOk()->assertSee('Clear Supplier')->assertDontSee('Late Supplier');
        $this->get(route('addSupplier', ['q' => '01811']))->assertOk()->assertSee('Late Supplier')->assertDontSee('Clear Supplier');
    }

    private function shop(string $name): array
    {
        $business = BusinessSetup::forceCreate(['businessName' => $name]);
        $actor = AdminUser::forceCreate([
            'fullName' => 'Supplier Admin', 'mail' => uniqid('sup-', true).'@example.test',
            'password' => bcrypt('test-only'), 'businessId' => $business->id, 'role' => 'admin',
        ]);
        return [$business, $actor];
    }

    /** A purchase invoice whose paid amount is spread over its lines the way the purchase screen does. */
    private function invoice(int $businessId, int $supplierId, string $number, float $grand, float $paid, $at, array $lineTotals): int
    {
        $id = DB::table('purchase_invoices')->insertGetId([
            'businessId' => $businessId, 'supplier_id' => $supplierId, 'invoice' => $number, 'purchase_date' => $at->toDateString(),
            'total_amount' => $grand, 'discount_amount' => 0, 'grand_total' => $grand, 'paid_amount' => $paid, 'due_amount' => $grand - $paid,
            'created_at' => $at, 'updated_at' => $at,
        ]);
        $leftPaid = $paid;
        foreach ($lineTotals as $i => $total) {
            $linePaid = $i === count($lineTotals) - 1 ? $leftPaid : min($leftPaid, round($paid * $total / $grand, 2));
            $leftPaid -= $linePaid;
            DB::table('purchase_products')->insert([
                'businessId' => $businessId, 'supplier' => $supplierId, 'purchase_invoice_id' => $id, 'invoice' => $number,
                'purchase_date' => $at->toDateString(), 'qty' => 1, 'buyPrice' => $total, 'totalAmount' => $total,
                'grandTotal' => $total, 'paidAmount' => $linePaid, 'dueAmount' => $total - $linePaid, 'created_at' => $at, 'updated_at' => $at,
            ]);
        }
        return $id;
    }

    private function legacyLine(int $businessId, int $supplierId, float $total, float $paid, $at): int
    {
        return DB::table('purchase_products')->insertGetId([
            'businessId' => $businessId, 'supplier' => $supplierId, 'invoice' => 'OLD-'.uniqid(), 'purchase_date' => $at->toDateString(),
            'qty' => 1, 'buyPrice' => $total, 'totalAmount' => $total, 'grandTotal' => $total, 'paidAmount' => $paid,
            'dueAmount' => $total - $paid, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }
}
