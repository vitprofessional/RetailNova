@php
    $rnCatalogAllowedRoutes = collect(app(\App\Services\BusinessNavigation::class)->groups())
        ->flatMap(fn ($group) => $group['items'])->pluck('route')->all();
    $rnCatalogTabs = [
        ['route' => 'addCategory', 'active' => ['addCategory', 'editCategory'], 'label' => __('inventory.category')],
        ['route' => 'addBrand', 'active' => ['addBrand', 'editBrand'], 'label' => __('inventory.brand')],
        ['route' => 'addProductUnit', 'active' => ['addProductUnit', 'editProductUnit'], 'label' => __('inventory.product_unit')],
    ];
@endphp
<nav class="rn-d-catalog-tabs" aria-label="{{ __('desktop.tab_categories_brands') }}">
    @foreach($rnCatalogTabs as $tab)
        @if(in_array($tab['route'], $rnCatalogAllowedRoutes, true) && \Illuminate\Support\Facades\Route::has($tab['route']))
            @php $active = request()->routeIs(...$tab['active']); @endphp
            <a href="{{ route($tab['route']) }}" @if($active) aria-current="page" @endif class="{{ $active ? 'is-active' : '' }}">{{ $tab['label'] }}</a>
        @endif
    @endforeach
</nav>
