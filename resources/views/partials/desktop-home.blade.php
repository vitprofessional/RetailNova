@php
    $series = $desktopToday['series'] ?? [];
    $sparkPoints = static function (array $values): string {
        if (count($values) < 2) return '0,20 100,20';
        $min = min($values); $range = max(1, max($values) - $min); $last = count($values) - 1;
        return collect($values)->map(fn ($value, $index) => number_format($index * 100 / $last, 2, '.', '') . ',' . number_format(20 - (($value - $min) / $range * 16), 2, '.', ''))->implode(' ');
    };
    $yesterday = (float) ($desktopToday['yesterday_sales'] ?? 0);
    $salesChange = $yesterday == 0 ? null : (((float) $desktopToday['sales'] - $yesterday) / abs($yesterday)) * 100;
    $lastSale = $desktopToday['recent'][0]['date'] ?? null;
    $lastSaleMinutes = $lastSale ? max(0, \Carbon\Carbon::parse($lastSale)->diffInMinutes(now())) : null;
    $greetingText = rtrim((string) $greeting, "!?,। ");
    $actions = [
        ['route'=>'addPurchase','icon'=>'ri-inbox-archive-line','key'=>'home_new_purchase','detail'=>'home_purchase_count','value'=>$desktopToday['quick']['today_purchases'] ?? 0,'hotkey'=>'F3'],
        ['route'=>'addProduct','icon'=>'ri-inbox-archive-line','key'=>'home_new_product','detail'=>'home_product_count','value'=>$desktopToday['quick']['products'] ?? 0,'hotkey'=>'F4'],
        ['route'=>'addCustomer','icon'=>'ri-hand-coin-line','key'=>'home_collect_due','detail'=>'home_collect_due_description','value'=>$desktopToday['quick']['due_customers'] ?? 0],
        ['route'=>'expense.create','icon'=>'ri-wallet-3-line','key'=>'home_record_expense','detail'=>'home_today_expense','value'=>$desktopToday['quick']['today_expense'] ?? 0,'money'=>true],
        ['route'=>'returnSaleList','icon'=>'ri-arrow-go-back-line','key'=>'home_sale_return','detail'=>'home_today_returns','value'=>$desktopToday['quick']['today_returns'] ?? 0],
        ['route'=>'account.transactions','icon'=>'ri-sun-foggy-line','key'=>'home_day_close','detail'=>'home_cash_close','value'=>$desktopToday['cash'] ?? 0,'money'=>true],
    ];
    $authorizedRoutes = collect(app(\App\Services\DesktopNavigation::class)->sections())->flatMap(fn ($section) => collect($section['items'])->pluck('route'))->all();
    $attention = [
        ['key'=>'home_low_stock_chip','count'=>$desktopToday['attention']['low_stock'] ?? 0,'url'=>route('productlist',['attention'=>'low-stock']),'tone'=>'gold'],
        ['key'=>'home_overdue_chip','count'=>$desktopToday['attention']['overdue'] ?? 0,'url'=>route('saleList',['attention'=>'overdue']),'tone'=>'red'],
        ['key'=>'home_held_chip','count'=>$desktopToday['attention']['held'] ?? 0,'url'=>route('saleList',['attention'=>'held']),'tone'=>'teal'],
    ];
    $metrics = [
        ['key'=>'home_today_sales','value'=>$desktopToday['sales'] ?? 0,'trend'=>$series['sales'] ?? [],'icon'=>'ri-funds-line','tone'=>'teal'],
        ['key'=>'home_cash_balance','value'=>$desktopToday['cash'] ?? 0,'trend'=>$series['cash'] ?? [],'icon'=>'ri-safe-2-line','tone'=>'gold'],
        ['key'=>'home_total_due','value'=>$desktopToday['due'] ?? 0,'trend'=>$series['due'] ?? [],'icon'=>'ri-hand-coin-line','tone'=>'red'],
        ['key'=>'home_today_profit','value'=>$desktopToday['profit'] ?? 0,'trend'=>$series['profit'] ?? [],'icon'=>'ri-line-chart-line','tone'=>'green'],
    ];
