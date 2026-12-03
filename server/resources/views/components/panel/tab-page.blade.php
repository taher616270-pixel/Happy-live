{{-- A page with tabs (docs/PANEL-UI-KIT.md): the tab strip, then the body of the tab named by ?tab=. The page's own tabs come as :base
     (key => ['label' => text, 'icon' => 'fa fa-x', 'view' => a view, 'view_data' => [...]]; a tab with a view draws it, one without draws the slot; the first one opens by default), and the tabs of FEATURES come from the
     PanelSlots place :place, so a feature adds a tab without the page naming it. A slot entry is: label (a translation key), icon?, view (its body),
     view_data?, order? (default 100), permission? (hidden and never drawn for an admin without it or '*'), visible? (Closure, false draws nothing).
     A ?tab= that names no tab opens the first. The strip is drawn whenever the page has two tabs or more; a page of a single tab and no feature tab draws no strip. --}}
@props(['place', 'base', 'label' => null])
@php
    $admin = \Encore\Admin\Facades\Admin::user();
    $featureTabs = collect(\App\Admin\Support\PanelSlots::all($place))
        ->filter(fn ($t) => (! isset($t['visible']) || ($t['visible'])()) && (empty($t['permission']) || ($admin && $admin->can($t['permission']))))
        ->sortBy(fn ($t) => $t['order'] ?? 100);
    $baseKeys = array_keys($base);
    $requested = request('tab');
    $active = is_string($requested) && $requested !== '' ? $requested : $baseKeys[0];
    if (! in_array($active, $baseKeys, true) && ! $featureTabs->has($active)) {
        $active = $baseKeys[0];
    }
    $href = fn (string $key) => $key === $baseKeys[0] ? url()->current() : url()->current() . '?tab=' . urlencode($key);
    $icon = fn (?string $name) => 'fa ' . preg_replace('/^fa[sbrl]? /', '', $name ?: 'fa-circle-o');
@endphp
@if (count($base) + $featureTabs->count() > 1)
    <x-panel.tabs :label="$label">
        @foreach ($base as $key => $tab)
            <x-panel.tab :href="$href($key)" :icon="$icon($tab['icon'] ?? null)" :active="$active === $key">{{ $tab['label'] }}</x-panel.tab>
        @endforeach
        @foreach ($featureTabs as $key => $tab)
            <x-panel.tab :href="$href($key)" :icon="$icon($tab['icon'] ?? null)" :active="$active === $key">{{ __($tab['label']) }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>
@endif
@if ($featureTabs->has($active))
    @include($featureTabs[$active]['view'], $featureTabs[$active]['view_data'] ?? [])
@elseif (! empty($base[$active]['view']))
    @include($base[$active]['view'], $base[$active]['view_data'] ?? [])
@else
    {{ $slot }}
@endif
