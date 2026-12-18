@extends('include')
@section('backTitle'){{ app(\App\Support\MobileView::class)->isMobile() ? (request()->boolean('new') ? __('mobile.new_supplier') : __('mobile.summary_suppliers')) : __('common.heading_addsupplier') }}@endsection
@section('container')
{{-- UI-2: the mobile version is cards (App\Services\MobileLists); the desktop markup below is unchanged. --}}
@mobile
@if(isset($profile) || request()->boolean('new'))
@include('mobile.contacts.form', ['type' => 'suppliers', 'profile' => $profile ?? null, 'businesses' => $businesses ?? null])
@else
@include('mobile.lists.page', ['list' => app(\App\Services\MobileLists\SuppliersList::class)])
@if(isset($trashedList) && count($trashedList) > 0)
<section class="rn-m-list-section rn-m-restored-list">
    <h2>{{ __('suppliers.deleted_suppliers') }}</h2>
    <ul class="rn-m-cards" role="list">
        @foreach($trashedList as $deletedSupplier)
            <x-m.list-card :card="['id' => $deletedSupplier->id, 'url' => null, 'avatar' => mb_substr($deletedSupplier->name, 0, 1), 'title' => $deletedSupplier->name, 'subtitle' => null, 'amount' => '', 'meta' => array_values(array_filter([$deletedSupplier->mobile ?: null, $deletedSupplier->deleted_at ? \App\Support\MobileDateTime::date($deletedSupplier->deleted_at) : null])), 'badge' => ['label' => __('suppliers.deleted_at'), 'tone' => 'muted'], 'actions' => [['type' => 'link', 'label' => __('suppliers.restore'), 'url' => route('restoreSupplier', ['id' => $deletedSupplier->id]), 'icon' => 'ri-refresh-line']]]" />
        @endforeach
    </ul>
</section>
@endif
@endif
@else
@php $canDeleteAllData = auth('admin')->user()?->canDeleteAllRelatedData() ?? false; @endphp

<div class="col-12">
    @include('sweetalert::alert')
