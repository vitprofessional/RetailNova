@extends('include')
@section('backTitle'){{ isset($profile) ? __('inventory.edit_product') : __('common.heading_new_products') }}@endsection
@section('container')
<link rel="stylesheet" href="{{ asset('css/inventory-products.css') }}?v={{ filemtime(public_path('css/inventory-products.css')) }}">
@mobile
    @include('product.mobileForm')
@else
@php
    $profile = $profile ?? null;
    $isEditing = $profile !== null;
    $brandList = $brandList ?? [];
    $categoryList = $categoryList ?? [];
    $productUnitList = $productUnitList ?? [];
    $facts = $productFacts ?? null;
    $brandId = old('brand', $profile->brand ?? null);
    $categoryId = old('category', $profile->category ?? null);
    $unitId = old('unitName', $profile->unitName ?? null);
    $imagePreview = $profile?->image_url;
    $suggestedBarcode = app(\App\Services\BarcodeService::class)->generateBarcode();
    $catalogueUrl = route('productlist');
@endphp
<div class="col-12">@include('sweetalert::alert')</div>
<div class="rn-d-form-page">
    <x-d.page-header
        :title="$isEditing ? __('inventory.edit_product_title') : __('inventory.new_product_title')"
        :subtitle="$isEditing ? $profile->name : __('inventory.new_product_subtitle')"
        :back="$catalogueUrl" :back-label="__('inventory.products_back')">
        <x-slot:actions>
            <a href="{{ $catalogueUrl }}" class="btn btn-secondary">{{ __('inventory.cancel') }}</a>
            @unless($isEditing)
                <button type="submit" form="rn-product-form" name="after_save" value="another" class="btn btn-secondary">{{ __('inventory.save_and_add_another') }}</button>
            @endunless
            <button type="submit" form="rn-product-form" name="after_save" value="list" class="btn btn-primary"><i class="ri-check-line" aria-hidden="true"></i>{{ $isEditing ? __('inventory.update_product_button') : __('inventory.save_product_button') }}</button>
        </x-slot:actions>
    </x-d.page-header>

    @if($errors->any())
        <div class="alert alert-danger rn-d-form-alert" role="alert" aria-live="polite">
            <strong>{{ __('inventory.check_product_form') }}</strong>
            <ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form id="rn-product-form" class="rn-d-form-grid" action="{{ route('saveProduct') }}" method="POST" enctype="multipart/form-data" data-rn-product-form data-rn-product-preview>
        @csrf
        <input type="hidden" name="profileId" value="{{ $profile->id ?? '' }}">

        <div class="rn-d-form-main">
            <section class="card rn-d-form-section" aria-labelledby="rn-p-basic">
                <header><h2 id="rn-p-basic">{{ __('inventory.basic_information_title') }}</h2><p>{{ __('inventory.basic_info_help') }}</p></header>
                <div class="rn-d-fields">
                    @if($businessSelectionAllowed ?? false)
                        @include('partials.business_selector', ['businesses' => $businesses ?? [], 'selectedBusinessId' => $profile->businessId ?? old('businessId'), 'businessSelectionAllowed' => true, 'businessSelectorClass' => 'rn-d-field is-wide'])
                    @else
                        @include('partials.business_selector', ['businesses' => $businesses ?? [], 'selectedBusinessId' => $profile->businessId ?? old('businessId'), 'businessSelectionAllowed' => false])
                    @endif
                    <div class="rn-d-field">
                        <label for="name">{{ __('inventory.product_name_label') }} <span class="rn-d-req">*</span></label>
                        <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $profile->name ?? '') }}" placeholder="{{ __('common.e_g_nokia_1110') }}" maxlength="200" required autofocus data-preview-source="name">
                        @error('name')<span class="rn-d-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="rn-d-field">
                        <label for="barCode">{{ __('inventory.barcode') }}</label>
                        <div class="rn-d-input-action">
                            <input type="text" class="form-control" id="barCode" name="barCode" value="{{ old('barCode', $profile->barCode ?? '') }}" placeholder="{{ __('inventory.barcode_placeholder') }}" maxlength="190">
                            <button type="button" data-rn-barcode-generate="{{ $suggestedBarcode }}">{{ __('inventory.generate') }}</button>
                        </div>
                        @error('barCode')<span class="rn-d-field-error">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="rn-d-fields is-three">
                    @foreach([
                        ['id' => 'categoryList', 'name' => 'category', 'label' => __('inventory.category'), 'list' => $categoryList, 'value' => $categoryId, 'modal' => '#categoryModal', 'add' => __('inventory.create_category'), 'preview' => null],
                        ['id' => 'brand', 'name' => 'brand', 'label' => __('inventory.brand'), 'list' => $brandList, 'value' => $brandId, 'modal' => '#createBrand', 'add' => __('inventory.create_brand'), 'preview' => 'brand'],
                        ['id' => 'unitName', 'name' => 'unitName', 'label' => __('inventory.unit'), 'list' => $productUnitList, 'value' => $unitId, 'modal' => '#productUnitModal', 'add' => __('inventory.create_product_unit'), 'preview' => 'unit'],
                    ] as $select)
                        <div class="rn-d-field">
                            <label for="{{ $select['id'] }}">{{ $select['label'] }}</label>
                            <div class="rn-d-select-add">
                                <select id="{{ $select['id'] }}" name="{{ $select['name'] }}" class="form-control" @if($select['preview']) data-preview-source="{{ $select['preview'] }}" @endif>
                                    <option value="">{{ __('inventory.select') }}</option>
                                    @foreach($select['list'] as $option)
                                        <option value="{{ $option->id }}" @selected((string) $select['value'] === (string) $option->id)>{{ $option->name }}</option>
                                    @endforeach
                                </select>
                                <button type="button" data-toggle="modal" data-target="{{ $select['modal'] }}" aria-label="{{ $select['add'] }}" title="{{ $select['add'] }}"><i class="ri-add-line" aria-hidden="true"></i></button>
                            </div>
                            @error($select['name'])<span class="rn-d-field-error">{{ $message }}</span>@enderror
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="card rn-d-form-section" aria-labelledby="rn-p-stock">
                <header><h2 id="rn-p-stock">{{ __('inventory.stock_and_price') }}</h2><p>{{ __('inventory.stock_and_price_help') }}</p></header>
                <div class="rn-d-facts">
                    <div><span>{{ __('inventory.stock_now') }}</span>@if($facts)<strong>{{ \App\Support\LocalizedNumber::grouped($facts['stock']) }}</strong>@else<small>{{ __('inventory.after_first_purchase') }}</small>@endif</div>
                    <div><span>{{ __('inventory.last_buying_price') }}</span>@if($facts && $facts['buy'] !== null)<strong>@money($facts['buy'])</strong>@else<small>{{ __('inventory.after_first_purchase') }}</small>@endif</div>
                    <div><span>{{ __('inventory.selling_price') }}</span>@if($facts && $facts['sell'] !== null)<strong>@money($facts['sell'])</strong>@else<small>{{ __('inventory.after_first_purchase') }}</small>@endif</div>
                </div>
                <div class="rn-d-fields">
                    <div class="rn-d-field">
                        <label for="quantity">{{ __('inventory.low_stock_alert_at') }}</label>
                        <input type="number" class="form-control" id="quantity" name="quantity" value="{{ old('quantity', $profile->quantity ?? '') }}" min="0" step="1" placeholder="0" inputmode="numeric">
                        <small class="rn-d-field-help">{{ __('inventory.low_stock_alert_help') }}</small>
                        @error('quantity')<span class="rn-d-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="rn-d-field rn-d-field-note">
                        <i class="ri-information-line" aria-hidden="true"></i>
                        <p>{{ $isEditing ? __('inventory.stock_note_edit') : __('inventory.stock_note_new') }}</p>
                    </div>
                </div>
            </section>

            <section class="card rn-d-form-section" aria-labelledby="rn-p-details">
                <header><h2 id="rn-p-details">{{ __('inventory.description_title') }}</h2><p>{{ __('inventory.details_help') }}</p></header>
                <textarea class="form-control" id="details" name="details" rows="4" maxlength="1000" placeholder="{{ __('common.optional_notes_about_the_product') }}" aria-labelledby="rn-p-details">{{ old('details', $profile->details ?? '') }}</textarea>
                @error('details')<span class="rn-d-field-error">{{ $message }}</span>@enderror
            </section>
        </div>

        <aside class="rn-d-form-side">
            <section class="card rn-d-form-section" aria-labelledby="rn-p-image">
                <header><h2 id="rn-p-image">{{ __('inventory.product_image') }}</h2><p>{{ __('inventory.product_image_help') }}</p></header>
                <label class="rn-d-dropzone {{ $imagePreview ? 'has-image' : '' }}" for="productImageDesktop" data-rn-dropzone>
                    <img src="{{ $imagePreview ?: '' }}" alt="" data-rn-dropzone-img @unless($imagePreview) hidden @endunless>
                    <span class="rn-d-dropzone-empty" @if($imagePreview) hidden @endif><i class="ri-image-add-line" aria-hidden="true"></i><strong>{{ __('inventory.drop_image') }}</strong><small>{{ __('inventory.square_images') }}</small></span>
                    <input type="file" id="productImageDesktop" name="image" accept="image/jpeg,image/png,image/webp" class="sr-only">
                </label>
                @if($profile?->image)
                    <label class="rn-d-check"><input type="checkbox" name="remove_image" value="1"> {{ __('mobile.remove_image') }}</label>
                @endif
                @error('image')<span class="rn-d-field-error">{{ $message }}</span>@enderror
            </section>

            <section class="card rn-d-form-section" aria-labelledby="rn-p-preview">
                <header><h2 id="rn-p-preview">{{ __('inventory.preview') }}</h2><p>{{ __('inventory.preview_help') }}</p></header>
                <div class="rn-d-product-preview">
                    <div class="rn-d-product-preview-media">
                        <span class="rn-d-status {{ $facts && $facts['stock'] > 0 ? 'is-paid' : 'is-part' }}">{{ $facts ? __('inventory.in_stock_count', ['count' => \App\Support\LocalizedNumber::grouped($facts['stock'])]) : __('inventory.stock_after_purchase') }}</span>
                        <img src="{{ $imagePreview ?: '' }}" alt="" data-preview-img @unless($imagePreview) hidden @endunless>
                        <i class="ri-archive-line" aria-hidden="true" data-preview-icon @if($imagePreview) hidden @endif></i>
                    </div>
                    <div class="rn-d-product-preview-body">
                        <strong data-preview="name" data-empty="{{ __('inventory.product_name_label') }}">{{ old('name', $profile->name ?? '') ?: __('inventory.product_name_label') }}</strong>
                        <small><span data-preview="brand"></span><span data-preview="unit"></span></small>
                        <div><b>@if($facts && $facts['sell'] !== null)@money($facts['sell'])@else{{ __('inventory.price_from_purchase') }}@endif</b><span class="rn-d-preview-sell">{{ __('inventory.sell') }}</span></div>
                    </div>
                </div>
            </section>

            <section class="card rn-d-form-section rn-d-next-steps" aria-labelledby="rn-p-next">
                <header><h2 id="rn-p-next">{{ __('inventory.next_steps') }}</h2></header>
                @if($isEditing)
                    <a class="rn-d-side-action" href="{{ route('addPurchase') }}"><i class="ri-shopping-bag-3-line" aria-hidden="true"></i>{{ __('inventory.add_stock_purchase') }}</a>
                    <a class="rn-d-side-action" href="{{ route('barcode.generate', ['id' => $profile->id]) }}"><i class="ri-barcode-line" aria-hidden="true"></i>{{ __('inventory.print_barcode') }}</a>
                    <a class="rn-d-side-action" href="{{ $catalogueUrl }}"><i class="ri-archive-line" aria-hidden="true"></i>{{ __('inventory.view_catalogue') }}</a>
                @else
                    <ol class="rn-d-steps">
                        <li class="is-current"><b>1</b>{{ __('inventory.step_save') }}</li>
                        <li><b>2</b>{{ __('inventory.step_purchase') }}</li>
                        <li><b>3</b>{{ __('inventory.step_sell') }}</li>
                    </ol>
                @endif
            </section>
        </aside>
    </form>
