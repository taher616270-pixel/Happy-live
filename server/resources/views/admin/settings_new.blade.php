{{-- The settings page (App Appearance and
     Dashboard Appearance are tabs here and nowhere else - no menu item of their own): one kit tab strip, one pane per section,
     the requested one (?tab=<section id>) open from the server so the page never opens blank, the others hidden until their tab is clicked (the
     kit's pane tabs). The base sections, then the ones the installed features register through PanelSlots 'settings.section' (label, icon, view,
     order?, tab_id?, visible?, button? - false = reachable by ?tab= only, kit? - true = drawn on the kit alone). One centered column at card
     width (.pnl-settings), the same tab strip as Third Party; a feature's pane not on the kit is wrapped in .settings-page for the old look it
     still wears (the feature's own settings_css partial).
     settings_js keeps every form's current_tab on the open section (a save comes back to it) and the features' section scripts. The public
     pages (about, privacy, terms, child safety) are the Pages screen. --}}
@php
    $settings = (new App\Services\SettingsService())->all();

    $sections = [
        'brandSettings' => [__('Brand settings'), 'fa fa-star', 'admin.settings.brand', [], false],
        'appSettings' => [__('App Appearance'), 'fa fa-paint-brush', 'admin.settings.app', [], false],
        'appColorsSettings' => [__('App colors'), 'fa fa-tint', 'admin.settings.colors', [], false],
        'appIconsSettings' => [__('App icons'), 'fa fa-picture-o', 'admin.settings.icons', [], false],
        'appVersionsSettings' => [__('App Updates'), 'fa fa-refresh', 'admin.settings.app_versions', [], false],
    ];
    $buttons = array_fill_keys(array_keys($sections), true);
    $featureSections = collect(\App\Admin\Support\PanelSlots::all('settings.section'))
        ->filter(fn ($s) => ! isset($s['visible']) || ($s['visible'])())
        ->sortBy(fn ($s) => $s['order'] ?? 100);
    foreach ($featureSections as $key => $s) {
        $tabId = $s['tab_id'] ?? (\Illuminate\Support\Str::camel($key) . 'Settings');
        $sections[$tabId] = [__($s['label']), 'fa ' . preg_replace('/^fa[sbrl]? /', '', $s['icon'] ?? 'fa-puzzle-piece'), $s['view'], $s['view_data'] ?? [], ! ($s['kit'] ?? false)];
        $buttons[$tabId] = ($s['button'] ?? true) !== false;
    }
    // the store links live on App Updates: an old ?tab=mobileLinks bookmark opens it
    $activeTab = request()->get('tab') === 'mobileLinks' ? 'appVersionsSettings' : (string) request()->get('tab', 'brandSettings');
    $activeTab = isset($sections[$activeTab]) ? $activeTab : 'brandSettings';
@endphp
<div class="pnl-settings">
    <x-panel.tabs :label="__('Settings')">
        @foreach ($sections as $tabId => [$sectionLabel, $icon])
            @if ($buttons[$tabId] || $tabId === $activeTab)
                <x-panel.tab :pane="'pane-' . $tabId" :data-section="$tabId" :icon="$icon" :active="$activeTab === $tabId">{{ $sectionLabel }}</x-panel.tab>
            @endif
        @endforeach
    </x-panel.tabs>
    @foreach ($sections as $tabId => [$sectionLabel, $icon, $view, $viewData, $oldLook])
        <div id="pane-{{ $tabId }}"@if ($oldLook) class="settings-page"@endif @if ($activeTab !== $tabId) hidden @endif>
            @include($view, $viewData)
        </div>
    @endforeach
</div>
@include('admin.settings.js.settings_js')
