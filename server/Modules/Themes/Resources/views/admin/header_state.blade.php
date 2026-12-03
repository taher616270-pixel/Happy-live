{{-- The header file of a theme as the app draws it now: the uploaded one ("Uploaded", with the way back), or the one built into the app ("Default from the app"). --}}
@php
    $__up = $row['images']['header_image']['light'] ?? $row['images']['header_image']['dark'] ?? null;
    $__ext = $__up === null ? '' : strtolower(pathinfo(parse_url($__up, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
    $__built = $__up === null ? \Modules\Themes\Services\ThemeShots::builtInHeader($row['picked']['themes.palette'] ?? null) : null;
    $__url = $__up ?? ($__built['url'] ?? null);
    $__lottie = $__up !== null ? $__ext === 'json' : ($__built['kind'] ?? '') === 'lottie';
@endphp
<div class="thg-headbox">
    @if ($__url !== null && ! $__lottie)<img src="{{ $__url }}" alt="{{ __('Header picture') }}" data-pnl-lightbox="{{ $__url }}" data-close-label="{{ __('Close') }}">
    @elseif ($__lottie)<x-panel.badge>{{ __('themes::admin.header_file_lottie') }}</x-panel.badge>
    @else<span class="thg-none">{{ __('No header picture') }}</span>@endif
    <div class="thg-headbox__txt">
        @if ($__up !== null)<x-panel.badge tone="success">{{ __('Uploaded') }}</x-panel.badge>
        @elseif ($__built !== null)<x-panel.badge tone="info">{{ __('Default from the app') }}</x-panel.badge>
        @else<x-panel.badge>{{ __('Default') }}</x-panel.badge>@endif
        @if ($__up !== null && ($withReset ?? false))
            <form method="POST" action="{{ admin_url('themes/' . $row['theme']->id . '/image/remove') }}">@csrf<x-panel.button size="sm" variant="secondary" type="submit" icon="fa fa-undo">{{ __('Back to the default') }}</x-panel.button></form>
        @endif
    </div>
</div>
