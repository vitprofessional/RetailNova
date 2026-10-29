@php use Carbon\Carbon; @endphp
@extends('include')
@section('backTitle') {{ __('navigation.sales_history') }} @endsection
@section('container')
{{-- UI-2: the mobile version is cards (App\Services\MobileLists); the desktop markup below is unchanged. --}}
@mobile
@include('mobile.lists.page', ['list' => app(\App\Services\MobileLists\SalesList::class)])
@if(!empty($canCancelSales))
@include('partials.sale-cancel-script')
@endif
@else
<style>
    .rn-sales-history { min-width: 0; color: var(--rn-text); }
    .rn-sales-history * { box-sizing: border-box; }
    .rn-sales-history-header { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; margin: 8px 0 22px; }
    .rn-sales-history-breadcrumb { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; color: var(--rn-secondary); font-size: 13px; }
    .rn-sales-history-breadcrumb a { color: var(--rn-teal); text-decoration: none; }
    .rn-sales-history-title { display: flex; align-items: center; gap: 12px; margin: 0; color: var(--rn-ink); font-size: 26px; font-weight: 750; line-height: 1.25; }
    .rn-sales-history-title-icon { display: inline-flex; flex: 0 0 42px; align-items: center; justify-content: center; width: 42px; height: 42px; border-radius: 11px; color: var(--rn-teal); background: var(--rn-teal-tint); font-size: 23px; }
    .rn-sales-history-description { margin: 6px 0 0 54px; color: var(--rn-secondary); font-size: 14px; }
    .rn-sales-history-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 12px; }
    .rn-sales-history-actions .btn { display: inline-flex; min-height: 42px; align-items: center; justify-content: center; gap: 8px; padding: 9px 16px; border-radius: 8px; font-weight: 600; white-space: nowrap; }
    .rn-sales-history-actions .btn-primary { border-color: var(--rn-teal); background: var(--rn-teal); box-shadow: 0 4px 10px none; }
    .rn-sales-history-export { border-color: var(--rn-teal); color: var(--rn-teal); background: #fff; }
    .rn-sales-history-export:hover, .rn-sales-history-export:focus { border-color: var(--rn-teal); color: var(--rn-ink); background: var(--rn-teal-tint); }
    .rn-sales-history-card { min-width: 0; margin-bottom: 18px; padding: 20px; border: 1px solid var(--rn-line); border-radius: 13px; background: #fff; box-shadow: 0 5px 18px 0 2px 10px rgb(14 59 58 / 4%); }
    .rn-sales-history-filters { display: grid; grid-template-columns: minmax(200px, 1.55fr) minmax(140px, 1fr) minmax(140px, 1fr) minmax(225px, 1.55fr) auto; align-items: end; gap: 14px; }
    .rn-sales-history-field { min-width: 0; }
    .rn-sales-history-field label, .rn-sales-history-date-label { display: block; margin: 0 0 7px; color: var(--rn-text); font-size: 12px; font-weight: 700; line-height: 1.35; }
    .rn-sales-history .form-control { width: 100%; min-width: 0; height: 42px; min-height: 42px; padding: 8px 11px; border: 1px solid var(--rn-line); border-radius: 8px; color: var(--rn-text); font-size: 13px; }
    .rn-sales-history-filters .form-control { height: 44px; min-height: 44px; padding: 8px 12px !important; line-height: 1.35; }
    .rn-sales-history .form-control:focus { border-color: var(--rn-teal); box-shadow: 0 0 0 3px rgb(20 115 111 / 12%); }
    .rn-sales-history-search-wrap { position: relative; }
    .rn-sales-history-search-wrap > i { position: absolute; top: 50%; left: 14px; z-index: 1; width: 16px; color: var(--rn-secondary); pointer-events: none; text-align: center; transform: translateY(-50%); }
    .rn-sales-history-search-wrap .form-control { padding-left: 42px !important; padding-right: 12px !important; }
    .rn-sales-history-date-range { display: grid; grid-template-columns: minmax(0,1fr) auto minmax(0,1fr); align-items: center; gap: 8px; }
    .rn-sales-history-date-range .form-control { padding-inline: 8px; }
    .rn-sales-history-date-separator { color: var(--rn-secondary); font-size: 12px; white-space: nowrap; }
    .rn-sales-history-filter-actions { display: flex; align-items: end; gap: 8px; }
    .rn-sales-history-filter-actions .btn { display: inline-flex; min-width: 88px; height: 44px; min-height: 44px; align-items: center; justify-content: center; gap: 7px; padding: 8px 13px; border-radius: 8px; font-size: 13px; font-weight: 600; white-space: nowrap; }
    .rn-sales-history-filter-actions .btn-primary { border-color: var(--rn-teal); background: var(--rn-teal); }
    .rn-sales-history-reset { border: 1px solid var(--rn-line); color: var(--rn-secondary); background: #fff; }
    .rn-sales-history-reset:hover, .rn-sales-history-reset:focus { border-color: var(--rn-teal); color: var(--rn-ink); background: var(--rn-paper); }
    .rn-sales-history-table-card { padding: 18px 16px 14px; }
    .rn-sales-history-table-card .rn-sales-history-bulk { margin: 0 0 12px; }
    .rn-sales-history-table-card .bulk-actions { display: flex; flex-wrap: wrap; }
    .rn-sales-history-table-card .rn-dt-toolbar { display: flex; min-width: 0; align-items: center; justify-content: flex-start; gap: 12px; margin-bottom: 12px; color: var(--rn-secondary); font-size: 13px; }
    .rn-sales-history-table-card .dataTables_length { margin: 0; }
    .rn-sales-history-table-card .dataTables_length label { display: inline-flex; align-items: center; gap: 8px; margin: 0; color: var(--rn-text); font-size: 13px; font-weight: 600; }
    .rn-sales-history-table-card .dataTables_length select { width: auto; min-width: 60px; height: 38px; min-height: 38px; margin: 0 3px; padding: 6px 24px 6px 9px; border: 1px solid var(--rn-line); border-radius: 7px; color: var(--rn-text); }
    .rn-sales-history-table-wrap { width: 100%; min-width: 0; overflow-x: auto; border: 1px solid var(--rn-line); border-radius: 9px; -webkit-overflow-scrolling: touch; }
    .rn-sales-history-table-wrap:focus { outline: 3px solid rgb(20 115 111 / 18%); outline-offset: 2px; }
    .rn-sales-history-table { width: 100%; min-width: 1130px; margin: 0 !important; table-layout: fixed; border-collapse: separate; border-spacing: 0; color: var(--rn-text); font-size: 12px; }
    .rn-sales-history-table thead th { position: relative; padding: 12px 22px 12px 10px !important; border: 0 !important; border-bottom: 1px solid var(--rn-line) !important; color: var(--rn-secondary); background: var(--rn-paper); font-size: 11px !important; font-weight: 750; letter-spacing: .02em; line-height: 1.35; text-align: left; vertical-align: middle; white-space: nowrap; }
    .rn-sales-history-table thead th.sorting, .rn-sales-history-table thead th.sorting_asc, .rn-sales-history-table thead th.sorting_desc { background-color: var(--rn-paper); }
    .rn-sales-history-table tbody td { height: 48px; padding: 8px 9px !important; border-top: 1px solid var(--rn-divider) !important; color: var(--rn-text); font-size: 12px; line-height: 1.45; vertical-align: middle; }
    .rn-sales-history-table.dataTable thead th, .rn-sales-history-table.dataTable tbody td { box-sizing: border-box; }
    .rn-sales-history-table th:nth-child(1), .rn-sales-history-table td:nth-child(1) { width: 40px; }
    .rn-sales-history-table th:nth-child(2), .rn-sales-history-table td:nth-child(2) { width: 42px; }
    .rn-sales-history-table th:nth-child(3), .rn-sales-history-table td:nth-child(3) { width: 130px; }
    .rn-sales-history-table th:nth-child(4), .rn-sales-history-table td:nth-child(4) { width: 150px; }
    .rn-sales-history-table th:nth-child(5), .rn-sales-history-table td:nth-child(5) { width: 105px; }
    .rn-sales-history-table th:nth-child(6), .rn-sales-history-table td:nth-child(6),
    .rn-sales-history-table th:nth-child(7), .rn-sales-history-table td:nth-child(7),
    .rn-sales-history-table th:nth-child(8), .rn-sales-history-table td:nth-child(8) { width: 88px; }
    .rn-sales-history-table th:nth-child(9), .rn-sales-history-table td:nth-child(9) { width: 80px; }
    .rn-sales-history-table th:nth-child(10), .rn-sales-history-table td:nth-child(10) { width: 90px; }
    .rn-sales-history-table th:nth-child(11), .rn-sales-history-table td:nth-child(11) { width: 96px; }
    .rn-sales-history-table th:nth-child(12), .rn-sales-history-table td:nth-child(12) { width: 164px; }
    .rn-sales-history-table tbody tr:first-child td { border-top: 0 !important; }
    .rn-sales-history-table tbody tr:nth-child(even) { background: #FAFCFB; }
    .rn-sales-history-table tbody tr:hover { background: var(--rn-teal-tint); }
    .rn-sales-history-table .rn-check-col { width: 40px; min-width: 40px; text-align: center; }
    .rn-sales-history-table .rn-row-number { width: 38px; min-width: 38px; color: var(--rn-secondary); text-align: center; }
    .rn-sales-history-table .rn-invoice-cell { width: 128px; min-width: 0; color: var(--rn-ink); font-size: 11px; font-weight: 650; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .rn-sales-history-table .rn-customer-cell { width: 142px; min-width: 0; }
    .rn-sales-history-table .rn-truncate { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .rn-sales-history-table .rn-salesperson-cell { width: 92px; min-width: 0; }
    .rn-sales-history-table .rn-amount-cell { width: 78px; min-width: 0; text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .rn-sales-history-table .rn-status-cell { width: 82px; min-width: 0; text-align: center; }
    .rn-sales-history-table .rn-status-badge { display: inline-flex; min-width: 72px; min-height: 27px; align-items: center; justify-content: center; padding: 4px 10px; border-radius: 7px; font-size: 12px; font-weight: 700; }
    .rn-sales-history-table .rn-status-paid { color: var(--rn-teal); background: var(--rn-teal-tint); }
    .rn-sales-history-table .rn-status-partial { color: var(--rn-secondary); background: var(--rn-paper); }
    .rn-sales-history-table .rn-status-due { color: var(--rn-khata-red); background: #F9E8E7; }
    .rn-sales-history-table .rn-date-cell { width: 92px; min-width: 0; white-space: nowrap; }
    .rn-sales-history-table .rn-actions-cell { min-width: 0; width: 160px; }
    .rn-sales-history-table .rn-actions { display: flex; align-items: center; justify-content: center; gap: 5px; }
    .rn-sales-history-table .rn-action-btn { display: inline-flex; width: 30px; height: 32px; flex: 0 0 30px; align-items: center; justify-content: center; padding: 0; border: 1px solid var(--rn-line); border-radius: 7px; color: var(--rn-teal); background: #fff; font-size: 15px; text-decoration: none; transition: background-color .15s ease, border-color .15s ease, color .15s ease; }
    .rn-sales-history-table .rn-action-btn:hover, .rn-sales-history-table .rn-action-btn:focus-visible { border-color: var(--rn-teal); color: #fff; background: var(--rn-teal); outline: none; }
    .rn-sales-history-table .rn-action-return { border-color: var(--rn-line); color: var(--rn-teal); }
    .rn-sales-history-table .rn-action-return:hover, .rn-sales-history-table .rn-action-return:focus-visible { border-color: var(--rn-teal); background: var(--rn-teal); }
    .rn-sales-history-table .rn-action-delete { border-color: #F0C8C5; color: var(--rn-khata-red); }
    .rn-sales-history-table .rn-action-delete:hover, .rn-sales-history-table .rn-action-delete:focus-visible { border-color: var(--rn-khata-red); background: var(--rn-khata-red); }
    .rn-sales-history-table-card .rn-dt-footer { display: flex; min-width: 0; align-items: center; justify-content: space-between; gap: 14px; padding-top: 14px; color: var(--rn-secondary); font-size: 13px; }
    .rn-sales-history-table-card .dataTables_info { padding: 0; }
    .rn-sales-history-table-card .dataTables_paginate { display: flex; align-items: center; gap: 4px; padding: 0; }
    .rn-sales-history-table-card .dataTables_paginate .paginate_button { min-width: 36px; min-height: 34px; margin: 0 !important; padding: 7px 10px !important; border: 1px solid var(--rn-line) !important; border-radius: 7px !important; color: var(--rn-secondary) !important; background: #fff !important; line-height: 1.2; }
    .rn-sales-history-table-card .dataTables_paginate .paginate_button.current { border-color: var(--rn-teal) !important; color: #fff !important; background: var(--rn-teal) !important; }
    .rn-sales-history-table-card .dataTables_paginate .paginate_button.disabled { opacity: .5; }
    .rn-sales-history .btn:focus-visible, .rn-sales-history input:focus-visible, .rn-sales-history select:focus-visible { outline: 3px solid rgb(20 115 111 / 18%); outline-offset: 1px; }
    @media (max-width: 1199px) {
        /* The shared shell keeps a desktop content offset on some sub-1300px layouts. */
        body:has(.rn-sales-history) .content-page { width: 100%; margin-left: 0 !important; }
        .rn-sales-history-filters { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        .rn-sales-history-search-field, .rn-sales-history-date-field { grid-column: span 2; }
        .rn-sales-history-filter-actions { grid-column: span 2; }
    }
    @media (max-width: 767px) {
        .rn-sales-history-header { align-items: flex-start; flex-direction: column; gap: 14px; margin-bottom: 16px; }
        .rn-sales-history-description { margin-left: 0; }
        .rn-sales-history-actions { width: 100%; justify-content: flex-start; }
        .rn-sales-history-filters { grid-template-columns: repeat(2,minmax(0,1fr)); gap: 12px; }
        .rn-sales-history-search-field, .rn-sales-history-date-field, .rn-sales-history-filter-actions { grid-column: 1 / -1; }
        .rn-sales-history-card { padding: 16px; }
        .rn-sales-history-table-card { padding: 14px 12px; }
        .rn-sales-history-table-card .rn-dt-footer { align-items: flex-start; flex-direction: column; }
    }
    @media (max-width: 479px) {
        .rn-sales-history-title { font-size: 23px; }
        .rn-sales-history-filters { grid-template-columns: minmax(0,1fr); }
        .rn-sales-history-search-field, .rn-sales-history-date-field, .rn-sales-history-filter-actions { grid-column: 1; }
        .rn-sales-history-filter-actions { display: grid; grid-template-columns: 1fr 1fr; }
        .rn-sales-history-actions .btn { flex: 1 1 auto; }
        .rn-sales-history-date-range { grid-template-columns: minmax(0,1fr); gap: 7px; }
        .rn-sales-history-date-separator { justify-self: center; }
        .rn-sales-history-table-card .rn-dt-toolbar { align-items: flex-start; }
    }
</style>

<main class="rn-sales-history rn-d-sales" aria-labelledby="rn-sales-history-title" data-sales-list data-currency-symbol="{{ \App\Support\Currency::symbol() }}" data-currency-position="{{ \App\Support\Currency::position() }}" data-locale="{{ app()->getLocale() }}">
    @include('sweetalert::alert')
    <header class="rn-sales-history-header">
        <div>
            <h1 id="rn-sales-history-title" class="rn-sales-history-title">{{ __('navigation.sales_history') }}</h1>
            <p class="rn-sales-history-description">{{ __('sales.sales_history_description') }}</p>
        </div>
        <div class="rn-sales-history-actions">
            <button type="button" id="exportCsvBtn" class="btn rn-sales-history-export"><i class="ri-file-excel-2-line" aria-hidden="true"></i>{{ __('desktop.sales_excel') }}</button>
            <a href="{{ route('newsale') }}" class="btn rn-d-sales-new"><i class="ri-add-line" aria-hidden="true"></i>{{ __('sales.new_sale') }}</a>
        </div>
    </header>

    @php
        $salesForDesktop = collect($saleList ?? []);
        $salesToday = $salesForDesktop->filter(fn($sale) => $sale->date && \Carbon\Carbon::parse($sale->date)->isToday());
        $desktopSalesSums = [
            'total' => (float) $salesToday->sum(fn($sale) => (float) ($sale->grandTotal ?? 0)),
            'count' => $salesToday->count(),
            'paid' => (float) $salesToday->sum(fn($sale) => (float) ($sale->paidAmount ?? 0)),
            'due' => (float) $salesToday->sum(fn($sale) => (float) ($sale->curDue ?? $sale->invoiceDue ?? 0)),
            'profit' => (float) $salesToday->sum(fn($sale) => (float) $sale->items->sum('profitTotal')),
        ];
        $salesByDay = $salesForDesktop->groupBy(function ($sale) {
            try { return \Carbon\Carbon::parse($sale->date)->toDateString(); }
            catch (\Throwable) { return 'unknown'; }
        });
        $todayDate = \Carbon\Carbon::today()->toDateString();
        $yesterdayDate = \Carbon\Carbon::yesterday()->toDateString();
    @endphp
    <section class="rn-d-sales-summary" aria-label="{{ __('desktop.sales_summary') }}" data-sales-summary>
            <article><span>{{ __('desktop.sales_today_total') }}</span><strong data-stat="total">{{ \App\Support\LocalizedNumber::money($desktopSalesSums['total']) }}</strong></article>
        <article><span>{{ __('desktop.sales_invoice_count') }}</span><strong data-stat="count">{{ \App\Support\LocalizedNumber::digits($desktopSalesSums['count']) }}</strong></article>
            <article><span>{{ __('desktop.sales_cash_received') }}</span><strong data-stat="paid">{{ \App\Support\LocalizedNumber::money($desktopSalesSums['paid']) }}</strong></article>
            <article class="is-due"><span>{{ __('desktop.sales_due') }}</span><strong data-stat="due">{{ \App\Support\LocalizedNumber::money($desktopSalesSums['due']) }}</strong></article>
            <article class="is-profit"><span>{{ __('desktop.sales_profit') }}</span><strong data-stat="profit">{{ \App\Support\LocalizedNumber::money($desktopSalesSums['profit']) }}</strong></article>
    </section>

    <section class="rn-d-sales-controls" aria-label="{{ __('sales.sales_history_filters') }}">
        <div class="rn-d-sales-control-row">
            <div class="rn-d-sales-filter-left">
                <div class="rn-d-sales-segment" role="group" aria-label="{{ __('sales.date_range') }}">
                    @foreach(['today'=>'sales_range_today','yesterday'=>'sales_range_yesterday','week'=>'sales_range_week','month'=>'sales_range_month','custom'=>'sales_range_custom'] as $range => $label)
                        <button type="button" data-sales-range="{{ $range }}" class="{{ $range === 'today' ? 'is-active' : '' }}">{{ __('desktop.'.$label) }}</button>
                    @endforeach
                </div>
                <div class="rn-d-sales-chips" role="group" aria-label="{{ __('sales.payment_status') }}">
                    <button type="button" data-sales-payment="all" class="is-active">{{ __('desktop.sales_filter_all') }}</button>
                    <button type="button" data-sales-payment="due">{{ __('desktop.sales_filter_due') }} <b data-due-count>{{ \App\Support\LocalizedNumber::digits($salesForDesktop->filter(fn($sale)=>(float)($sale->curDue ?? $sale->invoiceDue ?? 0)>0)->count()) }}</b></button>
                    <button type="button" data-sales-payment="cash">{{ __('sales.payment_method_cash') }}</button>
                    <button type="button" data-sales-payment="mobile">{{ __('desktop.sales_filter_mobile') }}</button>
                </div>
            </div>
            <details class="rn-d-sales-date-popover" data-sales-custom-popover>
                <summary><i class="ri-calendar-line" aria-hidden="true"></i>{{ __('desktop.sales_filter_date') }}</summary>
                <div class="rn-d-sales-popover-panel">
                    <label>{{ __('common.date_from') }}<input type="date" id="salesFromDate"></label>
                    <label>{{ __('common.date_to') }}<input type="date" id="salesToDate"></label>
                    <label class="rn-d-sales-popover-customer" for="salesCustomerFilter">{{ __('sales.customer') }}<select id="salesCustomerFilter"><option value="">{{ __('common.all_customers') }}</option>@foreach($salesForDesktop->pluck('customer')->filter()->unique('id')->sortBy('name') as $filterCustomer)<option value="{{ $filterCustomer->id }}">{{ $filterCustomer->name }}</option>@endforeach</select></label>
                    <button type="button" data-sales-apply>{{ __('common.apply') }}</button>
                </div>
            </details>
            <label class="rn-d-sales-search"><i class="ri-search-line" aria-hidden="true"></i><input id="salesCardsSearch" type="search" placeholder="{{ __('desktop.sales_search_placeholder') }}" autocomplete="off"></label>
        </div>
    </section>

    <div class="rn-d-sales-days" data-sales-days>
        @forelse($salesByDay as $salesDate => $salesForDay)
            @php
                $dateObject = \Carbon\Carbon::parse($salesDate);
                $datePrefix = $salesDate === $todayDate ? __('desktop.sales_range_today') : ($salesDate === $yesterdayDate ? __('desktop.sales_range_yesterday') : '');
                $dayTotal = (float) $salesForDay->sum(fn($sale)=>(float)($sale->grandTotal ?? 0));
                $dayTitle = \App\Support\LocalizedNumber::digits(trim(($datePrefix ? $datePrefix.' · ' : '').$dateObject->locale(app()->getLocale())->translatedFormat('l, d M')));
            @endphp
            <section class="rn-d-sales-day" data-sales-day>
                <header><h2>{{ $dayTitle }}</h2><span><b data-day-count>{{ \App\Support\LocalizedNumber::count($salesForDay->count()) }}</b> · <b data-day-total>{{ \App\Support\LocalizedNumber::money($dayTotal) }}</b></span><i aria-hidden="true"></i></header>
                <div class="rn-d-sales-grid">
                    @foreach($salesForDay as $sl)
                        @php
                            $customerName = \App\Models\Customer::displayLabel($sl->customer, $sl->customerId, $sl->businessId);
                            $dueAmount = (float) ($sl->curDue ?? $sl->invoiceDue ?? 0);
                            $paidAmount = (float) ($sl->paidAmount ?? 0);
                            $status = $dueAmount <= 0 ? 'Paid' : ($paidAmount > 0 ? 'Partial' : 'Due');
                            $payment = $sl->payment_method ?? '';
                            $paymentKey = in_array($payment, ['cash','bkash','nagad','due'], true) ? 'sales.payment_method_'.$payment : '';
                            $saleTime = \App\Support\MobileDateTime::time($sl->created_at ?? $sl->date);
                        @endphp
                        <article class="rn-d-sales-card" data-sales-card data-customer="{{ $sl->customerId ?? '' }}" data-status="{{ $status }}" data-payment="{{ $payment }}" data-date="{{ $dateObject->format('Y-m-d') }}" data-search="{{ mb_strtolower(implode(' ', array_filter([$customerName, $sl->invoice ?? '', $sl->customer?->mobile ?? '']))) }}" data-total="{{ (float) ($sl->grandTotal ?? 0) }}" data-paid="{{ $paidAmount }}" data-due="{{ $dueAmount }}" data-profit="{{ (float) $sl->items->sum('profitTotal') }}">
                            <div class="rn-d-sales-card-top">
                                <span class="rn-d-sales-avatar {{ \App\Support\AvatarInitial::toneClass($customerName) }}" aria-hidden="true">{{ \App\Support\AvatarInitial::fromName($customerName) ?: '⌑' }}</span>
                                <div class="rn-d-sales-customer"><strong>{{ $customerName }}</strong><small data-latin-ok>{{ $sl->invoice ?? '—' }} · {{ $saleTime }}</small></div>
                            </div>
                            <div class="rn-d-sales-card-total"><strong class="rn-d-sales-amount">{{ \App\Support\LocalizedNumber::money($sl->grandTotal ?? 0) }}</strong>@if($dueAmount > 0)<span class="rn-d-sales-state is-due">{{ __('desktop.sales_due') }} {{ \App\Support\LocalizedNumber::money($dueAmount) }}</span>@else<span class="rn-d-sales-state is-paid">{{ __('sales.paid') }}</span>@endif</div>
                            <div class="rn-d-sales-card-meta"><span>{{ \App\Support\LocalizedNumber::count($sl->items->count()) }}{{ __('desktop.sales_products_count') }}</span>@if($paymentKey)<span class="rn-d-sales-payment">{{ __($paymentKey) }}</span>@endif</div>
                            <footer>
                                <a href="{{ route('invoicePage',['id'=>$sl->id]) }}">{{ __('desktop.sales_view_invoice') }}</a>
                                <a href="{{ route('invoiceGenerate',['id'=>$sl->id]) }}" target="_blank" rel="noopener" aria-label="{{ __('sales.print') }}" title="{{ __('sales.print') }}"><i class="ri-printer-line" aria-hidden="true"></i></a>
                                <a href="{{ route('invoicePage',['id'=>$sl->id]) }}#share" aria-label="{{ __('common.share') }}" title="{{ __('common.share') }}"><i class="ri-share-line" aria-hidden="true"></i></a>
                                <details class="rn-d-sales-more"><summary aria-label="{{ __('sales.actions') }}" title="{{ __('sales.actions') }}">⋮</summary><div>
                                    <a href="{{ route('returnSale',['id'=>$sl->id]) }}">{{ __('common.return') }}</a>
                                    @canEdit(true)<a href="{{ route('sale.edit',['id'=>$sl->id]) }}">{{ __('sales.edit') }}</a>@endcanEdit
                                    @if(!empty($canCancelSales))<form method="POST" action="{{ route('delSale',['id'=>$sl->id]) }}" data-cancel-sale-form data-confirm="false">@csrf @method('DELETE')<input type="hidden" name="reason" value=""><button type="submit">{{ __('sales.cancel_sale') }}</button></form>@endif
                                </div></details>
                            </footer>
                        </article>
                    @endforeach
                </div>
            </section>
        @empty
            <p class="rn-d-sales-empty">{{ __('sales.no_records_found') }}</p>
        @endforelse
    </div>

    <button type="button" class="rn-d-sales-load-more" data-sales-load-more hidden>{{ __('desktop.sales_load_more') }}</button>

    <details class="rn-d-sales-tools" data-sales-tools>
        <summary>{{ __('desktop.sales_bulk_tools') }}</summary>
    <section class="rn-sales-history-card" aria-label="{{ __('sales.sales_history_filters') }}">
        <div class="rn-sales-history-filters">
            <div class="rn-sales-history-field rn-sales-history-search-field">
                <label for="salesHistorySearch">{{ __('common.search') }}</label>
                <div class="rn-sales-history-search-wrap"><i class="las la-search" aria-hidden="true"></i><input id="salesHistorySearch" type="search" class="form-control" placeholder="{{ __('sales.search_sales_history') }}" autocomplete="off"></div>
            </div>
            <div class="rn-sales-history-field">
                <label for="filterCustomer">{{ __('sales.customer') }}</label>
                <select id="filterCustomer" class="form-control rn-sales-history-filter">
                    <option value="">{{ __('common.all_customers') }}</option>
                    @foreach(\App\Models\Customer::orderBy('name')->get() as $filterCustomer)
                        <option value="{{ $filterCustomer->id }}">{{ $filterCustomer->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="rn-sales-history-field">
                <label for="filterStatus">{{ __('sales.payment_status') }}</label>
                <select id="filterStatus" class="form-control rn-sales-history-filter">
                    <option value="">{{ __('common.all_status') }}</option>
                    <option value="Paid">{{ __('sales.paid') }}</option>
                    <option value="Partial">{{ __('sales.partial') }}</option>
                    <option value="Due">{{ __('sales.due') }}</option>
                </select>
            </div>
            <select id="filterPayment" class="d-none" aria-hidden="true" tabindex="-1">
                <option value=""></option><option value="due">due</option><option value="cash">cash</option><option value="mobile">mobile</option>
            </select>
            <div class="rn-sales-history-field rn-sales-history-date-field">
                <span class="rn-sales-history-date-label">{{ __('sales.date_range') }}</span>
                <div class="rn-sales-history-date-range">
                    <input type="date" id="salesDateFrom" class="form-control" aria-label="{{ __('common.date_from') }}">
                    <span class="rn-sales-history-date-separator" aria-hidden="true">{{ __('common.to') }}</span>
                    <input type="date" id="salesDateTo" class="form-control" aria-label="{{ __('common.date_to') }}">
                </div>
            </div>
            <div class="rn-sales-history-filter-actions">
                <button type="button" id="applySalesFilters" class="btn btn-primary"><i class="las la-filter" aria-hidden="true"></i>{{ __('common.apply') }}</button>
                <button type="button" id="resetSalesFilters" class="btn rn-sales-history-reset"><i class="las la-redo-alt" aria-hidden="true"></i>{{ __('common.reset') }}</button>
            </div>
        </div>
    </section>

    <section class="rn-sales-history-card rn-sales-history-table-card" aria-label="{{ __('sales.sales_history_records') }}">
        @include('partials.bulk-actions', [
            'deleteRoute' => !empty($canCancelSales) ? 'sales.bulkDelete' : null,
            'entity' => __('sales.sales'),
            'deleteLabel' => __('sales.cancel_selected_sales'),
            'reasonRequired' => true,
        ])
        <div class="rn-sales-history-table-wrap" tabindex="0" role="region" aria-label="{{ __('sales.sales_history_table_scroll') }}">
            <table id="salesTable" class="table rn-sales-history-table">
                <thead>
                    <tr>
                        <th class="rn-check-col" data-export="false"><input type="checkbox" class="checkbox-input" id="selectAllSales" aria-label="{{ __('sales.select_all_sales') }}"></th>
                        <th class="rn-row-number">#</th>
                        <th>{{ __('sales.invoice') }}</th>
                        <th>{{ __('sales.customer') }}</th>
                        <th>{{ __('sales.salesperson') }}</th>
                        <th class="rn-amount-cell">{{ __('sales.grand_total') }}</th>
                        <th class="rn-amount-cell">{{ __('sales.paid') }}</th>
                        <th class="rn-amount-cell">{{ __('sales.due') }}</th>
                        <th class="rn-status-cell">{{ __('sales.status') }}</th>
                        <th class="rn-payment-method-cell">{{ __('sales.payment_method') }}</th>
                        <th>{{ __('sales.date') }}</th>
                        <th class="rn-actions-cell" data-export="false">{{ __('sales.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach(($saleList ?? collect()) as $sl)
                        @php
                            $customer = \App\Models\Customer::find($sl->customerId);
                            $customerName = \App\Models\Customer::displayLabel($customer, $sl->customerId, $sl->businessId);
                            $grand = \App\Support\Currency::format($sl->grandTotal ?? 0);
                            $paid = \App\Support\Currency::format($sl->paidAmount ?? 0);
                            $due = \App\Support\Currency::format($sl->curDue ?? 0);
                            $status = 'Due';
                            if (isset($sl->curDue) && (float) $sl->curDue <= 0) {
                                $status = 'Paid';
                            } elseif (isset($sl->paidAmount) && (float) $sl->paidAmount > 0) {
                                $status = 'Partial';
                            }
                            try {
                                $dateSort = Carbon::parse($sl->date)->format('Y-m-d');
                                $dateFormatted = Carbon::parse($sl->date)->format('d M Y');
                            } catch (\Throwable $e) {
                                $dateSort = '';
                                $dateFormatted = (string) ($sl->date ?? '-');
                            }
                        @endphp
                        <tr data-customer="{{ $sl->customerId ?? '' }}" data-status="{{ $status }}" data-payment="{{ $sl->payment_method ?? '' }}" data-due="{{ (float)($sl->curDue ?? $sl->invoiceDue ?? 0) }}" data-date="{{ $dateSort }}">
                            <td class="rn-check-col" data-export="false"><input type="checkbox" class="checkbox-input bulk-select" value="{{ $sl->id }}" aria-label="{{ __('sales.select_sale_invoice', ['invoice' => $sl->invoice]) }}"></td>
                            <td class="rn-row-number" data-order="{{ $sl->id }}">{{ $loop->iteration }}</td>
                            <td class="rn-invoice-cell" title="{{ $sl->invoice ?? '-' }}"><span class="rn-truncate">{{ $sl->invoice ?? '-' }}</span></td>
                            <td class="rn-customer-cell" title="{{ $customerName }}"><span class="rn-truncate">{{ $customerName }}</span></td>
                            <td class="rn-salesperson-cell" title="{{ optional($sl->salesperson)->fullName ?? '-' }}"><span class="rn-truncate">{{ optional($sl->salesperson)->fullName ?? '-' }}</span></td>
                            <td class="rn-amount-cell">{{ $grand }}</td>
                            <td class="rn-amount-cell">{{ $paid }}</td>
                            <td class="rn-amount-cell">{{ $due }}</td>
                            <td class="rn-status-cell">
                                @if($status === 'Paid')
                                    <span class="rn-status-badge rn-status-paid">{{ __('sales.paid') }}</span>
                                @elseif($status === 'Partial')
                                    <span class="rn-status-badge rn-status-partial">{{ __('sales.partial') }}</span>
                                @else
                                    <span class="rn-status-badge rn-status-due">{{ __('sales.due') }}</span>
                                @endif
                            </td>
                            <td class="rn-payment-method-cell">{{ $sl->paymentMethodLabel() ?? '—' }}</td>
                            <td class="rn-date-cell" data-order="{{ $dateSort }}">{{ $dateFormatted }}</td>
                            <td class="rn-actions-cell" data-export="false">
                                <div class="rn-actions">
                                    <a class="rn-action-btn" href="{{ route('invoiceGenerate', ['id' => $sl->id]) }}" title="{{ __('sales.print') }}" aria-label="{{ __('sales.print') }}"><i class="las la-print" aria-hidden="true"></i></a>
                                    <a class="rn-action-btn rn-action-return" href="{{ route('returnSale', ['id' => $sl->id]) }}" title="{{ __('common.return') }}" aria-label="{{ __('common.return') }}"><i class="las la-undo" aria-hidden="true"></i></a>
                                    @canEdit(true)
                                        <a class="rn-action-btn" href="{{ route('sale.edit', ['id' => $sl->id]) }}" title="{{ __('sales.edit') }}" aria-label="{{ __('sales.edit') }}"><i class="las la-edit" aria-hidden="true"></i></a>
                                    @endcanEdit
                                    @if(!empty($canCancelSales))
                                        <form method="POST" action="{{ route('delSale', ['id' => $sl->id]) }}" class="d-inline" data-cancel-sale-form data-confirm="false">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="reason" value="">
                                            <button type="submit" class="rn-action-btn rn-action-delete" title="{{ __('sales.cancel_sale') }}" aria-label="{{ __('sales.cancel_sale') }}"><i class="las la-ban" aria-hidden="true"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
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
@if(!empty($canCancelSales))
@include('partials.sale-cancel-script')
@endif
@include('partials.bulk-actions-script')
<script>
(function () {
    function initializeSalesHistory() {
        if (!window.jQuery || !jQuery.fn || !jQuery.fn.DataTable) return;

        var tableElement = document.getElementById('salesTable');
        if (!tableElement) return;

        var $table = jQuery(tableElement);
        var dt = jQuery.fn.DataTable.isDataTable(tableElement) ? $table.DataTable() : $table.DataTable({
            autoWidth: false,
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            processing: true,
            responsive: false,
            order: [[1, 'desc']],
            columnDefs: [
                { orderable: false, targets: [0, 1, 11] },
                { className: 'text-right', targets: [5, 6, 7] }
            ],
            dom: '<"rn-dt-toolbar"l>t<"rn-dt-footer"ip>',
            drawCallback: function () {
                var info = this.api().page.info();
                this.api().column(1, { page: 'current' }).nodes().each(function (cell, index) {
                    cell.textContent = info.start + index + 1;
                });
            }
        });

        var extSearch = jQuery.fn.dataTable.ext.search;
        if (!extSearch.some(function (filter) { return filter._rnSalesHistoryFilter === true; })) {
            var historyFilter = function (settings, data, dataIndex) {
                if (settings.nTable.id !== 'salesTable') return true;
                var row = settings.aoData[dataIndex] && settings.aoData[dataIndex].nTr;
                if (!row) return true;

                var customer = document.getElementById('filterCustomer').value;
                var status = document.getElementById('filterStatus').value;
                var payment = document.getElementById('filterPayment') ? document.getElementById('filterPayment').value : '';
                var from = document.getElementById('salesDateFrom').value;
                var to = document.getElementById('salesDateTo').value;
                var date = row.getAttribute('data-date') || '';

                if (customer && row.getAttribute('data-customer') !== customer) return false;
                if (status && row.getAttribute('data-status') !== status) return false;
                if (payment === 'due' && parseFloat(row.getAttribute('data-due') || '0') <= 0) return false;
                if (payment === 'cash' && row.getAttribute('data-payment') !== 'cash') return false;
                if (payment === 'mobile' && !['bkash','nagad'].includes(row.getAttribute('data-payment'))) return false;
                if (from && (!date || date < from)) return false;
                if (to && (!date || date > to)) return false;
                return true;
            };
            historyFilter._rnSalesHistoryFilter = true;
            extSearch.push(historyFilter);
        }

        var search = document.getElementById('salesHistorySearch');
        var customer = document.getElementById('filterCustomer');
        var status = document.getElementById('filterStatus');
        var payment = document.getElementById('filterPayment');
        var from = document.getElementById('salesDateFrom');
        var to = document.getElementById('salesDateTo');
        var apply = document.getElementById('applySalesFilters');
        var reset = document.getElementById('resetSalesFilters');

        function applyFilters() {
            dt.search(search.value || '').draw();
        }

        search.addEventListener('input', applyFilters);
        [customer, status, payment, from, to].filter(Boolean).forEach(function (control) {
            control.addEventListener('change', applyFilters);
        });
        apply.addEventListener('click', applyFilters);
        reset.addEventListener('click', function () {
            search.value = '';
            customer.value = '';
            status.value = '';
            from.value = '';
            to.value = '';
            dt.search('').order([[1, 'desc']]).page('first').draw();
        });

        document.getElementById('exportCsvBtn').addEventListener('click', function () {
            var headers = Array.from(tableElement.tHead.rows[0].cells)
                .filter(function (cell) { return cell.getAttribute('data-export') !== 'false'; })
                .map(function (cell) { return cell.textContent.trim(); });
            var lines = [headers.map(csvCell).join(',')];
            var rows = dt.rows({ search: 'applied', order: 'applied' }).nodes().toArray();
            rows.forEach(function (row, index) {
                var cells = Array.from(row.cells).filter(function (cell) { return cell.getAttribute('data-export') !== 'false'; });
                var values = cells.map(function (cell, cellIndex) {
                    return cellIndex === 0 ? String(index + 1) : cell.textContent.trim();
                });
                lines.push(values.map(csvCell).join(','));
            });
            var tableHtml = '<html><head><meta charset="utf-8"></head><body><table><thead><tr>' + headers.map(function(value){ return excelCell(value, 'th'); }).join('') + '</tr></thead><tbody>' + rows.map(function(row){
                var cells = Array.from(row.cells).filter(function(cell){ return cell.getAttribute('data-export') !== 'false'; });
                return '<tr>' + cells.map(function(cell){ return excelCell(cell.textContent.trim(), 'td'); }).join('') + '</tr>';
            }).join('') + '</tbody></table></body></html>';
            var blob = new Blob(['\ufeff' + tableHtml], { type: 'application/vnd.ms-excel;charset=utf-8;' });
            var url = URL.createObjectURL(blob);
            var link = document.createElement('a');
            link.href = url;
            link.download = 'sales-export-' + new Date().toISOString().slice(0, 10) + '.xls';
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
        });
    }

    function csvCell(value) {
        var safe = String(value == null ? '' : value).replace(/"/g, '""');
        if (/^[=+\-@\t\r]/.test(safe)) safe = "'" + safe;
        return '"' + safe + '"';
    }

    function excelCell(value, tag) {
        var safe = String(value == null ? '' : value).replace(/^[=+@\-\t\r]/, "'$&");
        return '<' + (tag || 'td') + '>' + safe.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;') + '</' + (tag || 'td') + '>';
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeSalesHistory);
    else initializeSalesHistory();
})();
</script>

<script>
(function(){
  function initSalesCards(){
    var root=document.querySelector('[data-sales-list]');if(!root)return;
    var cards=Array.from(root.querySelectorAll('[data-sales-card]'));
    var search=document.getElementById('salesCardsSearch'),from=document.getElementById('salesFromDate'),to=document.getElementById('salesToDate'),customer=document.getElementById('salesCustomerFilter');
    var rangeButtons=Array.from(root.querySelectorAll('[data-sales-range]')),paymentButtons=Array.from(root.querySelectorAll('[data-sales-payment]'));
    var loadMore=root.querySelector('[data-sales-load-more]'),pageSize=8,shown=pageSize,range='today',payment='all',query='';
    var popover=root.querySelector('[data-sales-custom-popover]');
    var locale=root.dataset.locale==='bn'?'bn-BD':'en-US',symbol=root.dataset.currencySymbol||'৳',position=root.dataset.currencyPosition||'left';
    var digits=new Intl.NumberFormat(locale,{maximumFractionDigits:2});
    function fmtMoney(value){var n=Number(value)||0;var abs=Math.abs(n);var number=digits.format(abs);if(Math.floor(abs)===abs)number=new Intl.NumberFormat(locale,{maximumFractionDigits:0}).format(abs);var out=position==='right'?number+symbol:symbol+number;return n<0?'−'+out:out;}
    function dateValue(offset){var d=new Date();d.setHours(0,0,0,0);d.setDate(d.getDate()+offset);return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');}
    function dateBounds(){var now=new Date(),start='',end=dateValue(0);if(range==='today')start=end;else if(range==='yesterday'){start=end=dateValue(-1);}else if(range==='week'){start=dateValue(-6);}else if(range==='month'){start=now.getFullYear()+'-'+String(now.getMonth()+1).padStart(2,'0')+'-01';}else{start=from.value||'';end=to.value||'';}return {start:start,end:end};}
    function syncLegacy(bounds,selectedCustomer){var legacySearch=document.getElementById('salesHistorySearch'),legacyFrom=document.getElementById('salesDateFrom'),legacyTo=document.getElementById('salesDateTo'),legacyCustomer=document.getElementById('filterCustomer'),legacyPayment=document.getElementById('filterPayment');if(legacySearch)legacySearch.value=query;if(legacyFrom)legacyFrom.value=bounds.start;if(legacyTo)legacyTo.value=bounds.end;if(legacyCustomer)legacyCustomer.value=selectedCustomer||'';if(legacyPayment)legacyPayment.value=payment==='all'?'':payment;var legacyApply=document.getElementById('applySalesFilters');if(legacyApply)legacyApply.click();}
    function apply(){var bounds=dateBounds(),customerId=customer?customer.value:'';var matching=cards.filter(function(card){var d=card.dataset.date||'',method=card.dataset.payment||'',due=Number(card.dataset.due)||0;var text=(card.dataset.search||card.textContent).toLocaleLowerCase();if(bounds.start&&(!d||d<bounds.start))return false;if(bounds.end&&(!d||d>bounds.end))return false;if(customerId&&card.dataset.customer!==customerId)return false;if(payment==='due'&&due<=0)return false;if(payment==='cash'&&method!=='cash')return false;if(payment==='mobile'&&method!=='bkash'&&method!=='nagad')return false;if(query&&!text.includes(query.toLocaleLowerCase()))return false;return true;});
      var dueCount=matching.filter(card=>(Number(card.dataset.due)||0)>0).length;var dueEl=root.querySelector('[data-due-count]');if(dueEl)dueEl.textContent=digits.format(dueCount);
      root.querySelectorAll('[data-stat]').forEach(function(el){var key=el.dataset.stat;if(key==='count'){el.textContent=digits.format(matching.length);return;}var sum=matching.reduce(function(total,card){return total+(Number(card.dataset[key])||0);},0);el.textContent=fmtMoney(sum);});
      var visible=0;cards.forEach(function(card){var match=matching.includes(card);var show=match&&visible<shown;card.hidden=!show;if(match)visible++;});
      root.querySelectorAll('[data-sales-day]').forEach(function(day){var dayMatches=matching.filter(card=>card.closest('[data-sales-day]')===day);day.hidden=dayMatches.length===0;var dayCount=day.querySelector('[data-day-count]'),dayTotal=day.querySelector('[data-day-total]');if(dayCount)dayCount.textContent=digits.format(dayMatches.length);if(dayTotal)dayTotal.textContent=fmtMoney(dayMatches.reduce((sum,card)=>sum+(Number(card.dataset.total)||0),0));});
      if(loadMore){loadMore.hidden=visible<=shown;}
      syncLegacy(bounds,customerId);
    }
    rangeButtons.forEach(function(button){button.addEventListener('click',function(){range=button.dataset.salesRange;shown=pageSize;rangeButtons.forEach(b=>b.classList.toggle('is-active',b===button));if(range==='custom'&&popover){popover.open=true;}else apply();});});
    paymentButtons.forEach(function(button){button.addEventListener('click',function(){payment=button.dataset.salesPayment;shown=pageSize;paymentButtons.forEach(b=>b.classList.toggle('is-active',b===button));apply();});});
    if(search)search.addEventListener('input',function(){query=search.value.trim();shown=pageSize;apply();});
    if(customer)customer.addEventListener('change',function(){range='custom';rangeButtons.forEach(b=>b.classList.toggle('is-active',b.dataset.salesRange==='custom'));shown=pageSize;apply();});
    [from,to].filter(Boolean).forEach(input=>input.addEventListener('change',function(){range='custom';rangeButtons.forEach(b=>b.classList.toggle('is-active',b.dataset.salesRange==='custom'));shown=pageSize;apply();}));
    var applyButton=root.querySelector('[data-sales-apply]');if(applyButton)applyButton.addEventListener('click',function(){range='custom';rangeButtons.forEach(b=>b.classList.toggle('is-active',b.dataset.salesRange==='custom'));apply();if(popover)popover.open=false;});
    if(loadMore)loadMore.addEventListener('click',function(){shown+=pageSize;apply();});
    var exportButton=document.getElementById('exportCsvBtn');if(exportButton)exportButton.addEventListener('click',function(){root.querySelector('[data-sales-tools]').open=true;});
    apply();
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initSalesCards);else initSalesCards();
})();
</script>

@enddesktop
@endsection