</div>
<div class="row">
    <div class="col-sm-12">
        <div class="row">
            @php
                if (isset($profile)) {
                    $name           = $profile->name;
                    $openingBalance = $profile->openingBalance;
                    $mail           = $profile->mail;
                    $mobile         = $profile->mobile;
                    $country        = $profile->country;
                    $state          = $profile->state;
                    $city           = $profile->city;
                    $area           = $profile->area;
                    $profileId      = $profile->id;
                } else {
                    $name           = '';
                    $openingBalance = '';
                    $mail           = '';
                    $mobile         = '';
                    $country        = '';
                    $state          = '';
                    $city           = '';
                    $area           = '';
                    $profileId      = '';
                }
            @endphp
        </div>
        @php
            $supplierCount = is_countable($listItem ?? null) ? count($listItem) : 0;
            $formOpen = isset($profile) || $errors->any() || old('fullName') !== null;
        @endphp
        @if(isset($profile))
            <x-d.page-header :title="__('suppliers.update_supplier')" :subtitle="$profile->name" :back="route('addSupplier')" :back-label="__('suppliers.suppliers_title')" />
        @else
            <x-d.page-header :title="__('suppliers.suppliers_title')" :subtitle="__('suppliers.list_subtitle', ['count' => \App\Support\LocalizedNumber::count($directory['summary']['people'] ?? $supplierCount), 'owed' => \App\Support\LocalizedNumber::count($directory['summary']['owed'] ?? 0)])">
                <x-slot:actions>
                    <button type="button" class="btn btn-primary rn-d-add-toggle" data-rn-toggle-panel="rn-supplier-form-panel" aria-expanded="{{ $formOpen ? 'true' : 'false' }}" aria-controls="rn-supplier-form-panel"><i class="ri-user-add-line" aria-hidden="true"></i>{{ __('suppliers.add_supplier') }}</button>
                </x-slot:actions>
            </x-d.page-header>
        @endif
        <div class="card rn-d-form-panel" id="rn-supplier-form-panel" @unless($formOpen) hidden @endunless>
            <div class="card-header d-flex justify-content-between">
                <div class="header-title">
                    <h4 class="card-title">{{ isset($profile) ? __('suppliers.supplier_details') : __('suppliers.new_supplier_details') }}</h4>
                </div>
                @unless(isset($profile))
                    <button type="button" class="rn-d-panel-close" data-rn-toggle-panel="rn-supplier-form-panel" aria-label="{{ __('suppliers.close') }}"><i class="ri-close-line" aria-hidden="true"></i></button>
                @endunless
            </div>
            <div class="card-body">
                <form action="{{route('saveSupplier')}}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="row">
                        @include('partials.business_selector', ['businessSelectionAllowed'=>app(\App\Services\PurchaseWorkflow::class)->platform(), 'businesses' => $businesses ?? [] , 'selectedBusinessId' => $profile->businessId ?? null])
                        <div class="col-md-4">@include('partials.business-image-field', ['imageRecord' => $profile ?? null, 'imageType' => 'suppliers', 'imageFieldId' => 'supplierImageDesktop'])</div>
                        <input type="hidden" name="profileId" value="{{ $profileId }}">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>{{ __('common.name') }} *</label>
                                <input type="text" class="form-control" placeholder="{{ __('common.enter_name') }}"  id="fullName" name="fullName"  value="{{$name}}" required />
                                <div class="help-block with-errors"></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="openingBalance" class="form-label">{{ __('suppliers.opening_balance') }}
                                    <span class="ml-1" data-toggle="tooltip" data-bs-toggle="tooltip" title="{{ __('common.positive_customer_owes_you_receivable_negative_you_owe_customer_payable') }}">
                                        <i class="ri-information-line"></i>
                                    </span>
                                </label>
                                <input type="number" step="1" class="form-control" placeholder="{{ __('common.enter_opening_balance') }}" id="openingBalance" name="openingBalance" value="{{$openingBalance}}" />
                                <small class="text-muted">{{ __('suppliers.opening_balance_help') }}</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>{{ __('suppliers.email') }}</label>
                                @error('mail')<div class="text-danger">{{ $message }}</div>@enderror
                                <input type="email" class="form-control" placeholder="{{ __('common.enter_email') }}" id="mail" name="mail" value="{{old('mail',$mail)}}" />
                                <div class="help-block with-errors"></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>{{ __('suppliers.phone_number') }}</label>
                                <input type="text" class="form-control" placeholder="{{ __('common.enter_phone_number') }}" id="mobile" name="mobile" value="{{$mobile}}" />
                                <div class="help-block with-errors"></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="inputState" class="form-label">{{ __('suppliers.country') }}</label>
                                <input type="text" class="form-control" placeholder="{{ __('common.enter_the_country') }}" id="country" name="country" value="{{$country}}" />
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="inputState" class="form-label">{{ __('suppliers.state') }}</label>
                                <input type="text" class="form-control" placeholder="{{ __('common.enter_the_state') }}" id="state" name="state" value="{{$state}}" />
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="inputState" class="form-label">{{ __('suppliers.city') }}</label>
                                <input type="text" class="form-control" placeholder="{{ __('common.enter_the_city') }}" id="city" name="city" value="{{$city}}" />
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="inputState" class="form-label">{{ __('suppliers.area') }}</label>
                                <input type="text" class="form-control" placeholder="{{ __('common.enter_the_area') }}" id="area" name="area" value="{{$area}}" />
                            </div>
                        </div>
                    </div>
                    <div class="rn-d-form-actions">
                        <button type="submit" class="btn btn-primary">{{ isset($profile) ? __('suppliers.update_supplier') : __('suppliers.save_supplier') }}</button>
                        @if(isset($profile))
                            <a href="{{ route('addSupplier') }}" class="btn btn-secondary">{{ __('suppliers.cancel') }}</a>
                        @else
                            <button type="reset" class="btn btn-secondary">{{ __('suppliers.reset') }}</button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@if(!isset($profile))
@php
    $dir = $directory ?? null;
    $rows = $dir['rows'] ?? collect();
    $filters = $dir['filters'] ?? ['q' => '', 'status' => 'all', 'sort' => 'due'];
    $sum = $dir['summary'] ?? ['people' => 0, 'payable' => 0, 'owed' => 0, 'overdue_amount' => 0, 'overdue_people' => 0, 'paid_month' => 0, 'new_month' => 0];
    $overdueDays = $dir['overdueDays'] ?? \App\Services\SupplierDues::OVERDUE_DAYS;
    $n = fn ($value) => \App\Support\LocalizedNumber::count($value);
    $shortDate = fn ($value) => $value ? \App\Support\LocalizedNumber::digits(\Illuminate\Support\Carbon::parse($value)->locale(app()->getLocale())->translatedFormat('d M Y')) : null;