</div>
@endmobile

<!-- brand modal -->
<div class="modal fade rn-m-bottom-sheet-modal" id="createBrand" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="createBrand" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fs-5">{{ __('inventory.create_brand') }}</h6>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('inventory.close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <form action="{{ route('createBrand') }}" method="GET" id="brandForm" data-ajax="true" data-target="#brand" data-modal-id="createBrand" data-rn-created-label="{{ __('inventory.brand_added') }}">
                    <div class="mb-3">
                        <label for="brandName" class="form-label">{{ __('inventory.brand_name') }} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="brandName" name="name" placeholder="{{ __('common.enter_brand_name') }}" required />
                    </div>
                    <button type="submit" class="btn btn-primary" id="saveBrand">{{ __('inventory.save') }}</button>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">{{ __('inventory.close') }}</button>
            </div>
        </div>
    </div>
</div>

<!-- category modal -->
<div class="modal fade rn-m-bottom-sheet-modal" id="categoryModal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="categoryModal" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fs-5">{{ __('inventory.create_category') }}</h6>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('inventory.close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <form action="{{ route('createCategory') }}" method="GET" id="categoryForm" data-ajax="true" data-target="#categoryList" data-modal-id="categoryModal" data-rn-created-label="{{ __('inventory.category_added') }}">
                    <div class="mb-3">
                        <label for="categoryName" class="form-label">{{ __('inventory.category_name') }} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="categoryName" name="name" placeholder="{{ __('common.enter_category_name') }}" required />
                    </div>
                    <button type="submit" class="btn btn-primary" id="add-category">{{ __('inventory.save') }}</button>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">{{ __('inventory.close') }}</button>
            </div>
        </div>
    </div>
</div>

<!-- product unit modal -->
<div class="modal fade rn-m-bottom-sheet-modal" id="productUnitModal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="productUnitModal" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fs-5">{{ __('inventory.create_product_unit') }}</h6>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('inventory.close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <form action="{{ route('createProductUnit') }}" method="GET" id="productUnitForm" data-ajax="true" data-target="#unitName" data-modal-id="productUnitModal" data-rn-created-label="{{ __('inventory.unit_added') }}">
                    <div class="mb-3">
                        <label for="productUnitName" class="form-label">{{ __('inventory.unit_name') }} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="productUnitName" name="name" placeholder="{{ __('common.enter_product_unit_name') }}" required />
                    </div>
                    <button type="submit" class="btn btn-primary" id="add-productUnit">{{ __('inventory.save') }}</button>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">{{ __('inventory.close') }}</button>
            </div>
        </div>
    </div>
</div>

@endsection

@section('scripts')
    @parent
    @include('customScript')
    <script>
    // Legacy click handlers removed. Forms are submitted via data-ajax handler in `customScript`.
    (function () {
        var form = document.querySelector('[data-rn-product-form]');
        if (!form) return;
        form.addEventListener('submit', function () {
            if (form.dataset.submitting === 'true') return;
            form.dataset.submitting = 'true';
            var submit = form.querySelector('[type="submit"]');
            if (submit) { submit.disabled = true; submit.setAttribute('aria-busy', 'true'); }
        });
    })();
    (function () {
        var form = document.querySelector('[data-rn-product-preview]');
        if (!form) return;
        var generate = form.querySelector('[data-rn-barcode-generate]');
        if (generate) generate.addEventListener('click', function () {
            var input = document.getElementById('barCode');
            if (input && !input.value) input.value = generate.getAttribute('data-rn-barcode-generate');
            if (input) input.focus();
        });
        var label = function (el) { return el.tagName === 'SELECT' ? (el.value ? el.options[el.selectedIndex].text : '') : el.value.trim(); };
        var sync = function () {
            form.querySelectorAll('[data-preview-source]').forEach(function (el) {
                var key = el.getAttribute('data-preview-source');
                var out = form.querySelector('[data-preview="' + key + '"]');
                if (!out) return;
                var value = label(el);
                out.textContent = value || out.getAttribute('data-empty') || '';
                out.classList.toggle('is-empty', !value);
            });
        };
        form.addEventListener('input', sync);
        form.addEventListener('change', sync);
        sync();
        var file = document.getElementById('productImageDesktop');
        if (file) file.addEventListener('change', function () {
            var f = file.files && file.files[0];
            if (!f) return;
            var url = URL.createObjectURL(f);
            form.querySelectorAll('[data-rn-dropzone-img],[data-preview-img]').forEach(function (img) { img.src = url; img.hidden = false; });
            form.querySelectorAll('.rn-d-dropzone-empty,[data-preview-icon]').forEach(function (el) { el.hidden = true; });
            form.querySelector('[data-rn-dropzone]').classList.add('has-image');
        });
    })();
    </script>
@endsection

