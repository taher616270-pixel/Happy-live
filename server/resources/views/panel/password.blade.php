{{--
    The one "set your new password" page of the tenant panels.
    changeUrl / localeUrl are the portal's own endpoints; sendType adds the hidden `type` field the
    tenant gate used to post.
--}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Models\Language::isRtl(app()->getLocale()) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- the reset link's token is in this page's address: nothing it links to may hear it --}}
    <meta name="referrer" content="no-referrer">
    <title>{{ config('admin.title') }} | {{ trans('admin.login') }}</title>
    <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">
    <link rel="stylesheet" href="{{ asset('vendor/fonts/cairo/cairo.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome6/css/fa6-panel.css') }}">
    @if(!is_null($favicon = Admin::favicon()))
        <link rel="shortcut icon" href="{{ $favicon }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/pages/login.css') }}">
    @include('css.theme-tokens')
</head>

<body class="login-body" @if(config('admin.login_background_image'))data-background="{{ config('admin.login_background_image') }}"@endif>
    <div class="login-container login-container--single">
        <div class="form-side">
            <div class="form-header">
                <img class="login-logo" src="{{ getAppLogo() }}" alt="{{ \App\Services\SettingsService::brandName() }}">
                <h2 class="form-title"><a href="{{ admin_url('/') }}">{{ __('change password') }}</a></h2>
            </div>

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

            <form id="password-form" action="{{ $changeUrl }}" method="post">
                @csrf
                @foreach(($hidden ?? []) as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="form-group">
                    <label class="form-label" for="password">{{ __('please enter new password') }}</label>
                    <input type="password" id="password" class="form-input" autocomplete="new-password"
                           placeholder="{{ trans('admin.password') }}" name="password" required>
                    @if($sendType ?? false)
                        <input type="hidden" name="type" value="{{ @$type }}">
                    @endif
                </div>

                <div class="form-group">
                    <label class="form-label" for="password_confirmation">{{ __('please confirm new password') }}</label>
                    <input type="password" id="password_confirmation" class="form-input" autocomplete="new-password"
                           placeholder="{{ __('Confirm Password') }}" name="password_confirmation" required>
                    <div id="password-error" class="error-text" hidden>{{ __('Passwords do not match') }}</div>
                </div>

                <button type="submit" class="login-btn"><span>{{ trans('change') }}</span></button>
            </form>
        </div>
    </div>

<script>
    (function () {
        var background = document.body.dataset.background;
        if (background) {
            document.body.style.backgroundImage = 'url(' + JSON.stringify(background) + ')';
        }
        var form = document.getElementById('password-form');
        form.addEventListener('submit', function (e) {
            var mismatch = document.getElementById('password').value !== document.getElementById('password_confirmation').value;
            document.getElementById('password-error').hidden = !mismatch;
            if (mismatch) {
                e.preventDefault();
            }
        });
    })();
</script>
</body>
</html>
