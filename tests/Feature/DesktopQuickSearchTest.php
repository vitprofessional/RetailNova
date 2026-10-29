<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\BusinessSetup;
use App\Models\Customer;
use App\Models\Product;
use App\Services\BusinessNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesktopQuickSearchTest extends TestCase
{
    use RefreshDatabase;

    private function sectionRoutes(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);

        return array_map(
            fn ($node) => $node->getAttribute('data-desktop-route'),
            iterator_to_array($xpath->query('//*[@data-desktop-section-nav]//a[@data-desktop-route]'))
        );
    }

    private function desktopRouteNames(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);

        return array_map(
            fn ($node) => $node->getAttribute('data-desktop-route'),
            iterator_to_array($xpath->query('//*[@data-desktop-shell]//*[@data-desktop-route]'))
        );
    }

    private function activeDesktopRoutes(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);

        return array_map(
            fn ($node) => $node->getAttribute('data-desktop-route'),
            iterator_to_array($xpath->query('//*[@data-desktop-shell]//*[@data-desktop-route and @aria-current="page"]'))
        );
    }

    private function mainRouteForGroup(string $html, string $groupId): ?string
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);
        $nodes = $xpath->query('//*[@data-desktop-shell]//*[@data-nav-group="'.$groupId.'"]//a[@data-desktop-route]');

        return $nodes->length ? $nodes->item(0)->getAttribute('data-desktop-route') : null;
    }

    public function test_quick_search_returns_only_records_owned_by_the_signed_in_business(): void
    {
        $own = BusinessSetup::forceCreate(['businessName' => 'Own Shop']);
        $other = BusinessSetup::forceCreate(['businessName' => 'Other Shop']);
        $actor = AdminUser::forceCreate([
            'fullName' => 'Search Admin', 'mail' => 'search-admin@example.test',
            'password' => bcrypt('test-only'), 'businessId' => $own->id, 'role' => 'admin',
        ]);
        Product::forceCreate(['name' => 'Orchid Tea', 'businessId' => $own->id]);
        Product::forceCreate(['name' => 'Orchid Coffee', 'businessId' => $other->id]);
        Customer::forceCreate(['name' => 'Orchid Customer', 'businessId' => $other->id]);
        $this->actingAs($actor, 'admin');

        $response = $this->getJson(route('desktop.search', ['q' => 'Orchid']))->assertOk();
        $labels = collect($response->json('results'))->pluck('label');

        $this->assertTrue($labels->contains('Orchid Tea'));
        $this->assertFalse($labels->contains('Orchid Coffee'));
        $this->assertFalse($labels->contains('Orchid Customer'));
    }

    public function test_desktop_authenticated_layout_contains_new_two_row_navigation(): void
    {
        $business = BusinessSetup::forceCreate(['businessName' => 'Header Shop']);
        $actor = AdminUser::forceCreate([
            'fullName' => 'Header Admin', 'mail' => 'header-admin@example.test',
            'password' => bcrypt('test-only'), 'businessId' => $business->id, 'role' => 'admin',
        ]);

        $this->actingAs($actor, 'admin')->get(route('dashboard'))->assertOk()
            ->assertSee('data-desktop-shell', false)
            ->assertSee('rn-d-main-nav', false)
            ->assertSee('Ctrl K', false)
            ->assertDontSee('navigation.desktop.home')
            ->assertSee('data-desktop-hotkey="F4"', false);
    }

    public function test_unassigned_non_superadmin_cannot_search_the_sole_business(): void
    {
        $business = BusinessSetup::forceCreate(['businessName' => 'Sole Shop']);
        $actor = AdminUser::forceCreate([
            'fullName' => 'Unassigned User', 'mail' => 'unassigned-search@example.test',
            'password' => bcrypt('test-only'), 'businessId' => null, 'role' => 'salesmanager',
        ]);
        Product::forceCreate(['name' => 'Private Item', 'businessId' => $business->id]);

        $this->actingAs($actor, 'admin')
            ->getJson(route('desktop.search', ['q' => 'Private']))
            ->assertForbidden();
    }

    public function test_section_tabs_match_authorized_business_navigation_and_never_render_hover_menus(): void
    {
        $business = BusinessSetup::forceCreate(['businessName' => 'Navigation Shop', 'businessType' => 'computer_shop']);
        $actor = AdminUser::forceCreate([
            'fullName' => 'Navigation Admin', 'mail' => 'navigation-admin@example.test',
            'password' => bcrypt('test-only'), 'businessId' => $business->id, 'role' => 'admin',
        ]);
        $this->actingAs($actor, 'admin');
        app()->setLocale('bn');
        $sections = app(\App\Services\DesktopNavigation::class)->sections();
        $this->assertCount(10, $sections);
        $this->assertSame(
            ['হোম','বিক্রি','কেনা','প্রোডাক্ট ও স্টক','কাস্টমার','সাপ্লায়ার','খরচ','ক্যাশবক্স','রিপোর্ট','সেটিংস'],
            collect($sections)->map(fn ($section) => __($section['key']))->all()
        );
        $allowed = collect(app(BusinessNavigation::class)->groups())->flatMap(fn ($group) => $group['items'])->pluck('route')->push('admin.profile.show')->unique()->all();
        $sectionsById = collect($sections)->keyBy('id');
        $this->assertSame(['newsale','saleList','returnSaleList','quotation.create','provideService'], collect($sectionsById['sale']['tabs'])->pluck('route')->all());
        $this->assertSame(['productlist','addProduct','stockProduct','addCategory','barcode.index','damageProductList'], collect($sectionsById['category']['tabs'])->pluck('route')->all());
        $covered = collect($sections)->flatMap(fn ($section) => collect($section['tabs'])->merge($section['inner_tabs'] ?? [])->pluck('route'))->unique()->all();
        $this->assertSame([], array_values(array_diff($covered, $allowed)), 'Desktop tabs must not expose routes absent from the role-aware navigation source.');

        $sales = $this->get(route('saleList'))->assertOk();
        $sales->assertSee('data-desktop-main-nav', false)
            ->assertSee('data-section-group="sale"', false)
            ->assertSee('data-desktop-route="newsale"', false)
            ->assertSee('data-desktop-route="saleList"', false)
            ->assertDontSee('<strong>বিক্রি</strong>', false)
            ->assertDontSee('rn-d-nav-menu', false);
        $this->assertContains('saleList', $this->activeDesktopRoutes($sales->getContent()));

        $actor->update(['role' => 'salesmanager']);
        $salesManagerSections = app(\App\Services\DesktopNavigation::class)->sections();
        $this->assertSame(['newsale','saleList','returnSaleList','quotation.create','provideService'], collect($salesManagerSections)->firstWhere('id','sale')['tabs'] ? collect(collect($salesManagerSections)->firstWhere('id','sale')['tabs'])->pluck('route')->all() : []);
        $allowed = collect(app(BusinessNavigation::class)->groups())->flatMap(fn ($group) => $group['items'])->pluck('route')->push('admin.profile.show')->all();
        $response = $this->get(route('saleList'))->assertOk();
        $renderedRoutes = $this->desktopRouteNames($response->getContent());
        $this->assertSame([], array_values(array_diff($renderedRoutes, $allowed)));
        $this->assertNotContains('audits.index', $renderedRoutes);
        $this->assertNotContains('expense.list', $renderedRoutes);
    }
}
