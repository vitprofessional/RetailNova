<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\BusinessSetup;
use App\Models\Customer;
use App\Models\CustomerPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private const DESKTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36';

    public function test_payment_settles_the_oldest_unpaid_sales_first(): void
    {
        [$business, $actor] = $this->shop('FIFO Shop');
        $customer = Customer::forceCreate(['name' => 'Rahim', 'businessId' => $business->id]);
        $old = $this->sale($business->id, $customer->id, 'S-OLD', 500, 200, now()->subDays(40));
        $new = $this->sale($business->id, $customer->id, 'S-NEW', 300, 0, now()->subDays(2));

        $this->actingAs($actor, 'admin')->withHeader('User-Agent', self::DESKTOP)
            ->post(route('customers.payment.store', ['id' => $customer->id]), ['amount' => 400, 'payment_method' => 'bkash', 'note' => 'by son'])
            ->assertRedirect(route('contact.ledger', ['type' => 'customer', 'id' => $customer->id]));

        $this->assertEquals(500, (float) DB::table('sale_products')->where('id', $old)->value('paidAmount'));
        $this->assertEquals(0, (float) DB::table('sale_products')->where('id', $old)->value('curDue'));
        $this->assertEquals(100, (float) DB::table('sale_products')->where('id', $new)->value('paidAmount'));
        $this->assertEquals(200, (float) DB::table('sale_products')->where('id', $new)->value('curDue'));
        $payment = CustomerPayment::query()->firstOrFail();
        $this->assertSame('bkash', $payment->payment_method);
        $this->assertSame((int) $actor->id, (int) $payment->received_by);
        $this->assertSame(2, $payment->allocations()->count());

        $this->get(route('contact.ledger', ['type' => 'customer', 'id' => $customer->id]))
            ->assertOk()->assertSee(__('customers.receive_payment'))->assertSee('by son')->assertSee('৳200');
    }

    public function test_overpaying_or_paying_with_nothing_due_is_refused(): void
    {
        [$business, $actor] = $this->shop('Overpay Shop');
        $customer = Customer::forceCreate(['name' => 'Karim', 'businessId' => $business->id]);
        $this->sale($business->id, $customer->id, 'S-1', 100, 60, now());
        $settled = Customer::forceCreate(['name' => 'Settled', 'businessId' => $business->id]);
        $this->sale($business->id, $settled->id, 'S-2', 100, 100, now());

        $this->actingAs($actor, 'admin');
        $this->post(route('customers.payment.store', ['id' => $customer->id]), ['amount' => 41, 'payment_method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('customers.payment.store', ['id' => $settled->id]), ['amount' => 1, 'payment_method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('customers.payment.store', ['id' => $customer->id]), ['amount' => 10, 'payment_method' => 'cheque'])->assertSessionHasErrors('payment_method');
        $this->assertSame(0, CustomerPayment::query()->withoutGlobalScopes()->count());
    }

    public function test_another_business_customer_cannot_be_paid(): void
    {
        [$business, $actor] = $this->shop('Mine');
        $other = BusinessSetup::forceCreate(['businessName' => 'Theirs']);
        $foreign = Customer::forceCreate(['name' => 'Foreign', 'businessId' => $other->id]);
        $this->sale($other->id, $foreign->id, 'S-F', 100, 0, now());

        $this->actingAs($actor, 'admin')
            ->post(route('customers.payment.store', ['id' => $foreign->id]), ['amount' => 10, 'payment_method' => 'cash'])
            ->assertNotFound();
        $this->assertEquals(0, (float) DB::table('sale_products')->where('invoice', 'S-F')->value('paidAmount'));
    }

    public function test_desktop_directory_shows_dues_and_filters_by_status(): void
    {
        [$business, $actor] = $this->shop('Directory Shop');
        $late = Customer::forceCreate(['name' => 'Late Payer', 'mobile' => '01711000001', 'businessId' => $business->id]);
        $recent = Customer::forceCreate(['name' => 'Recent Buyer', 'businessId' => $business->id]);
        $clear = Customer::forceCreate(['name' => 'Clear Account', 'businessId' => $business->id]);
        $this->sale($business->id, $late->id, 'D-1', 1000, 250, now()->subDays(45));
        $this->sale($business->id, $recent->id, 'D-2', 400, 100, now()->subDays(3));
        $this->sale($business->id, $clear->id, 'D-3', 200, 200, now()->subDays(3));

        $this->actingAs($actor, 'admin')->withHeader('User-Agent', self::DESKTOP);
        $this->get(route('addCustomer'))->assertOk()
            ->assertSeeInOrder(['Late Payer', 'Recent Buyer', 'Clear Account'])
            ->assertSee('৳1,050')
            ->assertSee(__('customers.collect'));
        $this->get(route('addCustomer', ['status' => 'overdue']))->assertOk()
            ->assertSee('Late Payer')->assertDontSee('Recent Buyer')->assertDontSee('Clear Account');
        $this->get(route('addCustomer', ['status' => 'settled']))->assertOk()
            ->assertSee('Clear Account')->assertDontSee('Late Payer');
        $this->get(route('addCustomer', ['q' => '01711']))->assertOk()
            ->assertSee('Late Payer')->assertDontSee('Recent Buyer');
    }

    private function shop(string $name): array
    {
        $business = BusinessSetup::forceCreate(['businessName' => $name]);
        $actor = AdminUser::forceCreate([
            'fullName' => 'Payments Admin', 'mail' => uniqid('pay-', true).'@example.test',
            'password' => bcrypt('test-only'), 'businessId' => $business->id, 'role' => 'admin',
        ]);

        return [$business, $actor];
    }

    private function sale(int $businessId, int $customerId, string $invoice, float $total, float $paid, $at): int
    {
        return DB::table('sale_products')->insertGetId([
            'businessId' => $businessId, 'customerId' => $customerId, 'invoice' => $invoice,
            'date' => $at->toDateString(), 'grandTotal' => $total, 'paidAmount' => $paid,
            'curDue' => max(0, $total - $paid), 'status' => 'Ordered', 'created_at' => $at, 'updated_at' => $at,
        ]);
    }
}
