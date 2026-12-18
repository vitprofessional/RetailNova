@extends('include')
@section('backTitle'){{ __('mobile.ledger_'.$type) }}@endsection
@section('container')
@php
    $money = fn ($amount) => \App\Support\LocalizedNumber::money($amount);
    $datedTransactions = $transactions->groupBy(fn ($row) => $row['date'] ? \App\Support\MobileDateTime::date($row['date']) : __('mobile.ledger_undated'));
@endphp

@mobile
<main class="rn-m-detail-page rn-m-contact-ledger" data-contact-ledger="{{ $type }}">
    <header class="rn-m-list-header">
        @if($contact->image_thumbnail_url)<img src="{{ $contact->image_thumbnail_url }}" alt="" class="rn-m-ledger-avatar">@else<span class="rn-m-ledger-avatar rn-m-ledger-avatar--fallback" aria-hidden="true">{{ mb_substr($contact->name, 0, 1) }}</span>@endif
        <h2>{{ $contact->name }}</h2>
        @if($contact->mobile)<p class="rn-m-detail-contact">{{ $contact->mobile }}</p>@endif
    </header>
    <dl class="rn-m-summary rn-m-contact-ledger-summary">
        <div class="rn-m-summary-item"><dt>{{ __('mobile.ledger_total_'.$type) }}</dt><dd>{{ $money($summary['total']) }}</dd></div>
        <div class="rn-m-summary-item"><dt>{{ __('mobile.ledger_paid') }}</dt><dd>{{ $money($summary['paid']) }}</dd></div>
        <div class="rn-m-summary-item"><dt>{{ __('mobile.ledger_due') }}</dt><dd>{{ $money($summary['due']) }}</dd></div>
    </dl>
    <section class="rn-m-list-section" aria-label="{{ __('mobile.ledger_transactions') }}">
        <h2>{{ __('mobile.ledger_transactions') }}</h2>
        @if($transactions->isNotEmpty())
            @foreach($datedTransactions as $date => $rows)
                <h3 class="rn-m-date-heading">{{ $date }}</h3>
                <ul class="rn-m-cards" role="list">
                    @foreach($rows as $row)
                        <x-m.list-card :card="[
                        'id' => sha1($type.'|'.$row['reference'].'|'.(string)$row['date']),
                        'url' => $row['url'] ?? null,
                        'avatar' => mb_substr($row['reference'], 0, 1),
                        'title' => $row['reference'],
                        'subtitle' => $row['description'],
                        'amount' => ($row['kind'] ?? 'sale') === 'payment' ? $money($row['paid']) : $money($row['total']),
                        'meta' => ($row['kind'] ?? 'sale') === 'payment' ? [] : array_values(array_filter([
                            __('mobile.ledger_paid').': '.$money($row['paid']),
                            $row['due'] > 0 ? __('mobile.ledger_due').': '.$money($row['due']) : null,
                        ])),
                        'badge' => null,
                        'actions' => [],
                        ]" />
                    @endforeach
                </ul>
            @endforeach
        @else
            <x-m.empty-state icon="ri-file-list-3-line" :title="__('mobile.ledger_empty')" />
        @endif
    </section>
    <nav class="rn-m-invoice-actions" aria-label="{{ __('common.actions') }}">
        <a href="{{ route('documents.print', ['type' => $type === 'customer' ? 'customer-ledger' : 'supplier-ledger', 'id' => $contact->id, 'size' => request()->query('size', 'thermal80'), 'autoprint' => 1]) }}" target="_blank" rel="noopener"><i class="ri-printer-line" aria-hidden="true"></i><small>{{ __('common.print') }}</small></a>
    </nav>
