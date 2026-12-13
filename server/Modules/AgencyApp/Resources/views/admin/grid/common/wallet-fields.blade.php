<x-panel.tabs :label="__('users wallet')">
    <x-panel.tab href="?name=users" :active="request()->name == 'users' || request()->name == null">{{ __('users wallet') }}</x-panel.tab>
    <x-panel.tab href="?name=agencies" :active="request()->name == 'agencies'">{{ __('agencies wallet') }}</x-panel.tab>
</x-panel.tabs>
