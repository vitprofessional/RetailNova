@php
    $series = $desktopToday['series'] ?? [];
    $sparkPoints = static function (array $values): string {
        if (count($values) < 2) return '0,18 100,18';
        $min = min($values); $range = max(1, max($values) - $min); $last = count($values) - 1;
        return collect($values)->map(fn ($value, $index) => number_format($index * 100 / $last, 2, '.', '') . ',' . number_format(18 - (($value - $min) / $range * 14), 2, '.', ''))->implode(' ');
    };
    $yesterday = (float) ($desktopToday['yesterday_sales'] ?? 0);
    $salesChange = $yesterday == 0 ? null : (((float) $desktopToday['sales'] - $yesterday) / abs($yesterday)) * 100;
    $actions = [
        ['route'=>'addPurchase','icon'=>'ri-inbox-archive-line','key'=>'home_new_purchase','hotkey'=>'F3'],
        ['route'=>'addProduct','icon'=>'ri-box-3-line','key'=>'home_new_product','hotkey'=>'F4'],
        ['route'=>'addCustomer','icon'=>'ri-hand-coin-line','key'=>'home_collect_due'],
        ['route'=>'expense.create','icon'=>'ri-receipt-line','key'=>'home_record_expense'],
        ['route'=>'returnSaleList','icon'=>'ri-arrow-go-back-line','key'=>'home_sale_return'],
        ['route'=>'account.transactions','icon'=>'ri-sun-foggy-line','key'=>'home_day_close'],
    ];
    $authorizedRoutes = collect(app(\App\Services\DesktopNavigation::class)->sections())->flatMap(fn ($section) => collect($section['items'])->pluck('route'))->all();
    $attention = [
        ['key'=>'home_low_stock','count'=>$desktopToday['attention']['low_stock'] ?? 0,'url'=>route('productlist',['attention'=>'low-stock'])],
        ['key'=>'home_overdue','count'=>$desktopToday['attention']['overdue'] ?? 0,'url'=>route('saleList',['attention'=>'overdue'])],
        ['key'=>'home_held','count'=>$desktopToday['attention']['held'] ?? 0,'url'=>route('saleList',['attention'=>'held'])],
    ];
