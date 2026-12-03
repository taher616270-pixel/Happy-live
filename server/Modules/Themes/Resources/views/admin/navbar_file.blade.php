{{-- The bottom bar file of a theme: the button that opens it, and its drawer (the same shape as the header file's). Needs $theme and $row. --}}
@php
    $navUrl = $row['images']['navbar_image']['light'] ?? $row['images']['navbar_image']['dark'] ?? null;
    $navExt = $navUrl === null ? '' : strtolower(pathinfo(parse_url($navUrl, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
@endphp
<x-panel.drawer id="theme-navbar-{{ $theme->id }}" :title="__('themes::admin.navbar_file')" size="sm">
    <form method="POST" action="{{ admin_url('themes/' . $theme->id . '/navbar') }}" enctype="multipart/form-data" id="theme-navbar-form-{{ $theme->id }}">@csrf
        <div class="small text-muted mb-2">{{ __('themes::admin.navbar_file_help') }}</div>
        <x-panel.field :label="__('themes::admin.navbar_file')" for="theme-navbar-{{ $theme->id }}-file">
            <input type="file" id="theme-navbar-{{ $theme->id }}-file" name="navbar_file" accept=".json,image/png,image/jpeg,image/webp,image/svg+xml" class="pnl-input">
            @if ($navUrl !== null && $navExt === 'json')<x-panel.badge>{{ __('themes::admin.header_file_lottie') }}</x-panel.badge>
            @elseif ($navUrl !== null)<img src="{{ $navUrl }}" alt="{{ __('themes::admin.navbar_file') }}" width="96" loading="lazy">@endif
        </x-panel.field>
    </form>
    @if ($navUrl !== null)
        <form method="POST" action="{{ admin_url('themes/' . $theme->id . '/navbar/remove') }}">@csrf<x-panel.button size="sm" variant="danger" type="submit" icon="fa fa-trash">{{ __('Remove') }}</x-panel.button></form>
    @endif
    <x-slot:foot><x-panel.button data-drawer-close>{{ __('Cancel') }}</x-panel.button><x-panel.button variant="primary" type="submit" form="theme-navbar-form-{{ $theme->id }}">{{ __('Save') }}</x-panel.button></x-slot:foot>
</x-panel.drawer>