</main>
@else
@php
    $isCustomer = $type === 'customer';
    $date = fn ($value) => $value ? \App\Support\LocalizedNumber::digits(\Illuminate\Support\Carbon::parse($value)->locale(app()->getLocale())->translatedFormat('d M Y')) : '—';
    $listRoute = $isCustomer ? route('addCustomer') : route('addSupplier');
    $editRoute = $isCustomer ? route('editCustomer', ['id' => $contact->id]) : route('editSupplier', ['id' => $contact->id]);
    $address = trim(implode(', ', array_filter([$contact->area, $contact->city, $contact->state, $contact->country])));
    $due = (float) $summary['due'];
    $tab = in_array(request()->query('tab'), ['invoices', 'payments'], true) ? request()->query('tab') : 'ledger';
    $chronological = $transactions->reverse()->values();
    $running = 0.0;
    $balances = [];
    foreach ($chronological as $index => $row) { $running += (float) $row['total'] - (float) $row['paid']; $balances[$transactions->count() - 1 - $index] = $running; }
    $visible = $transactions->filter(fn ($row) => $tab === 'ledger' || ($tab === 'invoices' && ($row['kind'] ?? 'sale') !== 'payment') || ($tab === 'payments' && ($row['kind'] ?? '') === 'payment'));
    $ageing = $profile['ageing'] ?? null;
    $ageMax = $ageing ? max(1, array_sum($ageing)) : 1;
    $initial = \App\Support\AvatarInitial::fromName($contact->name) ?? '?';
    $oldestUnpaid = $due > 0.004 ? ($profile['oldest_unpaid'] ?? null) : null;
    $dueAge = $oldestUnpaid && $oldestUnpaid->created_at ? (int) \Illuminate\Support\Carbon::parse($oldestUnpaid->created_at)->diffInDays(now()) : null;
