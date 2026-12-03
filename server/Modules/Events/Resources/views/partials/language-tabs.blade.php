@php
    $languages = [
        ['code' => 'en', 'name' => 'English'],
        ['code' => 'ar', 'name' => 'العربية'],
    ];
    // the tab that opens first is the panel's own language (the admin's lan), not the first one listed
    $current = auth()->user()?->lan ?: app()->getLocale();
    $current = in_array($current, array_column($languages, 'code'), true) ? $current : $languages[0]['code'];
    $roleType = isset($type) ? $type : 'weekly_star';
    $role = \Modules\Events\Entities\GeneralRole::where("type", $roleType)->first();
@endphp

<x-panel.card :title="__('General rules')">
    <x-slot:actions>
        <x-panel.button variant="primary" :href="$role ? url('admin/general-rols/' . $role->id . '/edit') : url('admin/general-rols/create?type=' . $roleType)">
            {{ $role ? __('Edit Rule') : __('Create Rule') }}
        </x-panel.button>
    </x-slot:actions>

    <x-panel.tabs :label="__('General rules')">
        @foreach ($languages as $lang)
            <x-panel.tab :pane="'rule-tab-' . $lang['code']" :active="$lang['code'] === $current">{{ $lang['name'] }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>

    @foreach ($languages as $lang)
        <div id="rule-tab-{{ $lang['code'] }}" @if ($lang['code'] !== $current) hidden @endif>
            @if ($role != null)
                <a href="{{ url('admin/general-rols/' . $role->id . '/edit') }}">{{ $role->{'desc_' . $lang['code']} }}</a>
            @endif
        </div>
    @endforeach
</x-panel.card>
