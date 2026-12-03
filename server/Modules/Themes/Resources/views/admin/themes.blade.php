{{-- Themes (kit): a theme is a name and a look per page the features declared. "New template" opens the gallery of ready-made templates (each with its screenshots);
     the active theme comes first, the ones used before are kept below; every page of a theme has the screenshot of its look beside it. --}}
<link rel="stylesheet" href="{{ asset('css/themes-gallery.css') }}?v={{ (int) @filemtime(public_path('css/themes-gallery.css')) }}">
<div class="pnl-actions">
    @if ($templates !== [] && $declared !== [])<x-panel.button variant="primary" icon="fa fa-plus" data-modal="theme-templates">{{ __('New template') }}</x-panel.button>@endif
    @if ($declared !== [])<x-panel.button variant="secondary" icon="fa fa-sliders" data-drawer="theme-new">{{ __('Build a theme by hand') }}</x-panel.button>@endif
    @if ($active > 0)
        <form method="POST" action="{{ admin_url('themes/deactivate') }}" data-confirm="{{ __('Turn the theme off? Every page goes back to its own look.') }}">@csrf<x-panel.button variant="ghost" type="submit" icon="fa fa-power-off">{{ __('Turn the theme off') }}</x-panel.button></form>
    @endif
</div>

@if ($declared === [])
    <x-panel.empty :title="__('No feature offers looks yet')" icon="fa fa-paint-brush">{{ __('A theme picks one look for each page a feature offers in more than one way. None is installed on this server.') }}</x-panel.empty>
@else
    <x-panel.alert :tone="$active > 0 ? 'info' : 'warning'">{{ $active > 0 ? __('The app is wearing the theme marked as active.') : __('No theme is on: every page draws its own look.') }}</x-panel.alert>
@endif

@php
    $activeRows = $rows->filter(fn ($r) => $r['theme']->id === $active);
    $usedRows = $rows->filter(fn ($r) => $r['theme']->id !== $active);
@endphp
@if ($activeRows->isNotEmpty())<h2 class="thg-section-title">{{ __('Active theme') }}</h2>@endif

