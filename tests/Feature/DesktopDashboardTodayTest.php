<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AdminUser;
use App\Models\BusinessSetup;
use App\Models\Customer;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\SaleProduct;
use App\Services\DashboardToday;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesktopDashboardTodayTest extends TestCase
{
    use RefreshDatabase;

    public function test_desktop_summary_uses_only_the_actors_business_and_cash_account_balance(): void
    {
        BusinessSetup::forceCreate(['id'=>1,'businessName'=>'North Store']);
        BusinessSetup::forceCreate(['id'=>2,'businessName'=>'South Store']);
        $actor = AdminUser::create([
            'fullName'=>'Dashboard Tester','sureName'=>'Test','storeName'=>'North Store',
            'mail'=>'desktop-dashboard@example.test','contactNumber'=>'000','password'=>bcrypt('secret'),
            'role'=>'admin','businessId'=>1,
        ]);
        Customer::forceCreate(['businessId'=>1,'name'=>'North Customer','openingBalance'=>25]);
        Customer::forceCreate(['businessId'=>2,'name'=>'South Customer','openingBalance'=>900]);
        Product::forceCreate(['businessId'=>1,'name'=>'North Product','quantity'=>'5']);
        Product::forceCreate(['businessId'=>2,'name'=>'South Product','quantity'=>'5']);
        Account::forceCreate(['businessId'=>1,'account_code'=>'1000','account_name'=>'Cash','account_type'=>'asset','current_balance'=>410,'opening_balance'=>0,'is_active'=>true]);
        Account::forceCreate(['businessId'=>1,'account_code'=>'1100','account_name'=>'Bank Account','account_type'=>'asset','current_balance'=>800,'opening_balance'=>0,'is_active'=>true]);
        Account::forceCreate(['businessId'=>2,'account_code'=>'1000','account_name'=>'Cash','account_type'=>'asset','current_balance'=>9900,'opening_balance'=>0,'is_active'=>true]);

        $today = Carbon::parse('2026-10-29');
        $sale = SaleProduct::withoutGlobalScopes()->forceCreate([
            'businessId'=>1,'date'=>$today->toDateString(),'invoice'=>'SAL-NORTH-1','customerId'=>null,
            'grandTotal'=>1000,'paidAmount'=>700,'invoiceDue'=>300,'status'=>'complete',
        ]);
        InvoiceItem::withoutGlobalScopes()->forceCreate([
            'businessId'=>1,'saleId'=>$sale->id,'qty'=>2,'salePrice'=>500,'buyPrice'=>400,
            'totalSale'=>1000,'totalPurchase'=>800,'profitTotal'=>200,
        ]);
        SaleProduct::withoutGlobalScopes()->forceCreate([
            'businessId'=>1,'date'=>$today->copy()->subDay()->toDateString(),'invoice'=>'SAL-NORTH-0',
            'grandTotal'=>500,'paidAmount'=>400,'invoiceDue'=>100,'status'=>'complete',
        ]);
        SaleProduct::withoutGlobalScopes()->forceCreate([
            'businessId'=>2,'date'=>$today->toDateString(),'invoice'=>'SAL-SOUTH-1',
            'grandTotal'=>10000,'paidAmount'=>10000,'invoiceDue'=>0,'status'=>'complete',
        ]);

        $summary = app(DashboardToday::class)->desktopSummary($actor, $today);

        $this->assertSame(1000.0, $summary['sales']);
        $this->assertSame(410.0, $summary['cash']);
        $this->assertSame(425.0, $summary['due']);
        $this->assertSame(200.0, $summary['profit']);
        $this->assertSame(500.0, $summary['yesterday_sales']);
        $this->assertSame(1, $summary['quick']['products']);
        $this->assertSame(1, $summary['quick']['due_customers']);
        $this->assertSame(0, $summary['quick']['today_purchases']);
        $this->assertSame(0.0, $summary['quick']['today_expense']);
        $this->assertSame(0, $summary['quick']['today_returns']);
        $this->assertSame(['SAL-NORTH-1','SAL-NORTH-0'], array_column($summary['recent'],'invoice'));
        $this->assertCount(7, $summary['series']['labels']);
        $this->assertCount(7, $summary['series']['due']);
    }

    public function test_desktop_dashboard_renders_the_new_attention_and_quick_action_sections(): void
    {
        BusinessSetup::forceCreate(['id'=>1,'businessName'=>'North Store']);
        $actor = AdminUser::create([
            'fullName'=>'Dashboard Tester','sureName'=>'Test','storeName'=>'North Store',
            'mail'=>'desktop-dashboard-view@example.test','contactNumber'=>'000','password'=>bcrypt('secret'),
            'role'=>'admin','businessId'=>1,
        ]);

        $this->actingAs($actor, 'admin')->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-desktop-home', false)
            ->assertSee(__('desktop.home_attention'))
            ->assertSee(__('desktop.home_quick_actions'))
            ->assertSee(__('desktop.home_recent_sales'))
            ->assertSee('rn-d-home-receipts', false)
            ->assertDontSee('data-desktop-section-nav', false)
            ->assertDontSee('rn-financial-chart', false);
        $this->assertSame(6, substr_count($this->get(route('dashboard'))->getContent(), 'data-desktop-quick-action'));
    }
}
