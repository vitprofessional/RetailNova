@php
    $rnDesktopGroups = app(\App\Services\DesktopNavigation::class)->sections();
    $rnDesktopCurrent = collect($rnDesktopGroups)->first(fn ($group) => $group['active']);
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
            <span class="rn-d-brand-mark" aria-hidden="true"><b>র</b></span>
            <span>{{ __('authentication.login_brand_name') }}</span>
        </a>
        <nav class="rn-d-main-nav" aria-label="{{ __('desktop.main_navigation') }}" data-desktop-main-nav>
            @foreach($rnDesktopGroups as $group)
                @php $mainItem = $group['primary_item']; @endphp
                @if($mainItem)
                    <a class="rn-d-nav-item {{ $group['active'] ? 'is-active' : '' }}" href="{{ route($mainItem['route']) }}" data-nav-group="{{ $group['id'] }}" data-desktop-route="{{ $mainItem['route'] }}" @if($group['active']) aria-current="page" @endif @if($mainItem['route'] === 'addPurchase') data-desktop-hotkey="F3" @endif title="{{ __($group['key']) }}">
                        <i class="{{ $group['icon'] }}" aria-hidden="true"></i>
                        <span class="rn-d-nav-label">{{ __($group['key']) }}</span>
                        @if($group['id'] === 'category' && $rnDesktopLowStockCount > 0)<b class="rn-d-nav-badge">{{ \App\Support\LocalizedNumber::count($rnDesktopLowStockCount) }}</b>@endif
                    </a>
                @else
                    <span class="rn-d-nav-item is-unavailable" data-nav-group="{{ $group['id'] }}" aria-disabled="true"><i class="{{ $group['icon'] }}" aria-hidden="true"></i><span class="rn-d-nav-label">{{ __($group['key']) }}</span></span>
                @endif
            @endforeach
        </nav>
        <div class="rn-d-top-actions">
            <button class="rn-d-icon-button" type="button" data-rn-search-toggle aria-label="{{ __('navigation.search_here') }}" title="{{ __('navigation.search_here') }} (Ctrl K)"><i class="ri-search-line" aria-hidden="true"></i></button>
            <form class="rn-d-search" role="search" data-rn-quick-search action="{{ route('desktop.search') }}" method="get">
                <i class="ri-search-line" aria-hidden="true"></i>
                <input type="search" name="q" autocomplete="off" placeholder="{{ __('desktop.search_placeholder') }}" aria-label="{{ __('navigation.search_here') }}" aria-expanded="false" aria-controls="rn-d-search-results">
                <kbd data-latin-ok>Ctrl K</kbd>
                <div class="rn-d-search-results" id="rn-d-search-results" role="listbox" hidden></div>
            </form>
            <button class="rn-d-icon-button" type="button" aria-label="{{ __('navigation.notifications') }}" title="{{ __('navigation.notifications') }}"><i class="ri-notification-3-line" aria-hidden="true"></i></button>
            @if(\Illuminate\Support\Facades\Route::has('newsale'))
                <a class="rn-d-hotkey-target" data-desktop-hotkey="F2" href="{{ route('newsale') }}" tabindex="-1" aria-hidden="true"></a>
            @endif
            <details class="rn-d-profile-menu" data-rn-profile-menu>
                <summary class="rn-d-profile" aria-label="{{ __('navigation.my_profile') }}" title="{{ $rnDesktopActor?->fullName ?? __('navigation.my_profile') }}">{{ $rnDesktopInitials ?: 'র' }}</summary>
                <div class="rn-d-profile-panel">
                    <div class="rn-d-profile-head">
                        <span class="rn-d-profile-avatar" aria-hidden="true">{{ $rnDesktopInitials ?: 'র' }}</span>
                        <span class="rn-d-profile-who">
                            <strong>{{ $rnDesktopActor?->fullName }}</strong>
                            @if($rnDesktopActor?->mail)<small data-latin-ok>{{ $rnDesktopActor->mail }}</small>@endif
                        </span>
                    </div>
                    <div class="rn-d-profile-branch"><i class="ri-store-2-line" aria-hidden="true"></i>{{ $rnBusinessName }}</div>
                    @if(\Illuminate\Support\Facades\Route::has('admin.profile.show'))
                        <a class="rn-d-profile-link" href="{{ route('admin.profile.show') }}"><i class="ri-user-3-line" aria-hidden="true"></i>{{ __('navigation.my_profile') }}</a>
                    @endif
                    <a class="rn-d-profile-link rn-d-profile-signout" href="{{ route('logout') }}" data-rn-signout><i class="ri-logout-box-r-line" aria-hidden="true"></i>{{ __('navigation.sign_out') }}</a>
                </div>
            </details>
        </div>
    </div>
    @if(\Illuminate\Support\Facades\Route::has('addProduct'))<a class="rn-d-hotkey-target" data-desktop-hotkey="F4" href="{{ route('addProduct') }}" tabindex="-1" aria-hidden="true"></a>@endif
    @if($rnDesktopCurrent && $rnDesktopCurrent['id'] !== 'dashboard' && count($rnDesktopCurrent['tabs']) > 0)
        <nav class="rn-d-section-nav" data-desktop-section-nav data-section-group="{{ $rnDesktopCurrent['id'] }}" aria-label="{{ __('desktop.section_navigation') }}">
            @foreach($rnDesktopCurrent['tabs'] as $tab)
                @php $tabActive = request()->routeIs(...$tab['active']); @endphp
                <a href="{{ route($tab['route']) }}" data-desktop-route="{{ $tab['route'] }}" class="{{ $tabActive ? 'is-active' : '' }}" @if($tabActive) aria-current="page" @endif @if($tab['route'] === 'addPurchase') data-desktop-hotkey="F3" @elseif($tab['route'] === 'addProduct') data-desktop-hotkey="F4" @endif>{{ isset($tab['desktop_key']) ? __('desktop.'.$tab['desktop_key']) : __('navigation.'.$tab['key']) }}</a>
            @endforeach
        </nav>
        @if(!empty($rnDesktopCurrent['inner_tabs']) && request()->routeIs('provideService', 'serviceProvideList', 'addServiceName'))
            <nav class="rn-d-service-nav" data-desktop-service-nav aria-label="{{ __('navigation.service') }}">
                @foreach($rnDesktopCurrent['inner_tabs'] as $tab)
                    @php $tabActive = request()->routeIs(...$tab['active']); @endphp
                    <a href="{{ route($tab['route']) }}" data-desktop-route="{{ $tab['route'] }}" class="{{ $tabActive ? 'is-active' : '' }}" @if($tabActive) aria-current="page" @endif>{{ __('navigation.'.$tab['key']) }}</a>
                @endforeach
            </nav>
        @endif
    @endif
</header>
