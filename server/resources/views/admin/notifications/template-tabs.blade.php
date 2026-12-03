{{-- The first split of the templates list is by feature (the base, then each installed feature that has notifications - the kit tabs, folded into rows
     when there are many); inside one, the app's notifications and the dashboard's (pill tabs). The link keeps both (?feature=&tab=). --}}
<x-panel.tabs :label="__('Features')" :wrap="true">
    @foreach ($groups as $group)
        <x-panel.tab :href="$base . '?' . http_build_query(['feature' => $group['key'], 'tab' => $tab])" :active="$group['key'] === $feature" :badge="$group['count']">{{ $group['name'] }}</x-panel.tab>
    @endforeach
</x-panel.tabs>
<x-panel.tabs variant="pill" :label="__('Notification Title')">
    <x-panel.tab :href="$base . '?' . http_build_query(['feature' => $feature, 'tab' => 'app'])" :active="$tab === 'app'" :badge="$counts['user']">{{ __('App') }}</x-panel.tab>
    <x-panel.tab :href="$base . '?' . http_build_query(['feature' => $feature, 'tab' => 'panel'])" :active="$tab === 'panel'" :badge="$counts['admin']">{{ __('Dashboard') }}</x-panel.tab>
</x-panel.tabs>
