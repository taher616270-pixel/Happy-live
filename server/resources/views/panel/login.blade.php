{{--
    The one login page of every panel. A portal's own login view is a one-line include that says
    which portal it is and where it posts:

      portal    the portal's key: `admin`, or the one its feature registers (its name, heading AND badge: dashboard.login_portal.<portal>)
      portalName optional, the full translation key of that name when the portal's own feature carries it (`<feature>::dashboard.login_portal.<portal>`)
      copy      lang group of the subtitle (dashboard.<copy>.subtitle), or a full group of the portal's feature (`<feature>::dashboard.<group>`)
      loginUrl  the form action
      localeUrl the language switch endpoint

    Login screens keep browser autofill on purpose (see AccountFormAutocompleteGuardTest).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Models\Language::isRtl(app()->getLocale()) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>{{ config('admin.title') }} | {{ __($portalName ?? 'dashboard.login_portal.' . $portal) }} | {{ trans('admin.login') }}</title>
    <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">
    <link rel="stylesheet" href="{{ asset('vendor/fonts/cairo/cairo.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome6/css/fa6-panel.css') }}">

    @if(!is_null($favicon = Admin::favicon()))
        <link rel="shortcut icon" href="{{$favicon}}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/pages/login.css') }}">
    @include('css.theme-tokens')
</head>

<body class="login-body" data-loading-text="{{ __('dashboard.login.loading') }}">
@php
    // Single source of truth for the panel logo (settings.app_logo, cached, with
    // a neutral brand-free placeholder when unset). Do not re-read the setting or
    // fall back to images/app-logo.png here — see getAppLogo() in helpers.php.
    $logo_src = getAppLogo();
    // All keys below are fully translated in dashboard.php for every enabled
    // locale, so a hardcoded ar/en fallback here would only ever hide a real
    // missing-translation bug instead of surfacing it.
    $t = fn (string $key) => __('dashboard.' . $key);
    $strings = [
        'welcome_title'   => __($portalName ?? 'dashboard.login_portal.' . $portal),
        'welcome_sub'     => __((str_contains($copy, '::') ? $copy : 'dashboard.' . $copy) . '.subtitle'),
        'feature_secure'  => $t('login.features.secure'),
        'feature_fast'    => $t('login.features.fast'),
        'feature_global'  => $t('login.features.global'),
        'form_title'      => $t('login.form_title'),
        'form_sub'        => $t('login.form_subtitle'),
        'forgot'          => $t('login.forgot'),
        'reset'           => $t('login.reset'),
        'or'              => $t('login.or'),
        'loading'         => $t('login.loading'),
    ];
@endphp

    <button type="button" id="theme-toggle-btn" title="{{ __('Toggle theme') }}" aria-label="{{ __('Toggle theme') }}">
        <i class="fa fa-moon-o tt-moon" aria-hidden="true"></i><i class="fa fa-sun-o tt-sun" aria-hidden="true"></i>
    </button>

    <div class="bg-animation">
        <div class="shape shape1"></div>
        <div class="shape shape2"></div>
        <div class="shape shape3"></div>
    </div>

    <div class="login-container">
        <div class="branding-side">
            <div class="logo-container">
                <div class="logo-icon">
                    <img src="{{ $logo_src }}" alt="{{ \App\Services\SettingsService::brandName() }}">
                </div>
                <h1 class="brand-title">{{ $strings['welcome_title'] }}</h1>
                <p class="brand-subtitle">{{ $strings['welcome_sub'] }}</p>
            </div>

            <div class="features">
                <div class="feature-item">
                    <i class="fa fa-lock feature-icon" aria-hidden="true"></i>
                    <span>{{ $strings['feature_secure'] }}</span>
                </div>
                <div class="feature-item">
                    <i class="fa fa-bolt feature-icon" aria-hidden="true"></i>
                    <span>{{ $strings['feature_fast'] }}</span>
                </div>
                <div class="feature-item">
                    <i class="fa fa-globe feature-icon" aria-hidden="true"></i>
                    <span>{{ $strings['feature_global'] }}</span>
                </div>
            </div>
        </div>

        <div class="form-side">
            <div class="form-header">
                <span class="portal-badge">{{ __($portalName ?? 'dashboard.login_portal.' . $portal) }}</span>
                <h2 class="form-title">{{ $strings['form_title'] }}</h2>
                <p class="form-subtitle">{{ $strings['form_sub'] }}</p>
            </div>

            @if(session('success'))
                <div class="alert"><i class="fa fa-check-circle" aria-hidden="true"></i><div>{{ session('success') }}</div></div>
            @endif
            @if($errors->any())
                <div class="alert">
                    <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                    <div>
                        @foreach($errors->all() as $message)
                            <div>{{ $message }}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            <form action="{{ $loginUrl }}" method="post" id="loginForm">
                <div class="form-group">
                    <label class="form-label" for="email">{{ __('Email') }}</label>
                    <div class="input-wrapper">
                        <input
                            id="email"
                            type="email"
                            class="form-input"
                            name="email"
                            placeholder="{{ __('Email') }}"
                            value="{{ old('email') }}"
                            autocomplete="username" inputmode="email"
                            required
                        >
                        <i class="fa fa-user input-icon" aria-hidden="true"></i>
                    </div>
                    @if($errors->has('email'))
                        @foreach($errors->get('email') as $message)
                            <div class="error-text">{{ $message }}</div>
                        @endforeach
                    @endif
                    <input type="hidden" name="url" value="{{ @$test }}">
                </div>

                <div class="form-group">
                    <label class="form-label" for="passwordInput">{{ trans('admin.password') }}</label>
                    <div class="input-wrapper">
                        <input
                            id="passwordInput"
                            type="password"
                            class="form-input"
                            name="password"
                            placeholder="{{ trans('admin.password') }}"
                            required
                        >
                        <i class="fa fa-lock input-icon" aria-hidden="true"></i>
                        <button type="button" class="password-toggle" data-toggle="password" aria-label="{{ __('Toggle password') }}"><i class="fa fa-eye" aria-hidden="true"></i></button>
                    </div>
                    @if($errors->has('password'))
                        @foreach($errors->get('password') as $message)
                            <div class="error-text">{{ $message }}</div>
                        @endforeach
                    @endif
                </div>

                <div class="form-options">
                    @if(config('admin.auth.remember'))
                        <label class="checkbox-wrapper" for="remember">
                            <input type="checkbox" id="remember" name="remember" value="1" {{ (!old('email') || old('remember')) ? 'checked' : '' }}>
                            <span>{{ __('dashboard.login.remember') }}</span>
                        </label>
                    @endif
                    {{-- the reset by e-mail is offered only while the mail server really delivers; there is no phone reset page, so no link otherwise --}}
                    @if(\App\Services\Auth\PanelPasswordReset::available())
                        <a href="{{ admin_url('password/forgot') . '?portal=' . urlencode($portal) }}" class="forgot-link">{{ $strings['forgot'] }}</a>
                    @endif
                </div>

                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                <button type="submit" class="login-btn">
                    <span>{{ trans('admin.login') }}</span>
                    <span class="btn-arrow">→</span>
                </button>


                {{-- Every language an admin has enabled, labelled in its own script.
                     Two hard-coded buttons here meant a panel that shipped six
                     languages could only ever offer two of them. --}}
                <div class="language-selector">
                    @foreach($languages as $code => $label)
                        <button type="button" class="lang-btn {{ $current === $code ? 'active' : '' }}" data-locale="{{ $code }}">{{ $label }}</button>
                    @endforeach
                </div>


            </form>
        </div>
    </div>

    <div class="rights text-center">{{ __('dashboard.login.rights') . ' ' . \App\Services\SettingsService::brandName() }}</div>

<script>
    (function () {
        const csrfToken = document.querySelector('input[name="_token"]')?.value;
        const passwordInput = document.getElementById('passwordInput');
        const toggleBtn = document.querySelector('[data-toggle="password"]');

        if (toggleBtn && passwordInput) {
            toggleBtn.addEventListener('click', function () {
                const isHidden = passwordInput.type === 'password';
                passwordInput.type = isHidden ? 'text' : 'password';
                this.firstElementChild.className = isHidden ? 'fa fa-eye-slash' : 'fa fa-eye';
            });
        }

        const form = document.getElementById('loginForm');
        if (form) {
            const submitBtn = form.querySelector('.login-btn');
            let tokenRefreshed = false;
            form.addEventListener('submit', function (event) {
                if (!tokenRefreshed) {
                    // The page may have sat open on a phone while its session
                    // expired or the server slept/redeployed; its token then
                    // meets a dead 419. Fetch a fresh login page first (it
                    // sets the matching session cookie), swap in its token,
                    // and only then post — the typed credentials stay put.
                    event.preventDefault();
                    tokenRefreshed = true;
                    const submitNow = function () { form.requestSubmit ? form.requestSubmit(submitBtn) : form.submit(); };
                    const controller = ('AbortController' in window) ? new AbortController() : null;
                    const timer = controller ? setTimeout(function () { controller.abort(); }, 20000) : null;
                    fetch(window.location.href, {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: { 'Accept': 'text/html' },
                        signal: controller ? controller.signal : undefined
                    }).then(function (response) { return response.text(); }).then(function (html) {
                        const match = html.match(/name="_token" value="([^"]+)"/);
                        const field = form.querySelector('input[name="_token"]');
                        if (match && field) field.value = match[1];
                    }).catch(function () {}).finally(function () {
                        if (timer) clearTimeout(timer);
                        submitNow();
                    });
                    return;
                }
                if (!submitBtn) return;
                submitBtn.disabled = true;
                const loadingText = document.body.dataset.loadingText || '{{ $strings['loading'] }}';
                submitBtn.innerHTML = '<span>' + loadingText + '</span><i class="fa fa-spinner fa-spin" aria-hidden="true"></i>';
            });
        }

        const langButtons = document.querySelectorAll('.lang-btn');
        langButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                const locale = this.dataset.locale;
                if (!locale || locale === '{{ $current }}' || !csrfToken) {
                    return;
                }

                fetch("{{ $localeUrl }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: new URLSearchParams({ locale: locale })
                }).then(function () {
                    window.location.reload();
                });
            });
        });
    })();
</script>
</body>
</html>
