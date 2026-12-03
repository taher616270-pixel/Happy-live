{{-- Shared shell for the public pages (privacy policy, about us, account
     deletion). They existed as three separate one-off templates with three
     different brand sources — one of which printed "Laravel" on a customer's
     own site. One shell, one brand source: \App\Services\SettingsService::brandName(). --}}
<!DOCTYPE html>
<html lang="{{ $htmlLang ?? 'en' }}" dir="{{ $htmlDir ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}@if (filled($brand)) — {{ $brand }}@endif</title>
    @include('css.theme-token-values')
    <script>if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) { document.documentElement.classList.add('dark-mode'); }</script>
    <link rel="stylesheet" href="{{ asset_versioned('css/pages/public-page.css') }}">
</head>
<body>
<div class="wrap">
    <h1>{{ $pageTitle }}</h1>
    <p class="brand">{{ $brand }}</p>
    @yield('content')
</div>
</body>
</html>
