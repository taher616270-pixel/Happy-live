{{-- My notification settings (kit): one card per source of the panel's notifications (the base, then each installed feature), a switch row per type,
     the save bar. What is switched off is not pushed to this person's devices and is not in their bell; nobody else's choice changes. --}}
@if (session('status'))
    <x-panel.alert tone="success">{{ session('status') }}</x-panel.alert>
@endif
<form method="POST" action="{{ admin_url('my-notifications') }}">
    @csrf
    @forelse ($groups as $group => $types)
        <x-panel.form-section :title="$group === 'base' ? __('Panel notifications') : \App\Support\PanelLabel::text(ucwords(str_replace(['-', '_'], ' ', $group)))" :description="$loop->first ? __('Choose which notifications of the panel reach you. The ones you switch off are not sent to your devices and are not shown in your bell.') : null">
            @foreach ($types as $type)
                <x-panel.switch-item :id="'nt_' . $loop->parent->index . '_' . $loop->index" name="types[]" :value="$type['key']" :label="__($type['label'])" :description="\Illuminate\Support\Facades\Lang::has($type['label'] . '.description') ? __($type['label'] . '.description') : null" :checked="$type['enabled']" />
            @endforeach
        </x-panel.form-section>
    @empty
        <x-panel.empty>{{ __('No notifications yet') }}</x-panel.empty>
    @endforelse
    <x-panel.save-bar attached :more="false" />
</form>