@foreach ($activeRows->concat($usedRows) as $row)
    @if ($loop->index === $activeRows->count() && $usedRows->isNotEmpty())<h2 class="thg-section-title">{{ __('Used before') }}</h2>@endif
    @php $theme = $row['theme']; $isActive = $theme->id === $active; @endphp
    <x-panel.card :title="$theme->name" :subtitle="$isActive ? __('Active') : null" :tone="$isActive ? 'accent' : null">
        <x-slot:actions>
            @if ($isActive)<x-panel.badge tone="success" dot>{{ __('Active') }}</x-panel.badge>
            @else<form method="POST" action="{{ admin_url('themes/' . $theme->id . '/activate') }}">@csrf<x-panel.button size="sm" variant="secondary" type="submit" icon="fa fa-check">{{ __('Make active') }}</x-panel.button></form>@endif
            <x-panel.button size="sm" variant="ghost" icon="fa fa-pencil" data-drawer="theme-{{ $theme->id }}">{{ __('Edit') }}</x-panel.button>
            <x-panel.button size="sm" variant="ghost" icon="fa fa-image" data-drawer="theme-images-{{ $theme->id }}">{{ __('Header picture') }}</x-panel.button>
            <x-panel.button size="sm" variant="ghost" icon="fa fa-window-minimize" data-drawer="theme-navbar-{{ $theme->id }}">{{ __('themes::admin.navbar_file') }}</x-panel.button>
            @unless ($isActive)
                <form method="POST" action="{{ admin_url('themes/' . $theme->id . '/delete') }}" data-confirm="{{ __('Delete this theme? Only your copy goes: its edits and the pictures you uploaded. The ready-made template stays in the gallery and you can pick it again.') }}">@csrf<x-panel.button size="sm" variant="danger" type="submit" icon="fa fa-trash">{{ __('Delete') }}</x-panel.button></form>
            @endunless
        </x-slot:actions>
        @foreach ($row['orphans'] as $orphan)
            <x-panel.alert tone="warning">{{ __('The look ":look" of ":point" is no longer offered: that page draws its own look until it is back.', ['look' => $orphan['look'], 'point' => $orphan['point']]) }}</x-panel.alert>
        @endforeach
        @foreach ($row['mix'] as $mix)
            <x-panel.alert tone="warning">{{ __('The look ":look" of ":point" was designed with ":needs" on ":other". This mix was not tested.', ['look' => $mix['look'], 'point' => $mix['point'], 'needs' => implode(' / ', $mix['needs']), 'other' => $mix['needs_point']]) }}</x-panel.alert>
        @endforeach
        @include('themes::admin.header_state', ['row' => $row])
        <x-panel.table mobile="stack">
            <table class="pnl-table">
                <thead><tr><th>{{ __('Page') }}</th><th>{{ __('Look') }}</th><th>{{ __('Screenshot') }}</th></tr></thead>
                <tbody>
                @foreach ($declared as $point => $d)
                    @php $look = $row['picked'][$point] ?? null; $known = $look !== null && isset($d['looks'][$look]); $shown = $known ? $look : $d['default']; @endphp
                    <tr>
                        <td data-label="{{ __('Page') }}">{{ __($d['label']) }}</td>
                        <td data-label="{{ __('Look') }}">{{ __($d['looks'][$shown]['label']) }}@unless ($known) <x-panel.badge>{{ __('Default') }}</x-panel.badge>@endunless</td>
                        <td data-label="{{ __('Screenshot') }}">@include('themes::admin.shot', ['point' => $point, 'look' => $shown, 'template' => $row['picked']['themes.palette'] ?? null, 'alt' => __($d['label'])])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-panel.table>
    </x-panel.card>
    <x-panel.drawer id="theme-images-{{ $theme->id }}" :title="__('themes::admin.header_file')" size="sm">
        <div class="small text-muted mb-2">{{ __('themes::admin.header_file_help') }}</div>
        @include('themes::admin.header_state', ['row' => $row, 'withReset' => true])
        <form method="POST" action="{{ admin_url('themes/' . $theme->id . '/image') }}" enctype="multipart/form-data" id="theme-images-form-{{ $theme->id }}">@csrf
            <x-panel.field :label="__('themes::admin.header_file')" for="theme-images-{{ $theme->id }}-file">
                <input type="file" id="theme-images-{{ $theme->id }}-file" name="header_file" accept=".json,image/png,image/jpeg,image/webp,image/svg+xml" class="pnl-input">
            </x-panel.field>
        </form>
        <x-slot:foot><x-panel.button data-drawer-close>{{ __('Cancel') }}</x-panel.button><x-panel.button variant="primary" type="submit" form="theme-images-form-{{ $theme->id }}">{{ __('Save') }}</x-panel.button></x-slot:foot>
    </x-panel.drawer>
    @include('themes::admin.navbar_file', ['row' => $row, 'theme' => $theme])
    <x-panel.drawer id="theme-{{ $theme->id }}" :title="__('Edit theme')">
        @include('themes::admin.theme_form', ['form' => 'theme-form-' . $theme->id, 'theme' => $theme, 'picked' => $row['picked'], 'groups' => $groups, 'titles' => $titles])
        <x-slot:foot><x-panel.button data-drawer-close>{{ __('Cancel') }}</x-panel.button><x-panel.button variant="primary" type="submit" form="theme-form-{{ $theme->id }}">{{ __('Save') }}</x-panel.button></x-slot:foot>
    </x-panel.drawer>
@endforeach

@if ($declared !== [])
    <x-panel.drawer id="theme-new" :title="__('Build a theme by hand')">
        @include('themes::admin.theme_form', ['form' => 'theme-form-new', 'theme' => null, 'picked' => [], 'groups' => $groups, 'titles' => $titles])
        <x-slot:foot><x-panel.button data-drawer-close>{{ __('Cancel') }}</x-panel.button><x-panel.button variant="primary" type="submit" form="theme-form-new">{{ __('Save') }}</x-panel.button></x-slot:foot>
    </x-panel.drawer>