@endphp
<main class="rn-d-home" data-desktop-home data-currency-symbol="{{ $dashboardCurrencySymbol }}" data-currency-position="{{ $dashboardCurrencyPosition }}" data-currency-negative-parentheses="{{ $dashboardCurrencyNegParentheses ? 'true' : 'false' }}">
    <header class="rn-d-home-header">
        <div class="rn-d-home-greeting">
            <h1>{{ $greetingText }}, {{ optional($adminUser)->fullName ?? __('dashboard.guest') }}</h1>
            <p>{{ \App\Support\LocalizedNumber::digits(\Carbon\Carbon::today()->locale(app()->getLocale())->translatedFormat('l, d M')) }}@if($lastSaleMinutes !== null)<span aria-hidden="true"> · </span>{{ __('desktop.home_last_sale_minutes', ['minutes'=>\App\Support\LocalizedNumber::digits($lastSaleMinutes)]) }}@endif</p>
        </div>
        <div class="rn-d-attention" aria-label="{{ __('desktop.home_attention') }}">
            <strong>{{ __('desktop.home_attention') }}:</strong>
            @foreach($attention as $item)
                <a href="{{ $item['url'] }}" class="rn-d-attention-chip rn-tone-{{ $item['tone'] }}"><i aria-hidden="true"></i>{{ __('desktop.'.$item['key'], ['count'=>\App\Support\LocalizedNumber::digits($item['count'])]) }}</a>
            @endforeach
        </div>
    </header>

    <section class="rn-d-home-kpis" aria-label="{{ __('desktop.home_metrics') }}">
        @foreach($metrics as $metric)
            <article class="rn-d-home-kpi rn-tone-{{ $metric['tone'] }}">
                <div class="rn-d-home-kpi-heading"><span class="rn-d-home-kpi-icon"><i class="{{ $metric['icon'] }}" aria-hidden="true"></i></span><span>{{ __('desktop.'.$metric['key']) }}</span></div>
                <svg viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true"><polyline points="{{ $sparkPoints($metric['trend']) }}" /></svg>
                <strong>{{ $formatDashboardMoney($metric['value']) }}</strong>
                @if($metric['key'] === 'home_today_sales' && $salesChange !== null)
                    <small class="rn-d-home-kpi-note"><b class="{{ $salesChange >= 0 ? 'is-positive' : 'is-negative' }}">{{ $salesChange >= 0 ? '+' : '−' }}{{ \App\Support\LocalizedNumber::digits(number_format(abs($salesChange), 0)) }}%</b> {{ __('desktop.home_vs_yesterday') }}</small>
                @elseif($metric['key'] === 'home_cash_balance')
                    <small class="rn-d-home-kpi-note">{{ __('desktop.home_cash_payment_mix') }}</small>
                @elseif($metric['key'] === 'home_total_due')
                    <small class="rn-d-home-kpi-note">{{ __('desktop.home_due_customers', ['count'=>\App\Support\LocalizedNumber::digits($desktopToday['quick']['due_customers'] ?? 0)]) }}</small>
                @else
                    <small class="rn-d-home-kpi-note">{{ __('desktop.home_profit_month', ['amount'=>$formatDashboardMoney($desktopToday['month_profit'] ?? 0)]) }}</small>
                @endif
            </article>
        @endforeach
    </section>

    <section class="rn-d-home-workbench" aria-label="{{ __('desktop.home_quick_actions') }}">
        <article class="rn-d-home-sale">
            <a class="rn-d-home-sale-hitarea" href="{{ route('newsale') }}" aria-label="{{ __('desktop.home_new_sale') }}"></a>
            <span class="rn-d-home-hotkey" data-latin-ok>F2</span>
            <div class="rn-d-home-sale-mark"><i class="ri-shopping-basket-2-line" aria-hidden="true"></i></div>
            <div class="rn-d-home-sale-copy"><span>{{ __('desktop.home_sell_now') }}</span><h2>{{ __('desktop.home_new_sale') }}</h2><p>{{ __('desktop.home_sale_hint') }}</p></div>
            <div class="rn-d-home-sale-links">
                <a href="{{ route('newsale') }}"><i class="ri-qr-scan-2-line" aria-hidden="true"></i>{{ __('desktop.home_scan_product') }}</a>
                <a href="{{ route('saleList',['attention'=>'held']) }}"><i class="ri-pause-circle-line" aria-hidden="true"></i>{{ __('desktop.home_held_sales') }} <b>{{ \App\Support\LocalizedNumber::digits($desktopToday['attention']['held'] ?? 0) }}</b></a>
                @if(!empty($desktopToday['recent'][0]))<a href="{{ route('invoicePage',['id'=>$desktopToday['recent'][0]['id']]) }}"><i class="ri-receipt-line" aria-hidden="true"></i>{{ __('desktop.home_last_invoice') }}</a>@endif
            </div>
        </article>
        @foreach($actions as $action)
            @if(\Illuminate\Support\Facades\Route::has($action['route']) && in_array($action['route'], $authorizedRoutes, true))
                <a class="rn-d-home-action" href="{{ route($action['route']) }}" data-desktop-quick-action>
                    <span class="rn-d-home-action-icon"><i class="{{ $action['icon'] }}" aria-hidden="true"></i></span>
                    <span class="rn-d-home-action-copy"><strong>{{ __('desktop.'.$action['key']) }}</strong><small>{{ __('desktop.'.$action['detail'], ['value'=>isset($action['money']) ? $formatDashboardMoney($action['value']) : \App\Support\LocalizedNumber::digits($action['value'])]) }}</small></span>
                    @if(isset($action['hotkey']))<kbd data-latin-ok>{{ $action['hotkey'] }}</kbd>@endif
                    <i class="ri-arrow-right-s-line rn-d-home-action-arrow" aria-hidden="true"></i>
                </a>
            @endif
        @endforeach
    </section>

    <section class="rn-d-home-recent" aria-labelledby="rn-d-home-recent-title">
        <header><h2 id="rn-d-home-recent-title">{{ __('desktop.home_recent_sales') }}</h2><a href="{{ route('saleList') }}">{{ __('desktop.home_all_sales') }} <i class="ri-arrow-right-line" aria-hidden="true"></i></a></header>
        <div class="rn-d-home-receipts">
            @forelse($desktopToday['recent'] ?? [] as $sale)
                @php $method = mb_strtolower((string)($sale['payment'] ?? '')); $paymentKey = str_contains($method, 'bkash') || str_contains($method, 'বিকাশ') ? 'home_payment_bkash' : 'home_payment_cash'; @endphp
                <a class="rn-d-receipt" href="{{ route('invoicePage',['id'=>$sale['id']]) }}">
                    <span class="rn-d-receipt-head"><span class="rn-d-receipt-icon {{ \App\Support\AvatarInitial::toneClass($sale['customer']) }}" aria-hidden="true">{{ \App\Support\AvatarInitial::fromName($sale['customer']) ?: '⌑' }}</span><strong>{{ $sale['customer'] }}</strong></span>
                    <strong class="rn-d-receipt-amount">{{ $formatDashboardMoney($sale['total']) }}</strong>
                    <span class="rn-d-receipt-meta">{{ \App\Support\MobileDateTime::time($sale['date']) }} · {{ \App\Support\LocalizedNumber::digits($sale['items']) }}{{ __('desktop.home_items') }}</span>
                    @if($sale['due'] > 0)<em class="is-due">{{ __('desktop.home_due') }} {{ $formatDashboardMoney($sale['due']) }}</em>@else<em class="is-paid">{{ __('desktop.'.$paymentKey) }}</em>@endif
                    <span class="rn-d-receipt-invoice" data-latin-ok>{{ $sale['invoice'] ?: __('desktop.home_invoice_missing') }}</span>
                </a>
            @empty
                <p class="rn-d-home-empty">{{ __('desktop.home_no_sales') }}</p>
            @endforelse
        </div>
    </section>
</main>
