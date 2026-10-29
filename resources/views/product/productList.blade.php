@extends('include')
@section('backTitle'){{ __('common.heading_product_list') }}@endsection
@section('container')
{{-- Desktop catalog follows the approved product-card layout; mobile list stays in its existing component. --}}
@mobile
@include('mobile.lists.page', ['list' => new \App\Services\MobileLists\ProductsList('productlist')])
@else
<link rel="stylesheet" href="{{ asset('css/inventory-products.css') }}?v={{ filemtime(public_path('css/inventory-products.css')) }}">
<div class="col-12">@include('sweetalert::alert')</div>
@php
    $stockSummary = $stockSummary ?? ['total' => count($listItem ?? []), 'in_stock' => 0, 'low_stock' => 0, 'out_of_stock' => 0];
    $catalogProducts = collect($listItem ?? []);
    $categoryGlyphs = ['ri-apps-2-line','ri-smartphone-line','ri-tools-line','ri-lightbulb-line','ri-battery-2-charge-line','ri-capsule-line','ri-plug-line','ri-usb-line'];
    $activeAttention = request('attention', 'all');
@endphp
<main class="rn-d-products" data-desktop-product-catalog>
    <header class="rn-d-products-head">
        <div><h1>{{ __('inventory.product_list') }}</h1><p data-product-summary data-total="{{ $stockSummary['total'] }}" data-in-stock="{{ $stockSummary['in_stock'] }}" data-low-stock="{{ $stockSummary['low_stock'] }}" data-out-of-stock="{{ $stockSummary['out_of_stock'] }}"><strong>{{ \App\Support\LocalizedNumber::count($stockSummary['total']) }}</strong> {{ __('desktop.product_count') }} <span>·</span> <strong>{{ \App\Support\LocalizedNumber::count($stockSummary['low_stock']) }}</strong> {{ __('inventory.catalog_metrics_low_stock') }} <span>·</span> <strong>{{ \App\Support\LocalizedNumber::count($stockSummary['out_of_stock']) }}</strong> {{ __('inventory.catalog_metrics_out_of_stock') }}</p></div>
        <div class="rn-d-products-actions">
            <label class="rn-d-products-search"><i class="ri-search-line" aria-hidden="true"></i><span class="sr-only">{{ __('common.search') }}</span><input type="search" id="rnProductSearch" placeholder="{{ __('inventory.search_products') }}" autocomplete="off"></label>
            <a class="rn-d-product-outline" href="{{ route('barcode.index') }}"><i class="ri-barcode-line" aria-hidden="true"></i>{{ __('inventory.barcode') }}</a>
            <a class="rn-d-product-primary" href="{{ route('addProduct') }}"><i class="ri-add-line" aria-hidden="true"></i>{{ __('inventory.create_product') }}</a>
        </div>
    </header>
    <nav class="rn-d-product-categories" aria-label="{{ __('inventory.category') }}">
        <button type="button" class="is-active" data-product-category="all"><i class="ri-apps-2-line" aria-hidden="true"></i>{{ __('inventory.all_categories') }}</button>
        @foreach(($categoryList ?? collect())->take(7) as $index => $category)
            <button type="button" data-product-category="{{ $category->name }}"><i class="{{ $categoryGlyphs[($index + 1) % count($categoryGlyphs)] }}" aria-hidden="true"></i>{{ $category->name }}</button>
        @endforeach
        <span class="rn-d-products-spacer"></span>
        <div class="rn-d-product-stock-filter" role="group" aria-label="{{ __('inventory.current_stock') }}">
            <button type="button" class="{{ $activeAttention === 'all' ? 'is-active' : '' }}" data-stock-filter="all">{{ __('common.all') }}</button>
            <button type="button" class="{{ $activeAttention === 'low-stock' ? 'is-active' : '' }}" data-stock-filter="low">{{ __('inventory.catalog_metrics_low_stock') }}</button>
            <button type="button" class="{{ $activeAttention === 'out-of-stock' ? 'is-active' : '' }}" data-stock-filter="out">{{ __('inventory.catalog_metrics_out_of_stock') }}</button>
        </div>
        <details class="rn-d-product-brands"><summary><i class="ri-equalizer-2-line" aria-hidden="true"></i>{{ __('common.filter') }}</summary><div><label for="rnProductBrand">{{ __('inventory.brand') }}</label><select id="rnProductBrand"><option value="">{{ __('inventory.all_brands') }}</option>@foreach($brandList ?? [] as $brand)<option value="{{ $brand->name }}">{{ $brand->name }}</option>@endforeach</select><label for="rnProductSort">{{ __('desktop.product_sort') }}</label><select id="rnProductSort"><option value="newest">{{ __('desktop.product_sort_newest') }}</option><option value="name">{{ __('common.name') }}</option></select></div></details>
    </nav>
    <section class="rn-d-product-grid" aria-label="{{ __('inventory.product_list') }}" data-product-grid>
        @forelse($catalogProducts as $productList)
            @php
                $totalStock = (int) $productList->total_stock;
                $stockStatus = $productList->is_out_of_stock ? 'out_of_stock' : ($productList->is_low_stock ? 'low_stock' : 'in_stock');
                $catalogPrice = $productList->catalog_price ?? null;
                $categoryName = (string) ($productList->categoryModel->name ?? $productList->category ?? '');
                $brandName = (string) ($productList->brandModel->name ?? $productList->brand ?? '');
                $categoryIndex = collect($categoryList ?? [])->search(fn ($category) => (string) $category->id === (string) $productList->category || (string) $category->name === $categoryName);
                $icon = $categoryGlyphs[((int) ($categoryIndex === false ? 0 : $categoryIndex) + 1) % count($categoryGlyphs)];
            @endphp
            <article class="rn-d-product-card {{ $productList->is_out_of_stock ? 'is-out' : '' }}" data-product-card data-id="{{ $productList->id }}" data-name="{{ mb_strtolower($productList->name.' '.$brandName.' '.($productList->barCode ?? '')) }}" data-brand="{{ $brandName }}" data-category="{{ $categoryName }}" data-stock="{{ $productList->is_out_of_stock ? 'out' : ($productList->is_low_stock ? 'low' : 'ok') }}">
                <div class="rn-d-product-image">
                    @if($productList->image_thumbnail_url)<img src="{{ $productList->image_thumbnail_url }}" alt="" loading="lazy">@else<i class="{{ $icon }}" aria-hidden="true"></i>@endif
                    <span class="rn-d-product-stock is-{{ $productList->is_out_of_stock ? 'out' : ($productList->is_low_stock ? 'low' : 'ok') }}">{{ __('desktop.product_stock_label') }} {{ \App\Support\LocalizedNumber::count($totalStock) }}{{ __('desktop.product_stock_suffix') }}</span>
                </div>
                <div class="rn-d-product-card-body">
                    <h2 title="{{ $productList->name }}">{{ $productList->name }}</h2>
                    <p>{{ $brandName ?: __('inventory.brand') }} <span>·</span> {{ $productList->unitModel->name ?? $productList->unitName ?? __('inventory.unit') }}</p>
                    <strong class="rn-d-product-price">{{ $catalogPrice !== null ? \App\Support\LocalizedNumber::money($catalogPrice) : '—' }}</strong>
                    <div class="rn-d-product-card-actions">
                        @if(!$productList->is_out_of_stock && $catalogPrice !== null)
                            <a class="rn-d-product-sell" href="{{ route('newsale', ['addProduct' => $productList->id]) }}"><i class="ri-shopping-cart-2-line" aria-hidden="true"></i>{{ __('desktop.product_sell') }}</a>
                        @elseif($productList->is_out_of_stock)
                            <a class="rn-d-product-buy" href="{{ route('addPurchase') }}"><i class="ri-shopping-bag-3-line" aria-hidden="true"></i>{{ __('desktop.product_buy') }}</a>
                        @else
                            <span class="rn-d-product-buy is-disabled"><i class="ri-information-line" aria-hidden="true"></i>{{ __('desktop.product_price_missing') }}</span>
                        @endif
                        @canEdit(false)<a class="rn-d-product-edit" href="{{ route('editProduct', ['id' => $productList->id]) }}" aria-label="{{ __('inventory.edit') }} {{ $productList->name }}"><i class="ri-pencil-line" aria-hidden="true"></i></a>@endcanEdit
                    </div>
                </div>
            </article>
        @empty
            <p class="rn-d-products-empty">{{ __('inventory.no_products_found') }}</p>
        @endforelse
    </section>
    <details class="rn-d-product-legacy" data-product-tools>
        <summary><i class="ri-more-2-fill" aria-hidden="true"></i>{{ __('desktop.product_more_tools') }} · {{ __('inventory.catalog_table_title') }}</summary>
        @include('partials.bulk-actions', ['deleteRoute' => 'products.bulkDelete', 'entity' => 'Products'])
    <section class="rn-catalog-table-card" aria-labelledby="rn-catalog-table-title">
        <div class="rn-catalog-table-heading">
            <div class="rn-catalog-table-title">
                <span class="rn-catalog-table-icon" aria-hidden="true"><i class="las la-database"></i></span>
                <div><h2 id="rn-catalog-table-title">{{ __('inventory.catalog_table_title') }}</h2><p>{{ __('inventory.catalog_record_count', ['count' => $stockSummary['total']]) }}</p></div>
            </div>
            <label class="rn-catalog-page-size">{{ __('inventory.show') }}
                <select id="productPageLength" class="form-control" aria-label="{{ __('inventory.entries_per_page') }}">
                    <option value="10">10</option><option value="25">25</option><option value="50">50</option>
                </select>
                {{ __('inventory.entries') }}
            </label>
        </div>
        <div class="rn-catalog-table-scroll">
            {{-- The shared catalog search binding initializes this table with its custom page-size control. --}}
            <table id="productTable" class="table mb-0 table-bordered rn-table-pro">
                <thead>
                    <tr>
                        <th class="rn-check-column"><div class="checkbox d-inline-block"><input type="checkbox" class="checkbox-input" id="selectAllProducts"><label for="selectAllProducts" class="mb-0"></label></div></th>
                        <th>{{ __('inventory.product_name') }}</th>
                        <th>{{ __('inventory.brand') }}</th>
                        <th>{{ __('inventory.category') }}</th>
                        <th>{{ __('inventory.unit') }}</th>
                        <th>{{ __('inventory.alert_quantity') }}</th>
                        <th>{{ __('inventory.current_stock') }}</th>
                        <th>{{ __('inventory.barcode') }}</th>
                        <th>{{ __('inventory.details') }}</th>
                        <th>{{ __('inventory.action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($listItem ?? [] as $productList)
                        @php
                            $totalStock = $productList->total_stock;
                            $stockStatus = $productList->is_out_of_stock ? 'out_of_stock' : ($productList->is_low_stock ? 'low_stock' : 'in_stock');
                        @endphp
                        <tr>
                            <td><div class="checkbox d-inline-block"><input type="checkbox" class="checkbox-input bulk-select" value="{{ $productList->id }}"><label class="mb-0"></label></div></td>
                            <td class="rn-product-name-cell"><span class="rn-entity-image-line">@if($productList->image_thumbnail_url)<img src="{{ $productList->image_thumbnail_url }}" alt="" class="rn-entity-thumbnail" loading="lazy">@endif<span>{{ $productList->name }}</span></span></td>
                            <td>{{ $productList->brandModel->name ?? '-' }}</td>
                            <td>{{ $productList->categoryModel->name ?? '-' }}</td>
                            <td>{{ $productList->unitModel->name ?? '-' }}</td>
                            <td class="rn-number-cell">{{ \App\Support\LocalizedNumber::count($productList->quantity ?? 0) }}</td>
                            <td><span class="rn-stock-badge rn-stock-{{ $stockStatus }}">{{ \App\Support\LocalizedNumber::count($totalStock) }} <span>{{ __('inventory.'.$stockStatus) }}</span></span></td>
                            <td class="rn-barcode-cell">{{ $productList->barCode ?: '-' }}</td>
                            <td class="rn-details-cell" title="{{ $productList->details }}">{{ $productList->details ?: '-' }}</td>
                            <td><div class="rn-product-row-actions">
                                @canEdit(false)
                                    <a class="rn-row-action rn-row-edit" href="{{ route('editProduct', ['id' => $productList->id]) }}" title="{{ __('inventory.edit') }}" aria-label="{{ __('inventory.edit') }} {{ $productList->name }}"><i class="ri-pencil-line" aria-hidden="true"></i></a>
                                    <form method="POST" action="{{ route('delProduct', ['id' => $productList->id]) }}" data-onsubmit="confirm" data-confirm="{{ __('inventory.confirm_delete_product') }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="rn-row-action rn-row-delete" title="{{ __('inventory.delete') }}" aria-label="{{ __('inventory.delete') }} {{ $productList->name }}"><i class="ri-delete-bin-line" aria-hidden="true"></i></button>
                                    </form>
                                @endcanEdit
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="rn-catalog-empty">{{ __('inventory.no_products_found') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    </details>
</main>
@endmobile
@endsection

@section('scripts')
@desktop
    @parent
    @include('partials.bulk-actions-script')
    <script>
    (function(){
        var cards = Array.from(document.querySelectorAll('[data-product-card]'));
        var search = document.getElementById('rnProductSearch');
        var brand = document.getElementById('rnProductBrand');
        var category = 'all';
        var stock = 'all';
        function apply(){
            var query = (search && search.value || '').trim().toLocaleLowerCase();
            cards.forEach(function(card){
                var matches = (!query || card.dataset.name.includes(query)) && (!brand || !brand.value || card.dataset.brand === brand.value) &&
                    (category === 'all' || card.dataset.category === category) &&
                    (stock === 'all' || (stock === 'low' && card.dataset.stock === 'low') || (stock === 'out' && card.dataset.stock === 'out'));
                card.hidden = !matches;
            });
        }
        if(search) search.addEventListener('input', apply);
        if(brand) brand.addEventListener('change', apply);
        document.querySelectorAll('[data-product-category]').forEach(function(button){button.addEventListener('click',function(){category=button.dataset.productCategory;document.querySelectorAll('[data-product-category]').forEach(function(item){item.classList.toggle('is-active',item===button);});apply();});});
        document.querySelectorAll('[data-stock-filter]').forEach(function(button){button.addEventListener('click',function(){stock=button.dataset.stockFilter;document.querySelectorAll('[data-stock-filter]').forEach(function(item){item.classList.toggle('is-active',item===button);});apply();});});
        var sort = document.getElementById('rnProductSort');
        if(sort) sort.addEventListener('change',function(){var grid=document.querySelector('[data-product-grid]');cards.sort(function(a,b){return sort.value==='name'?a.dataset.name.localeCompare(b.dataset.name):Number(b.dataset.id||0)-Number(a.dataset.id||0);}).forEach(function(card){grid.appendChild(card);});});
    })();
    </script>

@enddesktop
@endsection
