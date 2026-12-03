<x-panel.card :title="__('events::admin.Labels')">
    <x-panel.tabs :label="__('events::admin.Labels')">
        @foreach (\Modules\Events\Support\EventReportTabs::all() as $tabName => $tab)
            <x-panel.tab href="?name={{ $tabName }}" :active="request()->name == $tabName || ($loop->first && request()->name == null)">{{ __($tab['label']) }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>
</x-panel.card>
