@extends('include')
@section('backTitle'){{ __('common.heading_dashboard') }}@endsection

@php
    $hour = (int) \Carbon\Carbon::now()->format('H');
    $greeting = $hour >= 5 && $hour < 12 ? __('dashboard.good_morning')
        : ($hour >= 12 && $hour < 17 ? __('dashboard.good_afternoon')
        : ($hour >= 17 && $hour < 21 ? __('dashboard.good_evening') : __('dashboard.good_night')));
    $formatDashboardMoney = static function ($amount) use ($dashboardCurrencySymbol, $dashboardCurrencyPosition, $dashboardCurrencyNegParentheses) {
        $number = is_numeric($amount) ? (float) $amount : 0.0;
        $absolute = abs($number);
        $formatted = number_format($absolute, floor($absolute) === $absolute ? 0 : 2, '.', ',');
        $formatted = \App\Support\LocalizedNumber::digits($formatted);
        $value = $dashboardCurrencyPosition === 'right'
            ? $formatted . "\u{00A0}" . $dashboardCurrencySymbol
            : $dashboardCurrencySymbol . $formatted;
        return $number < 0 ? ($dashboardCurrencyNegParentheses ? '(' . $value . ')' : '-' . $value) : $value;
    };
@endphp

@section('container')
@if(session('business_context_warning'))
    <div class="alert alert-warning mx-3 mt-3" role="alert">{{ session('business_context_warning') }}</div>
@endif
@mobile
    @include('partials.mobile-home')
@else
    @include('partials.desktop-home')
@enddesktop
@endsection
