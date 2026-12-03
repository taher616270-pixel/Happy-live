{{--
    The kit's standalone document: a page that is not a panel screen (no sidebar, no header), opened in the app's webview or returned by
    the API, drawn with the same kit and tokens as the panel. Light or dark follows the visitor's system. Fill `title` and `content`;
    `doc_width` (CSS length) widens the column, `doc_dir` / `doc_lang` fix the language of a document that is not in the app's locale.
--}}
<!DOCTYPE html>
<html lang="{{ trim($__env->yieldContent('doc_lang')) ?: str_replace('_', '-', app()->getLocale()) }}" dir="{{ trim($__env->yieldContent('doc_dir')) ?: (\App\Models\Language::isRtl(app()->getLocale()) ? 'rtl' : 'ltr') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    @include('css.theme-token-values')
    <script>if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) { document.documentElement.classList.add('dark-mode'); }</script>
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome6/css/fa6-panel.css') }}">
    <link rel="stylesheet" href="{{ asset_versioned('css/panel-kit.css') }}">
    @include('css.panel-table')
</head>
<body class="pnl-app pnl-doc-body">
    <main class="pnl-doc" @if (trim($__env->yieldContent('doc_width'))) style="--doc-w:{{ trim($__env->yieldContent('doc_width')) }}" @endif>
        @yield('content')
    </main>
</body>
</html>
