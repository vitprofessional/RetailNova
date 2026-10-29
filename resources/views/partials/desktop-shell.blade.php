@php
    $rnDesktopNavigation = app(\App\Services\BusinessNavigation::class)->groups();
    $rnDesktopGroups = [
        ['dashboard', 'desktop.home', 'ri-home-5-line', null],
        ['sale', 'sales_management', 'ri-shopping-bag-3-line', 'newsale'],
        ['parchase', 'new_purchase', 'ri-inbox-archive-line', 'addPurchase'],
        ['category', 'product_catalog', 'ri-box-3-line', 'productlist'],
        ['product', 'customer_directory', 'ri-group-line', 'addCustomer'],
        ['product', 'supplier_directory', 'ri-truck-line', 'addSupplier'],
        ['account', 'new_expense', 'ri-receipt-line', 'expense.list'],
        ['account', 'transactions', 'ri-safe-2-line', 'account.transactions'],
        ['reports', 'reports_analytics', 'ri-bar-chart-box-line', 'reports.business'],
        ['settings', 'business_settings', 'ri-settings-3-line', 'addBusinessSetupPage'],
    ];
    $rnDesktopItems = collect($rnDesktopNavigation)->mapWithKeys(fn ($group) => [$group['id'] => $group]);
    $rnDesktopCurrentGroup = collect($rnDesktopNavigation)->first(function ($group) {
        return collect($group['items'])->contains(fn ($item) => request()->routeIs(...$item['active']));
    });
    $rnDesktopActor = auth('admin')->user();
    $rnDesktopInitials = collect(preg_split('/\s+/u', trim((string) ($rnDesktopActor?->fullName ?? ''))))
        ->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('');
    $rnDesktopBusinessId = \App\Support\BusinessContext::validId($rnDesktopActor?->businessId);
    $rnDesktopLowStockCount = 0;
    if ($rnDesktopBusinessId) {
        $rnDesktopLowStockCount = \App\Models\Product::query()->where('businessId', $rnDesktopBusinessId)
            ->whereRaw('CAST(COALESCE(quantity, 0) AS DECIMAL(12,2)) > 0')
            ->whereRaw('(SELECT COALESCE(SUM(CAST(COALESCE(ps.currentStock, 0) AS DECIMAL(12,2))), 0) FROM product_stocks ps WHERE ps.productId = products.id AND ps.businessId = products.businessId) < CAST(COALESCE(products.quantity, 0) AS DECIMAL(12,2))')
            ->count();
    }
