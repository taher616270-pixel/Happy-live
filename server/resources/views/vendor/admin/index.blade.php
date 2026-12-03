@php $pjaxFragment = \App\Admin\Middleware\PjaxOverride::wantsFragment(request()); @endphp
@if($pjaxFragment)<!DOCTYPE html><html><head><title>{{ \App\Services\SettingsService::brandName() }}</title></head><body>
@else
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ isRtl() ? 'rtl' : 'ltr' }}" translate="no" class="{{ isRtl() ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="renderer" content="webkit">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="x-pjax-version" content="{{ \App\Admin\Support\PanelAssets::version() }}">
    <meta name="pnl-cancel" content="{{ __('Cancel') }}">
    <meta name="pnl-yes" content="{{ __('Yes') }}">
    @if (function_exists('swoole_version'))<meta name="pnl-swoole" content="{{ config('admin.pjax_server', true) ? 'pjax-get' : 'native' }}">@endif
{{--    <title>{{ Admin::title() }} @if($header) | {{ $header }}@endif</title>--}}
    <title>{{ \App\Services\SettingsService::brandName() }}</title>
    <!-- Tell the browser to be responsive to screen width -->
    <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">
    <link rel="manifest" href="{{ route('manifest.json') }}">
    @if (\App\Admin\Controllers\PwaController::hasIcon())<link rel="apple-touch-icon" href="{{ route('pwa.icon', ['size' => 192], false) }}">@endif

    @if(!is_null($favicon = Admin::favicon()))
        <link rel="shortcut icon" href="{{ $favicon }}" type="image/png">
        <link rel="icon" href="{{ $favicon }}" type="image/png">
    @else
        <link rel="shortcut icon" href="{{ getAppLogo() }}" type="image/png">
        <link rel="icon" href="{{ getAppLogo() }}" type="image/png">
    @endif
    {!! Admin::css() !!}
    {!! \App\Admin\Support\FeaturePanelAssets::tags('css') !!}

    <script>window.PANEL_BATCH = {!! Js::from(['cards' => array_values(array_filter(array_map(fn ($c) => $c['uri'] ?? null, \App\Admin\Support\PanelSlots::all('dashboard.card'))))]) !!};</script>
    {!! \App\Admin\Support\PanelAssets::tag('head-js') !!}
    @include('admin::partials.js', ['js' => array_unique(\Encore\Admin\Admin::$headerJs), 'position' => 'head'])

</head>

<body class="hold-transition {{config('admin.skin')}} {{join(' ', config('admin.layout'))}}{{ request()->query('embed') === '1' ? ' pnl-embed' : '' }}">

<script>
    (function() {
        if (localStorage.getItem('sidebarCollapsed') === 'true') {
            document.body.classList.add('sidebar-collapse');
        }
        document.documentElement.classList.remove('sidebar-collapse-init');
    })();
</script>

@if($alert = config('admin.top_alert'))
    <div class="pnl-top-alert">
        {!! $alert !!}
    </div>
@endif

<div class="wrapper">

    {{-- The layout chrome is the same on every page; send it without its indentation and CSS comments --}}
    @php ob_start(); @endphp
    @include('admin::partials.header')

    {{-- the sidebar is the same for the same administrator until the menu, roles, permissions, translations or features change: kept, not redrawn on every full load --}}
    {!! \App\Admin\Support\PanelFragmentCache::remember('sidebar', fn () => view('admin::partials.sidebar')->render()) !!}
    {!! \App\Admin\Support\HtmlWhitespace::squeezeLayout(ob_get_clean()) !!}
@endif


    <div class="content-wrapper" id="pjax-container">
        {!! Admin::style() !!}
        <div id="app" class="app-class">
        @php ob_start(); @endphp
        @yield('content')
        {!! \App\Admin\Support\HtmlWhitespace::squeeze(ob_get_clean()) !!}
        </div>
        {!! \App\Admin\Support\HtmlWhitespace::squeezeScripts(Admin::script()) !!}
        {!! Admin::html() !!}
    </div>

    @if($pjaxFragment)
    <!-- Main Footer -->
    @else
    @include('admin::partials.footer')

</div>

<button id="totop" title="{{ __('Go to top') }}"><i class="fa fa-chevron-up"></i></button>

<x-panel.install-banner :sw="asset('pwa-sw.js')" :scope="rtrim((string) parse_url(admin_url('/'), PHP_URL_PATH), '/') . '/'" />

<script>
    function LA() {}
    LA.token = "{{ csrf_token() }}";
    LA.user = @json($_user_);
</script>

<!-- REQUIRED JS SCRIPTS -->
{!! Admin::js() !!}
{!! \App\Admin\Support\FeaturePanelAssets::tags('js') !!}
@endif
</body>
</html>