@endphp
<div class="rn-d-contact" data-contact-ledger="{{ $type }}">
    <a class="rn-d-page-back" href="{{ $listRoute }}"><i class="ri-arrow-left-line" aria-hidden="true"></i>{{ $isCustomer ? __('customers.customers_title') : __('suppliers.suppliers_title') }}</a>

    <section class="rn-d-contact-card">
        @if($contact->image_thumbnail_url)<img src="{{ $contact->image_thumbnail_url }}" alt="" class="rn-d-contact-photo">@else<span class="rn-d-contact-photo" aria-hidden="true">{{ $initial }}</span>@endif
        <div class="rn-d-contact-main">
            <div class="rn-d-contact-title">
                <h1>{{ $contact->name }}</h1>
                @if($dueAge !== null && $dueAge > \App\Services\CustomerDues::OVERDUE_DAYS)<span class="rn-d-status is-due">{{ __('customers.overdue_days', ['days' => \App\Support\LocalizedNumber::count($dueAge)]) }}</span>@elseif($due > 0.004)<span class="rn-d-status is-part">{{ __('customers.status_due') }}</span>@else<span class="rn-d-status is-paid">{{ __('customers.status_settled') }}</span>@endif
            </div>
            <ul class="rn-d-contact-meta">
                @if($contact->mobile)<li><i class="ri-phone-line" aria-hidden="true"></i><a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $contact->mobile) }}">{{ $contact->mobile }}</a></li>@endif
                @if($contact->mail)<li><i class="ri-mail-line" aria-hidden="true"></i>{{ $contact->mail }}</li>@endif
                @if($address !== '')<li><i class="ri-map-pin-line" aria-hidden="true"></i>{{ $address }}</li>@endif
                @if($contact->created_at)<li>{{ __($isCustomer ? 'customers.customer_since' : 'suppliers.supplier_since', ['date' => \App\Support\LocalizedNumber::digits($contact->created_at->locale(app()->getLocale())->translatedFormat('M Y'))]) }}</li>@endif
            </ul>
        </div>
        <div class="rn-d-contact-actions">
            <a class="btn btn-secondary" href="{{ $editRoute }}"><i class="ri-pencil-line" aria-hidden="true"></i>{{ __('customers.edit') }}</a>
            @unless($isCustomer)
                @if(\Illuminate\Support\Facades\Route::has('addPurchase'))<a class="btn btn-secondary" href="{{ route('addPurchase') }}"><i class="ri-shopping-bag-3-line" aria-hidden="true"></i>{{ __('suppliers.new_purchase') }}</a>@endif
                @if($due > 0.004)
                    <button type="button" class="btn btn-warning" data-rn-receive-payment data-url="{{ route('suppliers.payment.store', ['id' => $contact->id]) }}" data-name="{{ $contact->name }}" data-due="{{ round($due, 2) }}" data-due-label="{{ $money($due) }}" @if($errors->has('amount')) data-open-on-load @endif><i class="ri-hand-coin-line" aria-hidden="true"></i>{{ __('suppliers.pay_supplier') }}</button>
                @else
                    <button type="button" class="btn btn-warning" disabled title="{{ __('suppliers.payment_nothing_due') }}"><i class="ri-hand-coin-line" aria-hidden="true"></i>{{ __('suppliers.pay_supplier') }}</button>
                @endif
            @endunless
            @if($isCustomer)
                @if(\Illuminate\Support\Facades\Route::has('newsale'))<a class="btn btn-secondary" href="{{ route('newsale') }}"><i class="ri-shopping-cart-2-line" aria-hidden="true"></i>{{ __('customers.new_sale') }}</a>@endif
                @if($due > 0.004)
                    <button type="button" class="btn btn-warning" data-rn-receive-payment data-url="{{ route('customers.payment.store', ['id' => $contact->id]) }}" data-name="{{ $contact->name }}" data-due="{{ round($due, 2) }}" data-due-label="{{ $money($due) }}" @if($errors->has('amount')) data-open-on-load @endif><i class="ri-hand-coin-line" aria-hidden="true"></i>{{ __('customers.receive_payment') }}</button>
                @else
                    <button type="button" class="btn btn-warning" disabled title="{{ __('customers.payment_nothing_due') }}"><i class="ri-hand-coin-line" aria-hidden="true"></i>{{ __('customers.receive_payment') }}</button>
                @endif
            @endif
        </div>
    </section>

    <section class="rn-d-contact-tiles">
        <article class="rn-d-tile rn-tone-red"><span class="rn-d-tile-icon"><i class="ri-hand-coin-line" aria-hidden="true"></i></span><div><span>{{ $isCustomer ? __('customers.due_now') : __('suppliers.you_owe') }}</span><strong>{{ $money($due) }}</strong><small>@if($oldestUnpaid){{ __('customers.due_since', ['date' => $date($oldestUnpaid->created_at)]) }}@else{{ __('customers.nothing_owed') }}@endif</small></div></article>
        <article class="rn-d-tile rn-tone-teal"><span class="rn-d-tile-icon"><i class="ri-shopping-cart-2-line" aria-hidden="true"></i></span><div><span>{{ __('mobile.ledger_total_'.$type) }}</span><strong>{{ $money($summary['total']) }}</strong><small>{{ __('customers.invoice_count', ['count' => \App\Support\LocalizedNumber::count($profile['invoices'] ?? $transactions->count())]) }}</small></div></article>
        <article class="rn-d-tile rn-tone-blue"><span class="rn-d-tile-icon"><i class="ri-money-dollar-box-line" aria-hidden="true"></i></span><div><span>{{ __('mobile.ledger_paid') }}</span><strong>{{ $money($summary['paid']) }}</strong><small>@if($profile['last_payment'] ?? null){{ __('customers.last_paid', ['date' => $date($profile['last_payment']->paid_at), 'amount' => $money($profile['last_payment']->amount)]) }}@else{{ __('customers.no_later_payments') }}@endif</small></div></article>
        @if($isCustomer)
            <article class="rn-d-tile rn-tone-gold"><span class="rn-d-tile-icon"><i class="ri-arrow-go-back-line" aria-hidden="true"></i></span><div><span>{{ __('customers.returns') }}</span><strong>{{ $money($profile['returns'] ?? 0) }}</strong><small>{{ __('customers.return_count', ['count' => \App\Support\LocalizedNumber::count($profile['returns_count'] ?? 0)]) }}</small></div></article>
        @endif
    </section>

    <div class="rn-d-contact-body">
        <section class="card rn-d-list-card rn-d-ledger">
            <div class="rn-d-list-toolbar">
                <nav class="rn-d-seg" aria-label="{{ __('mobile.ledger_transactions') }}">
                    <a href="{{ request()->fullUrlWithQuery(['tab' => null]) }}" @class(['is-active' => $tab === 'ledger'])>{{ __('customers.tab_ledger') }}</a>
                    <a href="{{ request()->fullUrlWithQuery(['tab' => 'invoices']) }}" @class(['is-active' => $tab === 'invoices'])>{{ __('customers.tab_invoices') }} <b>{{ \App\Support\LocalizedNumber::count($profile['invoices'] ?? $transactions->count()) }}</b></a>
                    <a href="{{ request()->fullUrlWithQuery(['tab' => 'payments']) }}" @class(['is-active' => $tab === 'payments'])>{{ __('customers.tab_payments') }} <b>{{ \App\Support\LocalizedNumber::count($profile['payments'] ?? 0) }}</b></a>
                </nav>
                <a class="btn btn-secondary btn-sm" href="{{ route('documents.print', ['type' => $isCustomer ? 'customer-ledger' : 'supplier-ledger', 'id' => $contact->id, 'size' => 'a4', 'autoprint' => 1]) }}" target="_blank" rel="noopener"><i class="ri-printer-line" aria-hidden="true"></i>{{ __('customers.print_statement') }}</a>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>{{ __('common.date') }}</th><th>{{ __('common.description') }}</th><th class="text-right">{{ $isCustomer ? __('customers.col_sale') : __('suppliers.col_purchase') }}</th><th class="text-right">{{ __('customers.col_paid') }}</th><th class="text-right">{{ __('customers.col_balance') }}</th></tr></thead>
                    <tbody>
                    @forelse($visible as $index => $row)
                        @php $isPayment = ($row['kind'] ?? 'sale') === 'payment'; @endphp
                        <tr>
                            <td class="rn-d-nowrap">{{ $date($row['date']) }}</td>
                            <td>
                                <div class="rn-d-ledger-what {{ $isPayment ? 'is-payment' : '' }}">{{ $row['description'] }}</div>
                                <small class="text-muted">@if(!empty($row['url']))<a href="{{ $row['url'] }}">{{ $row['reference'] }}</a>@else{{ $row['reference'] }}@endif @if(!empty($row['receiver'])) · {{ __('customers.received_by', ['name' => $row['receiver']]) }}@endif @if(!empty($row['note'])) · {{ $row['note'] }}@endif</small>
                            </td>
                            <td class="text-right rn-d-num">@if($isPayment)<span class="text-muted">—</span>@else{{ $money($row['total']) }}@endif</td>
                            <td class="text-right rn-d-num {{ $row['paid'] > 0 ? 'rn-d-paid' : '' }}">@if($row['paid'] > 0){{ $money($row['paid']) }}@else<span class="text-muted">—</span>@endif</td>
                            <td class="text-right rn-d-num"><strong>{{ $money($balances[$index] ?? 0) }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="rn-d-empty">{{ __('mobile.ledger_empty') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <aside class="rn-d-contact-side">
            @if($ageing)
                <section class="card rn-d-side-card">
                    <h2>{{ __('customers.due_ageing') }}</h2>
                    @foreach(['current' => '0–30', 'late' => '31–60', 'old' => '60+'] as $bucket => $label)
                        <div class="rn-d-age">
                            <div><span>{{ __('customers.ageing_'.$bucket) }}</span><strong>{{ $money($ageing[$bucket]) }}</strong></div>
                            <span class="rn-d-age-bar"><i class="is-{{ $bucket }}" style="width: {{ round($ageing[$bucket] / $ageMax * 100) }}%"></i></span>
                        </div>
                    @endforeach
                </section>
            @endif
            <section class="card rn-d-side-card">
                <h2>{{ __('customers.quick_actions') }}</h2>
                @if($contact->mobile)<a class="rn-d-side-action" href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $contact->mobile) }}"><i class="ri-phone-line" aria-hidden="true"></i>{{ $isCustomer ? __('customers.call') : __('suppliers.call') }}</a>@endif
                <a class="rn-d-side-action" href="{{ route('documents.print', ['type' => $isCustomer ? 'customer-ledger' : 'supplier-ledger', 'id' => $contact->id, 'size' => 'a4', 'autoprint' => 1]) }}" target="_blank" rel="noopener"><i class="ri-printer-line" aria-hidden="true"></i>{{ __('customers.print_statement') }}</a>
                <a class="rn-d-side-action" href="{{ $editRoute }}"><i class="ri-pencil-line" aria-hidden="true"></i>{{ __('customers.edit_details') }}</a>
            </section>
        </aside>
    </div>
</div>
@if($due > 0.004)
    @include('customer&supplier.partials.receive-payment-dialog', ['mode' => $isCustomer ? 'customer' : 'supplier'])
@endif
@endmobile
@endsection
