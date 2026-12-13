<x-panel.tabs :label="__('Host reports')">
    <x-panel.tab href="?name=users" icon="fa fa-users" :active="request('name') == 'users' || empty(request('name'))">{{ __('Host reports') }}</x-panel.tab>
    <x-panel.tab href="?name=agencies" icon="fa fa-building" :active="request('name') == 'agencies'">{{ __('agencies report') }}</x-panel.tab>
    <x-panel.tab href="?name=bd" icon="fa fa-briefcase" :active="request('name') == 'bd'">{{ __('BD report') }}</x-panel.tab>
</x-panel.tabs>