@endphp
<header class="rn-desktop-shell" data-desktop-shell style="display:none">
    <div class="rn-d-topbar">
        <a class="rn-d-brand" href="{{ route('dashboard') }}" aria-label="{{ __('navigation.dashboard') }}">
            <img src="{{ asset('logo.png') }}" alt="" width="35" height="35">
            <span>রিটেইল নোভা</span>
        </a>
        <form class="rn-d-search" role="search" data-rn-quick-search action="{{ route('desktop.search') }}" method="get">
            <i class="ri-search-line" aria-hidden="true"></i>
            <input type="search" name="q" autocomplete="off" placeholder="{{ __('desktop.search_placeholder') }}" aria-label="{{ __('navigation.search_here') }}" aria-expanded="false" aria-controls="rn-d-search-results">
            <kbd data-latin-ok>Ctrl K</kbd>
            <div class="rn-d-search-results" id="rn-d-search-results" role="listbox" hidden></div>
        </form>
        <div class="rn-d-top-actions">
            <span class="rn-d-branch" title="{{ $rnBusinessName }}"><i class="ri-store-2-line" aria-hidden="true"></i><span>{{ $rnBusinessName }}</span></span>
            <button class="rn-d-icon-button" type="button" aria-label="{{ __('navigation.notifications') }}" title="{{ __('navigation.notifications') }}"><i class="ri-notification-3-line" aria-hidden="true"></i></button>
            @if(\Illuminate\Support\Facades\Route::has('newsale'))
                <a class="rn-d-new-sale" href="{{ route('newsale') }}"><i class="ri-add-line" aria-hidden="true"></i>{{ __('desktop.new_sale') }} <kbd data-latin-ok>F2</kbd></a>
            @endif
            <a class="rn-d-profile" href="{{ route('admin.profile.show') }}" aria-label="{{ __('navigation.my_profile') }}" title="{{ $rnDesktopActor?->fullName ?? __('navigation.my_profile') }}">{{ $rnDesktopInitials ?: 'র' }}</a>
        </div>
    </div>
    <nav class="rn-d-main-nav" aria-label="{{ __('desktop.main_navigation') }}">
        @foreach($rnDesktopGroups as [$groupId, $labelKey, $icon, $preferredRoute])
            @php
                $label = str_starts_with($labelKey, 'desktop.') ? __($labelKey) : __('navigation.'.$labelKey);
                $group = $rnDesktopItems->get($groupId);
                $availableItems = $group ? collect($group['items'])->filter(fn ($item) => \Illuminate\Support\Facades\Route::has($item['route'])) : collect();
                $item = $preferredRoute
                    ? $availableItems->first(fn ($item) => $item['route'] === $preferredRoute)
                    : $availableItems->first();
                $item = $item ?: $availableItems->first();
                $matchedGroupItem = $availableItems->first(fn ($entry) => request()->routeIs(...$entry['active']));
                $relatedSectionIds = match ($groupId) {
                    'sale' => ['service'],
                    'parchase' => [],
                    default => [],
                };
                $relatedActive = collect($rnDesktopNavigation)
                    ->whereIn('id', $relatedSectionIds)
                    ->flatMap(fn ($section) => $section['items'])
                    ->contains(fn ($entry) => request()->routeIs(...$entry['active']));
                if ($groupId === 'sale') {
                    $relatedActive = $relatedActive || request()->routeIs('returnSaleList', 'returnSale', 'rma.*');
                } elseif ($groupId === 'parchase') {
                    $relatedActive = request()->routeIs('purchase.return.*', 'returnPurchaseList', 'returnPurchase', 'serialList');
                }
                $active = $matchedGroupItem && (
                    $groupId === 'product'
                        ? $matchedGroupItem['route'] === $item['route']
                        : ($groupId === 'account'
                            ? str_starts_with($matchedGroupItem['route'], $preferredRoute === 'expense.list' ? 'expense.' : 'account.')
                            : true)
                ) || $relatedActive;
            @endphp
            @if($group && $item)
                <div class="rn-d-nav-wrap" data-nav-group="{{ $groupId }}">
                    <a class="rn-d-nav-item {{ $active ? 'is-active' : '' }}" href="{{ route($item['route']) }}" data-desktop-route="{{ $item['route'] }}" @if($active) aria-current="page" @endif @if($item['route'] === 'addPurchase') data-desktop-hotkey="F3" @endif>
                        <span class="rn-d-nav-icon"><i class="{{ $icon }}" aria-hidden="true"></i></span>
                        <span>{{ $label }}</span>
                        @if($item['route'] === 'productlist' && $rnDesktopLowStockCount > 0)<b class="rn-d-nav-badge">{{ \App\Support\LocalizedNumber::count($rnDesktopLowStockCount) }}</b>@endif
                    </a>
                </div>
            @endif
        @endforeach
    </nav>
    @if(\Illuminate\Support\Facades\Route::has('addProduct'))<a class="rn-d-hotkey-target" data-desktop-hotkey="F4" href="{{ route('addProduct') }}" tabindex="-1" aria-hidden="true"></a>@endif
    @php
        $rnDesktopSectionRoute = request()->route()?->getName();
        $rnDesktopSectionTarget = match ($rnDesktopCurrentGroup['id'] ?? null) {
            'service' => $rnDesktopItems->get('sale'),
            'warranty' => str_starts_with((string) $rnDesktopSectionRoute, 'returnPurchase')
                || str_starts_with((string) $rnDesktopSectionRoute, 'purchase.return')
                || $rnDesktopSectionRoute === 'serialList'
                ? $rnDesktopItems->get('parchase') : $rnDesktopItems->get('sale'),
            default => $rnDesktopCurrentGroup,
        };
        $rnDesktopSectionItems = $rnDesktopSectionTarget
            ? collect($rnDesktopSectionTarget['items'])
            : collect();
        if (($rnDesktopSectionTarget['id'] ?? null) === 'sale') {
            $rnDesktopSectionItems = $rnDesktopSectionItems
                ->merge(collect($rnDesktopItems->get('warranty')['items'] ?? [])->filter(fn ($item) => in_array($item['route'], ['returnSaleList', 'rma.index'], true)))
                ->merge($rnDesktopItems->get('service')['items'] ?? []);
        } elseif (($rnDesktopSectionTarget['id'] ?? null) === 'parchase') {
            $rnDesktopSectionItems = $rnDesktopSectionItems
                ->merge(collect($rnDesktopItems->get('warranty')['items'] ?? [])->filter(fn ($item) => in_array($item['route'], ['returnPurchaseList', 'serialList'], true)));
        }
        $rnDesktopSectionItems = $rnDesktopSectionItems->filter(fn ($item) => \Illuminate\Support\Facades\Route::has($item['route']))->unique('route');
        $rnDesktopSectionOrder = match ($rnDesktopSectionTarget['id'] ?? null) {
            'sale' => ['newsale', 'saleList', 'returnSaleList', 'quotation.create', 'quotation.list', 'provideService', 'serviceProvideList', 'addServiceName', 'rma.index'],
            'parchase' => ['addPurchase', 'purchaseList', 'returnPurchaseList', 'serialList'],
            default => [],
        };
        if ($rnDesktopSectionOrder) {
            $rnDesktopSectionItems = $rnDesktopSectionItems->sortBy(function ($item) use ($rnDesktopSectionOrder) {
                $position = array_search($item['route'], $rnDesktopSectionOrder, true);
                return $position === false ? 999 : $position;
            })->values();
        } else {
            $rnDesktopSectionItems = $rnDesktopSectionItems->values();
        }
    @endphp
    @if($rnDesktopCurrentGroup && $rnDesktopSectionItems->count() > 1)
        <nav class="rn-d-section-nav" data-desktop-section-nav data-section-group="{{ $rnDesktopSectionTarget['id'] }}" aria-label="{{ __('desktop.section_navigation') }}">
            <strong>{{ __('navigation.'.$rnDesktopSectionTarget['key']) }}</strong>
            @foreach($rnDesktopSectionItems as $sectionItem)
                @php $sectionActive = request()->routeIs(...$sectionItem['active']); @endphp
                <a href="{{ route($sectionItem['route']) }}" data-desktop-route="{{ $sectionItem['route'] }}" class="{{ $sectionActive ? 'is-active' : '' }}" @if($sectionActive) aria-current="page" @endif @if($sectionItem['route'] === 'addPurchase') data-desktop-hotkey="F3" @elseif($sectionItem['route'] === 'addProduct') data-desktop-hotkey="F4" @endif>{{ __('navigation.'.$sectionItem['key']) }}</a>
            @endforeach
        </nav>
    @endif
</header>
