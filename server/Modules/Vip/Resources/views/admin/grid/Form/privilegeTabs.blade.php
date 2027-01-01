{{-- The privilege types of an OVip (kit): a warning that links to the level's edit page when no type exists yet, then the types as a strip of pill tabs. --}}
@if ($alert == true)
    <x-panel.alert tone="warning">
        {{ __('vip_alert_message') }}
        <x-panel.button size="sm" variant="primary" :href="url('admin/ovip/' . $level . '/edit')">{{ __('vip_alert_button') }}</x-panel.button>
    </x-panel.alert>
@endif
@if ($types)
    @php
        $selectedType = request()->get('type', $types->keys()->first());
        $tabs = [];
        foreach ($types as $type => $name) {
            $tabs[] = ['name' => $name, 'url' => request()->fullUrlWithQuery(['type' => $type]), 'active' => $selectedType == $type];
        }
    @endphp
    @include('panel.partials.pill-tab-strip', ['tabs' => $tabs])
@endif