@endphp
<main class="rn-d-home" data-desktop-home data-currency-symbol="{{ $dashboardCurrencySymbol }}" data-currency-position="{{ $dashboardCurrencyPosition }}" data-currency-negative-parentheses="{{ $dashboardCurrencyNegParentheses ? 'true' : 'false' }}">
    <header class="rn-d-home-header">
        <div><p class="rn-d-home-eyebrow">{{ $greeting }}</p><h1>{{ __('dashboard.hello', ['name' => optional($adminUser)->fullName ?? __('dashboard.guest')]) }}</h1></div>
        <span class="rn-d-home-date"><i class="ri-calendar-2-line" aria-hidden="true"></i>{{ \App\Support\LocalizedNumber::digits(\Carbon\Carbon::today()->locale(app()->getLocale())->translatedFormat('l, d F Y')) }}</span>
    </header>

    <section class="rn-d-attention" aria-label="{{ __('desktop.home_attention') }}">
        <strong><i class="ri-eye-line" aria-hidden="true"></i>{{ __('desktop.home_attention') }}</strong>
        @foreach($attention as $item)
            <a href="{{ $item['url'] }}" class="{{ $item['count'] ? 'has-count' : '' }}"><span>{{ __('desktop.'.$item['key']) }}</span><b>{{ \App\Support\LocalizedNumber::digits($item['count']) }}</b></a>
        @endforeach
    </section>

    <section class="rn-d-home-kpis" aria-label="{{ __('desktop.home_metrics') }}">
        @foreach([
            ['key'=>'home_today_sales','value'=>$desktopToday['sales'] ?? 0,'trend'=>$series['sales'] ?? [],'tone'=>'teal'],
            ['key'=>'home_cash_balance','value'=>$desktopToday['cash'] ?? 0,'trend'=>$series['cash'] ?? [],'tone'=>'gold'],
            ['key'=>'home_total_due','value'=>$desktopToday['due'] ?? 0,'trend'=>$series['due'] ?? [],'tone'=>'red'],
            ['key'=>'home_today_profit','value'=>$desktopToday['profit'] ?? 0,'trend'=>$series['profit'] ?? [],'tone'=>'ink'],
        ] as $metric)
            <article class="rn-d-home-kpi rn-tone-{{ $metric['tone'] }}">
                <span>{{ __('desktop.'.$metric['key']) }}</span>
                <strong>{{ $formatDashboardMoney($metric['value']) }}</strong>
                @if($metric['key'] === 'home_today_sales' && $salesChange !== null)
                    <small class="{{ $salesChange >= 0 ? 'is-positive' : 'is-negative' }}">{{ $salesChange >= 0 ? '+' : '−' }}{{ \App\Support\LocalizedNumber::digits(number_format(abs($salesChange), 1)) }}% {{ __('desktop.home_vs_yesterday') }}</small>
                @else
                    <small>{{ __('desktop.home_seven_day_trend') }}</small>
                @endif
                <svg viewBox="0 0 100 20" preserveAspectRatio="none" aria-hidden="true"><polyline points="{{ $sparkPoints($metric['trend']) }}" /></svg>
            </article>
        @endforeach
    </section>

    <section class="rn-d-home-workbench">
        <article class="rn-d-home-sale">
            <div class="rn-d-home-sale-mark"><i class="ri-shopping-basket-2-line" aria-hidden="true"></i></div>
            <div class="rn-d-home-sale-copy"><span>{{ __('desktop.home_sell_now') }}</span><h2>{{ __('desktop.home_new_sale') }}</h2><p>{{ __('desktop.home_sale_hint') }}</p></div>
            <a class="rn-d-home-sale-cta" href="{{ route('newsale') }}" data-desktop-hotkey="F2"><i class="ri-arrow-right-line" aria-hidden="true"></i>{{ __('desktop.home_start_sale') }} <kbd>F2</kbd></a>
            <div class="rn-d-home-sale-links">
                <a href="{{ route('newsale') }}"><i class="ri-qr-scan-2-line" aria-hidden="true"></i>{{ __('desktop.home_scan_product') }}</a>
                <a href="{{ route('saleList',['attention'=>'held']) }}"><i class="ri-pause-circle-line" aria-hidden="true"></i>{{ __('desktop.home_held_sales') }} <b>{{ \App\Support\LocalizedNumber::digits($desktopToday['attention']['held'] ?? 0) }}</b></a>
                @if(!empty($desktopToday['recent'][0]))
                    <a href="{{ route('invoicePage',['id'=>$desktopToday['recent'][0]['id']]) }}"><i class="ri-receipt-line" aria-hidden="true"></i>{{ __('desktop.home_last_invoice') }}</a>
                @endif
            </div>
        </article>
        <article class="rn-d-home-actions">
            <header><h2>{{ __('desktop.home_quick_actions') }}</h2></header>
            <div class="rn-d-home-action-grid">
                @foreach($actions as $action)
                    @if(\Illuminate\Support\Facades\Route::has($action['route']) && in_array($action['route'], $authorizedRoutes, true))
                        <a href="{{ route($action['route']) }}" data-desktop-quick-action><i class="{{ $action['icon'] }}" aria-hidden="true"></i><span>{{ __('desktop.'.$action['key']) }}</span>@if(isset($action['hotkey']))<kbd>{{ $action['hotkey'] }}</kbd>@endif</a>
                    @endif
                @endforeach
            </div>
        </article>
    </section>

    <section class="rn-d-home-recent">
        <header><div><p>{{ __('desktop.home_recent_eyebrow') }}</p><h2>{{ __('desktop.home_recent_sales') }}</h2></div><a href="{{ route('saleList') }}">{{ __('desktop.home_all_sales') }} <i class="ri-arrow-right-line" aria-hidden="true"></i></a></header>
        @forelse($desktopToday['recent'] ?? [] as $sale)
            <a class="rn-d-receipt" href="{{ route('invoicePage',['id'=>$sale['id']]) }}">
                <span class="rn-d-receipt-icon {{ \App\Support\AvatarInitial::toneClass($sale['customer']) }}" aria-hidden="true">{{ \App\Support\AvatarInitial::fromName($sale['customer']) ?: '⌑' }}</span>
                <span class="rn-d-receipt-main"><strong data-latin-ok>{{ $sale['invoice'] ?: __('desktop.home_invoice_missing') }}</strong><small>{{ $sale['customer'] }} · {{ $sale['date']?->locale(app()->getLocale())->translatedFormat('d M, h:i A') }}</small><span class="rn-d-receipt-tags">@if($sale['payment'])<em>{{ $sale['payment'] }}</em>@endif @if($sale['due'] > 0)<em class="is-due">{{ __('desktop.home_due') }} · {{ $formatDashboardMoney($sale['due']) }}</em>@else<em class="is-paid">{{ __('desktop.home_paid') }}</em>@endif</span></span>
                <span class="rn-d-receipt-amount">{{ $formatDashboardMoney($sale['total']) }}<small>{{ \App\Support\LocalizedNumber::digits($sale['items']) }}{{ __('desktop.home_items') }}</small></span>
                <i class="ri-arrow-right-s-line rn-d-receipt-arrow" aria-hidden="true"></i>
            </a>
        @empty
            <p class="rn-d-home-empty">{{ __('desktop.home_no_sales') }}</p>
        @endforelse
    </section>
</main>
