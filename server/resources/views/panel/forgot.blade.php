{{--
    "Forgot your password?" of every panel: the e-mail the link is sent to.
    portal  the key of the panel the form belongs to (its accounts are the ones that can be recovered here)
    sendUrl where the form posts; loginUrl the way back
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Models\Language::isRtl(app()->getLocale()) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>{{ config('admin.title') }} | {{ __('dashboard.password_reset.forgot_title') }}</title>
    <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">
    <link rel="stylesheet" href="{{ asset('vendor/fonts/cairo/cairo.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome6/css/fa6-panel.css') }}">
    @if(!is_null($favicon = Admin::favicon()))
        <link rel="shortcut icon" href="{{ $favicon }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/pages/login.css') }}">
    @include('css.theme-tokens')
</head>

<body class="login-body">
    <div class="login-container login-container--single">
        <div class="form-side">
            <div class="form-header">
                <img class="login-logo" src="{{ getAppLogo() }}" alt="{{ \App\Services\SettingsService::brandName() }}">
                <h2 class="form-title">{{ __('dashboard.password_reset.forgot_title') }}</h2>
                <p class="form-subtitle">{{ __('dashboard.password_reset.forgot_sub') }}</p>
            </div>

            @if(session('status'))
                <div class="alert"><i class="fa fa-check-circle" aria-hidden="true"></i><div>{{ session('status') }}</div></div>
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

            <form action="{{ $sendUrl }}" method="post">
                @csrf
                <input type="hidden" name="portal" value="{{ $portal }}">
                <div class="form-group">
                    <label class="form-label" for="email">{{ __('Email') }}</label>
                    <input id="email" type="email" class="form-input" name="email" placeholder="{{ __('Email') }}"
                           value="{{ old('email') }}" autocomplete="username" inputmode="email" required>
                </div>

                <button type="submit" class="login-btn"><span>{{ __('dashboard.password_reset.send') }}</span></button>
                <p class="form-subtitle"><a href="{{ $loginUrl }}">{{ __('dashboard.password_reset.back') }}</a></p>
            </form>
        </div>
    </div>
</body>
</html>