@endphp
<div class="row">
    <div class="col-lg-12">
        <section class="rn-d-tiles" aria-label="{{ __('suppliers.suppliers_title') }}">
            <article class="rn-d-tile rn-tone-red"><span class="rn-d-tile-icon"><i class="ri-hand-coin-line" aria-hidden="true"></i></span><div><span>{{ __('suppliers.tile_payable') }}</span><strong>@money($sum['payable'])</strong><small>{{ trans_choice('suppliers.tile_payable_note', $sum['owed'], ['count' => $n($sum['owed'])]) }}</small></div></article>
            <article class="rn-d-tile rn-tone-gold"><span class="rn-d-tile-icon"><i class="ri-time-line" aria-hidden="true"></i></span><div><span>{{ __('suppliers.tile_overdue', ['days' => $n($overdueDays)]) }}</span><strong>@money($sum['overdue_amount'])</strong><small>{{ trans_choice('suppliers.tile_overdue_note', $sum['overdue_people'], ['count' => $n($sum['overdue_people'])]) }}</small></div></article>
            <article class="rn-d-tile rn-tone-teal"><span class="rn-d-tile-icon"><i class="ri-money-dollar-box-line" aria-hidden="true"></i></span><div><span>{{ __('suppliers.tile_paid') }}</span><strong>@money($sum['paid_month'])</strong><small>{{ __('suppliers.tile_paid_note') }}</small></div></article>
            <article class="rn-d-tile rn-tone-blue"><span class="rn-d-tile-icon"><i class="ri-user-add-line" aria-hidden="true"></i></span><div><span>{{ __('suppliers.tile_new') }}</span><strong>{{ $n($sum['new_month']) }}</strong><small>{{ __('suppliers.tile_new_note', ['count' => $n($sum['people'])]) }}</small></div></article>
        </section>

        <div class="card rn-d-list-card rn-d-directory">
            <div class="card-body">
        <form class="rn-d-list-toolbar" method="GET" action="{{ route('addSupplier') }}" role="search">
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
            <label class="rn-d-search-field">
                <i class="ri-search-line" aria-hidden="true"></i>
                <span class="sr-only">{{ __('suppliers.search_placeholder') }}</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('suppliers.search_placeholder') }}" autocomplete="off">
            </label>
            <nav class="rn-d-seg" aria-label="{{ __('suppliers.col_status') }}">
                @foreach(['all', 'with_due', 'overdue', 'settled'] as $statusKey)
                    <a href="{{ route('addSupplier', array_filter(['q' => $filters['q'] ?: null, 'sort' => $filters['sort'] !== 'due' ? $filters['sort'] : null, 'status' => $statusKey !== 'all' ? $statusKey : null])) }}" @class(['is-active' => $filters['status'] === $statusKey]) @if($filters['status'] === $statusKey) aria-current="page" @endif>{{ __('suppliers.filter_'.$statusKey) }} <b>{{ $n($dir['counts'][$statusKey] ?? 0) }}</b></a>
                @endforeach
            </nav>
            <div class="rn-d-list-toolbar-end">
                <label class="rn-d-sort"><span>{{ __('suppliers.sort_label') }}</span>
                    <select name="sort" class="form-control form-control-sm" onchange="this.form.submit()">
                        @foreach(['due', 'name', 'recent', 'purchases'] as $sortKey)
                            <option value="{{ $sortKey }}" @selected($filters['sort'] === $sortKey)>{{ __('suppliers.sort_'.$sortKey) }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="sr-only">{{ __('suppliers.search_button') }}</button>
            </div>
        </form>
        <div class="table-responsive rounded">
            @include('partials.bulk-actions', [
                'deleteRoute' => 'suppliers.bulkDelete',
                'entity' => 'Suppliers',
                'deleteChoice' => true,
                'fullDeleteAllowed' => $canDeleteAllData,
                'fullDeleteWarning' => __('suppliers.delete_profile_and_all_related_transaction_data'),
                'fullDeleteConfirm' => __('suppliers.delete_all_data_confirm'),
            ])
            <table class="table mb-0 rn-table-pro rn-d-directory-table" id="supplier-table">
                <thead>
                    <tr>
                        <th class="rn-col-compact">
                            <div class="checkbox d-inline-block">
                                <input type="checkbox" class="checkbox-input" id="selectAllSuppliers" aria-label="{{ __('suppliers.delete_selected') }}">
                                <label for="selectAllSuppliers" class="mb-0"></label>
                            </div>
                        </th>
                        <th class="text-left">{{ __('suppliers.col_supplier') }}</th>
                        <th class="text-right">{{ __('suppliers.col_due_now') }}</th>
                        <th class="text-left">{{ __('suppliers.col_last_purchase') }}</th>
                        <th class="text-right d-none d-lg-table-cell">{{ __('suppliers.col_total_purchases') }}</th>
                        <th class="text-left">{{ __('suppliers.col_status') }}</th>
                        <th class="rn-col-compact text-right">{{ __('suppliers.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($rows as $supplierList)
                    @php
                        $rowDue = round((float) $supplierList->amount_due, 2);
                        $ageDays = $supplierList->oldest_unpaid_at ? (int) \Illuminate\Support\Carbon::parse($supplierList->oldest_unpaid_at)->diffInDays(now()) : 0;
                        $isOverdue = $rowDue > 0.004 && $ageDays > $overdueDays;
                        $ledgerUrl = route('contact.ledger', ['type' => 'supplier', 'id' => $supplierList->id]);
                    @endphp
                    <tr>
                        <td class="rn-col-compact">
                            <div class="checkbox d-inline-block">
                                <input type="checkbox" class="checkbox-input bulk-select" value="{{ $supplierList->id }}" aria-label="{{ $supplierList->name }}">
                                <label class="mb-0"></label>
                            </div>
                        </td>
                        <td class="text-left">
                            <a class="rn-d-person" href="{{ $ledgerUrl }}">
                                @if($supplierList->image_thumbnail_url)<img src="{{ $supplierList->image_thumbnail_url }}" alt="" class="rn-d-person-avatar" loading="lazy">@else<span class="rn-d-person-avatar" aria-hidden="true">{{ \App\Support\AvatarInitial::fromName($supplierList->name) ?? '?' }}</span>@endif
                                <span class="rn-d-person-text"><strong>{{ $supplierList->name }}</strong><small>{{ $supplierList->mobile ?: ($supplierList->area ?: __('suppliers.no_mobile')) }}</small></span>
                            </a>
                        </td>
                        <td class="text-right rn-d-num">
                            @if($rowDue > 0.004)<strong class="rn-d-amount is-negative">@money($rowDue)</strong>@elseif($rowDue < -0.004)<span class="rn-d-amount is-positive">@money(abs($rowDue))</span>@else<span class="text-muted">—</span>@endif
                        </td>
                        <td class="text-left">
                            @if($supplierList->last_purchase_at)<span class="rn-d-two-line"><span>{{ $shortDate($supplierList->last_purchase_at) }}</span><small>@money($supplierList->last_purchase_amount)</small></span>@else<span class="text-muted">{{ __('suppliers.no_purchases') }}</span>@endif
                        </td>
                        <td class="text-right rn-d-num d-none d-lg-table-cell">@if((float) $supplierList->total_purchases > 0)@money($supplierList->total_purchases)@else<span class="text-muted">—</span>@endif</td>
                        <td class="text-left">
                            @if($isOverdue)<span class="rn-d-status is-due">{{ __('suppliers.overdue_days', ['days' => $n($ageDays)]) }}</span>
                            @elseif($rowDue > 0.004)<span class="rn-d-status is-part">{{ __('suppliers.status_due') }}</span>
                            @else<span class="rn-d-status is-paid">{{ __('suppliers.status_settled') }}</span>@endif
                        </td>
                        <td class="rn-col-compact">
                            <div class="rn-d-row-actions">
                                @if($rowDue > 0.004)
                                    <button type="button" class="rn-d-row-cta is-collect" data-rn-receive-payment data-url="{{ route('suppliers.payment.store', ['id' => $supplierList->id]) }}" data-name="{{ $supplierList->name }}" data-due="{{ $rowDue }}" data-due-label="{{ \App\Support\Currency::format($rowDue) }}"><i class="ri-hand-coin-line" aria-hidden="true"></i>{{ __('suppliers.pay') }}</button>
                                @else
                                    <a class="rn-d-row-cta" href="{{ $ledgerUrl }}"><i class="ri-file-list-3-line" aria-hidden="true"></i>{{ __('suppliers.ledger_button') }}</a>
                                @endif
                                @if($supplierList->mobile)
                                    <a class="rn-d-row-action" href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $supplierList->mobile) }}" aria-label="{{ __('suppliers.call') }}" title="{{ __('suppliers.call') }}"><i class="ri-phone-line" aria-hidden="true"></i></a>
                                @else
                                    <span class="rn-d-row-action is-disabled" role="img" aria-label="{{ __('suppliers.no_mobile') }}" title="{{ __('suppliers.no_mobile') }}"><i class="ri-phone-line" aria-hidden="true"></i></span>
                                @endif
                                <details class="rn-d-row-menu">
                                    <summary class="rn-d-row-action" aria-label="{{ __('suppliers.more_actions') }}" title="{{ __('suppliers.more_actions') }}"><i class="ri-more-2-fill" aria-hidden="true"></i></summary>
                                    <div class="rn-d-row-menu-list">
                                        <a href="{{ $ledgerUrl }}"><i class="ri-eye-line" aria-hidden="true"></i>{{ __('suppliers.view') }}</a>
                                        <a href="{{ route('editSupplier', ['id' => $supplierList->id]) }}"><i class="ri-pencil-line" aria-hidden="true"></i>{{ __('suppliers.edit') }}</a>
                                        <button type="button" class="is-danger" data-delete-id="{{ $supplierList->id }}" data-delete-name="{{ $supplierList->name }}" onclick="showDeleteModal(this, '{{ route('delSupplier', ['id' => $supplierList->id]) }}')"><i class="ri-delete-bin-line" aria-hidden="true"></i>{{ __('suppliers.delete') }}</button>
                                    </div>
                                </details>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="rn-d-empty">{{ __('suppliers.empty_list') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if(method_exists($rows, 'hasPages') && $rows->hasPages())
            <div class="rn-d-pager">{{ $rows->onEachSide(1)->links('pagination::bootstrap-4') }}</div>
        @endif
            <form id="bulkDeleteForm" method="POST" action="{{ route('suppliers.bulkDelete') }}">
                @csrf
            </form>
            </div>
        </div>
    </div>
    @if(!empty($trashedList) && count($trashedList)>0)
    <div class="col-lg-12 mt-4">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title">{{ __('suppliers.deleted_suppliers') }}</h5>
            </div>
            <div class="table-responsive rounded mb-3">
                <table class="data-tables table mb-0 tbl-server-info rn-table-pro">
                    <thead class="bg-white text-uppercase">
                        <tr class="ligth ligth-data">
                            <th>{{ __('suppliers.supplier_name') }}</th>
                            <th>{{ __('suppliers.mobile') }}</th>
                            <th>{{ __('suppliers.deleted_at') }}</th>
                            <th>{{ __('suppliers.action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($trashedList as $t)
                        <tr>
                            <td>{{$t->name}}</td>
                            <td>{{$t->mobile}}</td>
                            <td>{{$t->deleted_at}}</td>
                            <td>
                                <a class="badge bg-info" href="{{route('restoreSupplier',['id'=>$t->id])}}">{{ __('suppliers.restore') }}</a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

</div>
@endif
<!-- Page end  -->

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteModalLabel">{{ __('suppliers.delete_supplier') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('suppliers.close') }}">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p id="deleteMessage"></p>
                <div class="alert alert-info mt-3">
                    <strong>{{ __('suppliers.choose_delete_type') }}:</strong>
                    <ul class="mb-0 mt-2">
                        <li><strong>{{ __('suppliers.profile_only') }}:</strong> {{ __('suppliers.delete_only_the_supplier_profile_data') }}</li>
                        @if($canDeleteAllData)
                        <li class="text-danger"><strong>{{ __('suppliers.delete_all_data') }}:</strong> {{ __('suppliers.delete_profile_and_all_related_transaction_data') }}</li>
                        @endif
                    </ul>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('suppliers.cancel') }}</button>
                <button type="button" class="btn btn-warning" onclick="submitDelete('profileOnly')">{{ __('suppliers.delete_profile_only') }}</button>
                @if($canDeleteAllData)
                <button type="button" class="btn btn-danger" data-full-delete onclick="submitDelete('fullDelete')">{{ __('suppliers.delete_all_data') }}</button>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Hidden Form for Delete -->
<form id="deleteForm" method="POST" style="display:none;">
    @csrf
    @method('DELETE')
    <input type="hidden" id="deleteType" name="deleteType" value="profileOnly">
</form>

<script>
    let currentDeleteUrl = '';

    function showDeleteModal(button, deleteUrl) {
        currentDeleteUrl = deleteUrl;
        const supplierName = button.getAttribute('data-delete-name');
        document.getElementById('deleteMessage').innerHTML =
            `Are you sure you want to delete the supplier: <strong>${supplierName}</strong>?`;

        // Show the modal
        $('#deleteModal').modal('show');
    }

    function submitDelete(deleteType) {
        if (!currentDeleteUrl) return;
        // Deleting all data is permanent, including the history of cancelled sales.
        if (deleteType === 'fullDelete' && !window.confirm(@json(__('suppliers.delete_all_data_confirm')))) return;

        // Set the delete type
        document.getElementById('deleteType').value = deleteType;

        // Set form action and submit
        document.getElementById('deleteForm').action = currentDeleteUrl;
        document.getElementById('deleteForm').submit();

        // Hide modal
        $('#deleteModal').modal('hide');
    }
</script>

@endmobile
@endsection
@desktop
@include('partials.bulk-actions-script')
@unless(isset($profile))
    @include('customer&supplier.partials.receive-payment-dialog', ['mode' => 'supplier'])
@endunless
@enddesktop