@endif

@if ($templates !== [] && $declared !== [])
    <x-panel.modal id="theme-templates" size="lg" :title="__('Pick a ready-made template')">
        <p class="small text-muted">{{ __('The gallery always shows every template, whatever you delete. Pick one and a theme is made from it; then you can edit it.') }}</p>
        <div class="thg-gallery">
        @foreach ($templates as $t)
            @php $built = \Modules\Themes\Services\ThemeShots::builtInHeader($t['looks']['themes.palette'] ?? null); $usable = array_intersect_key($t['looks'], $declared); foreach ($declared as $__p => $__d) { if (! isset($usable[$__p]) && \Modules\Themes\Services\ThemeShots::forTemplate($t['key'], $__p) !== null) { $usable[$__p] = $__d['default']; } } @endphp
            <form method="POST" action="{{ admin_url('themes/from-template') }}" class="thg-tpl" data-theme-palette="{{ $t['key'] }}">@csrf
                <input type="hidden" name="template" value="{{ $t['key'] }}">
                <div class="thg-tpl__head"><h3 class="thg-tpl__name">{{ $t['name'] }}</h3><x-panel.button size="sm" variant="primary" type="submit" icon="fa fa-plus">{{ __('Create a theme from it') }}</x-panel.button></div>
                @if ($built !== null && $built['kind'] === 'image')<img class="thg-tpl__cover" src="{{ $built['url'] }}" alt="{{ $t['name'] }}" data-pnl-lightbox="{{ $built['url'] }}" data-close-label="{{ __('Close') }}" loading="lazy">@endif
                <div class="thg-tpl__sw" aria-label="{{ $t['palette']['fixed'] ? __('Fixed colours of this theme (the panel colours do not reach it)') : __('The panel colours (the default theme)') }}">
                    <span class="small text-muted w-100">{{ $t['palette']['fixed'] ? __('Fixed colours of this theme (the panel colours do not reach it)') : __('The panel colours (the default theme)') }}</span>
                    @foreach (['light' => __('Light'), 'dark' => __('Dark')] as $mode => $modeLabel)
                        <span class="thg-tpl__row"><span class="small text-muted">{{ $modeLabel }}</span>@foreach ($t['palette'][$mode] as $role => $hex)<svg width="16" height="16" role="img" aria-label="{{ $role }} {{ $hex }}"><title>{{ $role }} {{ $hex }}</title><rect width="16" height="16" rx="4" fill="{{ $hex }}"/></svg>@endforeach</span>
                    @endforeach
                </div>
                @if ($t['skipped'] > 0)<span class="small text-muted">{{ __(':n pages are not offered on this server and keep their own look.', ['n' => $t['skipped']]) }}</span>@endif
                @if ($usable === [])
                    <span class="small text-muted">{{ __('Every page keeps its own default look.') }}</span>
                @else
                    <div class="thg-tpl__strip">
                        @php $seenShots = []; @endphp
                        @foreach ($usable as $point => $look)
                            @continue($point === 'themes.mode')
                            @php $__pic = \Modules\Themes\Services\ThemeShots::pick($point, $look, $t['key']); $__id = $__pic === null ? null : ($__pic['light'] ?? $__pic['dark']); @endphp
                            @continue($__id !== null && in_array($__id, $seenShots, true))
                            @php if ($__id !== null) { $seenShots[] = $__id; } @endphp
                            <div class="thg-tpl__cell">@include('themes::admin.shot', ['point' => $point, 'look' => $look, 'template' => $t['key'], 'alt' => __($declared[$point]['label'])])<span>{{ __($declared[$point]['label']) }}</span></div>
                        @endforeach
                    </div>
                @endif
            </form>
        @endforeach
        </div>
        <x-slot:foot><x-panel.button data-modal-close>{{ __('Close') }}</x-panel.button></x-slot:foot>
    </x-panel.modal>
@endif
