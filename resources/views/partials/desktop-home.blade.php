@php
    $series = $desktopToday['series'] ?? [];
    $yesterday = (float) ($desktopToday['yesterday_sales'] ?? 0);
    $salesChange = $yesterday == 0 ? null : (((float) ($desktopToday['sales'] ?? 0) - $yesterday) / abs($yesterday)) * 100;
    $greetingText = rtrim((string) $greeting, "!?,। ");
    $authorizedRoutes = collect(app(\App\Services\DesktopNavigation::class)->sections())->flatMap(fn ($section) => collect($section['items'])->pluck('route'))->all();
    $can = static fn (string $route) => \Illuminate\Support\Facades\Route::has($route) && in_array($route, $authorizedRoutes, true);

    $metrics = [
        ['key' => 'home_today_sales', 'value' => $desktopToday['sales'] ?? 0, 'icon' => 'ri-shopping-cart-2-line', 'tone' => 'teal',
            'note' => $salesChange === null
                ? __('desktop.home_invoice_count', ['count' => \App\Support\LocalizedNumber::digits($desktopToday['count'] ?? 0)])
                : ($salesChange >= 0 ? '↑ ' : '↓ ').\App\Support\LocalizedNumber::digits(number_format(abs($salesChange), 0)).'% '.__('desktop.home_vs_yesterday')],
        ['key' => 'home_cash_balance', 'value' => $desktopToday['cash'] ?? 0, 'icon' => 'ri-money-dollar-box-line', 'tone' => 'gold',
            'note' => __('desktop.home_cash_account_note')],
        ['key' => 'home_total_due', 'value' => $desktopToday['due'] ?? 0, 'icon' => 'ri-group-line', 'tone' => 'red',
            'note' => __('desktop.home_due_customers', ['count' => \App\Support\LocalizedNumber::digits($desktopToday['quick']['due_customers'] ?? 0)])],
        ['key' => 'home_today_profit', 'value' => $desktopToday['profit'] ?? 0, 'icon' => 'ri-bar-chart-2-line', 'tone' => 'blue',
            'note' => __('desktop.home_profit_month', ['amount' => $formatDashboardMoney($desktopToday['month_profit'] ?? 0)])],
    ];

    $actions = [
        ['route' => 'addPurchase', 'icon' => 'ri-shopping-bag-3-line', 'key' => 'home_new_purchase', 'note' => 'F3', 'tone' => 'teal', 'hotkey' => true],
        ['route' => 'addProduct', 'icon' => 'ri-archive-line', 'key' => 'home_new_product', 'note' => 'F4', 'tone' => 'gold', 'hotkey' => true],
        ['route' => 'addCustomer', 'icon' => 'ri-hand-coin-line', 'key' => 'home_collect_due', 'note' => __('desktop.home_collect_due_short'), 'tone' => 'red'],
        ['route' => 'expense.create', 'icon' => 'ri-wallet-3-line', 'key' => 'home_record_expense', 'note' => __('desktop.home_today_expense', ['value' => $formatDashboardMoney($desktopToday['quick']['today_expense'] ?? 0)]), 'tone' => 'blue'],
        ['route' => 'returnSaleList', 'icon' => 'ri-arrow-go-back-line', 'key' => 'home_sale_return', 'note' => __('desktop.home_today_returns', ['value' => \App\Support\LocalizedNumber::digits($desktopToday['quick']['today_returns'] ?? 0)]), 'tone' => 'purple'],
        ['route' => 'reports.business', 'icon' => 'ri-line-chart-line', 'key' => 'home_reports', 'note' => __('desktop.home_reports_note'), 'tone' => 'green'],
    ];
    $actions = array_values(array_filter($actions, fn ($action) => $can($action['route'])));

    $weekSales = array_map('floatval', $series['sales'] ?? []);
    $weekLabels = $series['labels'] ?? [];
    $weekMax = max(1, ...($weekSales ?: [0]));
    $weekTotal = array_sum($weekSales);
@endphp
<main class="rn-d-home" data-desktop-home data-currency-symbol="{{ $dashboardCurrencySymbol }}" data-currency-position="{{ $dashboardCurrencyPosition }}" data-currency-negative-parentheses="{{ $dashboardCurrencyNegParentheses ? 'true' : 'false' }}">
    <header class="rn-d-home-header">
        <div class="rn-d-home-greeting">
            <h1>{{ $greetingText }}, {{ optional($adminUser)->fullName ?? __('dashboard.guest') }}</h1>
            <p>{{ \App\Support\LocalizedNumber::digits(\Carbon\Carbon::today()->locale(app()->getLocale())->translatedFormat('l, d F')) }}<span aria-hidden="true"> · </span>{{ $dashboardBusinessName ?? '' }}</p>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('newsale'))
            <a class="rn-d-home-new-sale" href="{{ route('newsale') }}"><i class="ri-add-line" aria-hidden="true"></i>{{ __('desktop.home_new_sale') }}<kbd data-latin-ok>F2</kbd></a>
        @endif
    </header>

    <section class="rn-d-home-kpis" aria-label="{{ __('desktop.home_metrics') }}">
        @foreach($metrics as $metric)
            <article class="rn-d-home-kpi rn-tone-{{ $metric['tone'] }}">
                <span class="rn-d-home-kpi-icon" aria-hidden="true"><i class="{{ $metric['icon'] }}"></i></span>
                <span class="rn-d-home-kpi-label">{{ __('desktop.'.$metric['key']) }}</span>
                <strong>{{ $formatDashboardMoney($metric['value']) }}</strong>
                <small>{{ $metric['note'] }}</small>
            </article>
        @endforeach
    </section>

    <div class="rn-d-home-lower">
        <section class="rn-d-home-actions" aria-labelledby="rn-d-home-actions-title">
            <h2 id="rn-d-home-actions-title">{{ __('desktop.home_quick_actions') }}</h2>
            <div class="rn-d-home-action-grid">
                @foreach($actions as $action)
                    <a class="rn-d-home-action rn-tone-{{ $action['tone'] }}" href="{{ route($action['route']) }}" data-desktop-quick-action>
                        <span class="rn-d-home-action-icon" aria-hidden="true"><i class="{{ $action['icon'] }}"></i></span>
                        <strong>{{ __('desktop.'.$action['key']) }}</strong>
                        <small @if(!empty($action['hotkey'])) data-latin-ok @endif>{{ $action['note'] }}</small>
                    </a>
                @endforeach
            </div>
        </section>

        <section class="rn-d-home-week" aria-labelledby="rn-d-home-week-title">
            <header>
                <h2 id="rn-d-home-week-title">{{ __('desktop.home_sales_this_week') }}</h2>
                <span>{{ $formatDashboardMoney($weekTotal) }}</span>
            </header>
            <div class="rn-d-home-bars" role="img" aria-label="{{ __('desktop.home_sales_this_week') }}">
                @foreach($weekSales as $index => $value)
                    <div class="rn-d-home-bar {{ $loop->last ? 'is-today' : '' }}" title="{{ ($weekLabels[$index] ?? '').': '.$formatDashboardMoney($value) }}">
                        <span class="rn-d-home-bar-value">{{ $formatDashboardMoney($value) }}</span>
                        <span class="rn-d-home-bar-fill" style="height: {{ max(2, round($value / $weekMax * 100, 1)) }}%"></span>
                        <span class="rn-d-home-bar-label">{{ $weekLabels[$index] ?? '' }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
</main>
