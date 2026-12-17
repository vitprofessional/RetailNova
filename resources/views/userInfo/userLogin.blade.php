<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('authentication.login_title') }} | RetailNova</title>
    <link rel="icon" href="{{ asset('logo.png') }}" type="image/png">
    @include('partials.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/rn-tokens.css') }}?v={{ filemtime(public_path('css/rn-tokens.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ filemtime(public_path('css/login.css')) }}">
</head>
<body class="rn-login-page">
    @php
        $loginNotice = session('login_notice');
        $loginNoticeText = is_array($loginNotice) ? match (($loginNotice['key'] ?? null)) {
            'logout_successful' => __('authentication.logout_successful'),
            'invalid_credentials' => __('common.notification_invalid_credentials'),
            default => null,
        } : null;
        $successMessage = is_array($loginNotice) && ($loginNotice['type'] ?? null) === 'success'
            ? $loginNoticeText
            : session('success');
        $errorMessage = is_array($loginNotice) && ($loginNotice['type'] ?? null) === 'error'
            ? $loginNoticeText
            : session('error');
        $supportPhone = (string) config('app.support_phone');
        $supportPhoneShown = app()->getLocale() === 'bn'
            ? strtr($supportPhone, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'])
            : $supportPhone;
    @endphp

    @guest('admin')
        <header class="rn-login-topbar">
            <details class="rn-language-picker" data-language-picker>
                <summary class="rn-language-trigger" aria-label="{{ __('authentication.language') }}" aria-controls="rn-language-options" aria-expanded="false">
                    <svg class="rn-language-globe" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>
                    <span class="rn-language-current" lang="{{ app()->getLocale() }}">{{ app()->getLocale() === 'bn' ? __('authentication.bangla') : __('authentication.english') }}</span>
                    <svg class="rn-language-chevron" viewBox="0 0 16 16" aria-hidden="true"><path d="m3.5 6 4.5 4 4.5-4"/></svg>
                </summary>
                <div class="rn-language-menu" id="rn-language-options" aria-label="{{ __('authentication.language') }}">
                    <form action="{{ route('locale.guest') }}" method="POST">
                        @csrf
                        <input type="hidden" name="locale" value="en">
                        <button type="submit" lang="en" @if(app()->getLocale() === 'en') aria-current="true" class="is-selected" @endif>{{ __('authentication.english') }}</button>
                    </form>
                    <form action="{{ route('locale.guest') }}" method="POST">
                        @csrf
                        <input type="hidden" name="locale" value="bn">
                        <button type="submit" lang="bn" @if(app()->getLocale() === 'bn') aria-current="true" class="is-selected" @endif>{{ __('authentication.bangla') }}</button>
                    </form>
                </div>
            </details>
        </header>
    @endguest

    <main class="rn-login-main">
        <div class="rn-login-brand">
            <span class="rn-brand-mark" aria-hidden="true"><b>র</b></span>
            <span class="rn-brand-name">{{ __('authentication.login_brand_name') }}</span>
        </div>

        <article class="rn-login-card" aria-labelledby="rn-login-title">
            <h1 id="rn-login-title">{{ __('authentication.welcome_back') }}</h1>
            <p class="rn-login-subtitle">{{ __('authentication.login_subtitle') }}</p>

            @isset($throttleSeconds)
                <div class="rn-alert rn-alert-error" role="alert">
                    <span>{{ trans_choice('authentication.login_throttled', (int) ceil($throttleSeconds / 60), ['minutes' => (int) ceil($throttleSeconds / 60)]) }}</span>
                </div>
            @endisset
            @if ($successMessage)
                <div class="rn-alert rn-alert-success" role="status"><span>{{ $successMessage }}</span></div>
            @endif
            @if ($errorMessage)
                <div class="rn-alert rn-alert-error" role="alert"><span>{{ $errorMessage }}</span></div>
            @endif
            @if ($errors->any())
                <div class="rn-alert rn-alert-error" role="alert">
                    <div>
                        <p>{{ __('authentication.form_error_heading') }}</p>
                        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                </div>
            @endif

            <form action="{{ route('adminLogin') }}" class="rn-login-form" method="POST">
                @csrf
                <div class="rn-field-group">
                    <label for="userMail">{{ __('authentication.email_or_username') }}</label>
                    <input class="rn-input @error('userMail') rn-input-invalid @enderror" type="text" inputmode="email" id="userMail" name="userMail" value="{{ old('userMail') }}" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="{{ __('authentication.email_placeholder') }}" aria-describedby="email-help" required autofocus>
                    <span id="email-help" class="rn-sr-only">{{ __('authentication.email_help') }}</span>
                    @error('userMail')<span class="rn-field-error">{{ $message }}</span>@enderror
                </div>

                <div class="rn-field-group">
                    <label for="password">{{ __('authentication.password') }}</label>
                    <div class="rn-password-wrap">
                        <input class="rn-input @error('password') rn-input-invalid @enderror" type="password" id="password" name="password" autocomplete="current-password" placeholder="{{ __('authentication.password_placeholder') }}" required>
                        <button class="rn-password-toggle" type="button" aria-label="{{ __('authentication.show_password') }}" aria-pressed="false" data-show-label="{{ __('authentication.show_password') }}" data-hide-label="{{ __('authentication.hide_password') }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.7"/></svg>
                        </button>
                    </div>
                    @error('password')<span class="rn-field-error">{{ $message }}</span>@enderror
                </div>

                <button class="rn-sign-in-button" type="submit">{{ __('authentication.sign_in') }}</button>
            </form>

            @if ($supportPhone !== '')
                <p class="rn-support-line">
                    {{ __('authentication.forgot_password_prompt') }}
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $supportPhone) }}">{{ __('authentication.call_support', ['phone' => $supportPhoneShown]) }}</a>
                </p>
            @endif
        </article>

        @if ($firstRunOpen)
            <p class="rn-first-setup">{{ __('authentication.first_setup_prompt') }} <a href="{{ route('superadmin.setup.show') }}">{{ __('authentication.first_setup_link') }}</a></p>
        @endif
    </main>

    <footer class="rn-login-copyright">{{ __('authentication.product_footer') }}</footer>

    <script src="{{ asset('js/login.js') }}?v={{ filemtime(public_path('js/login.js')) }}" defer></script>
</body>
</html>
