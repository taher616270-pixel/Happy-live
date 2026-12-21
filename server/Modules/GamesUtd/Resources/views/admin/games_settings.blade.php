{{-- Games > Games Settings: one field per number an installed feature registered. --}}
<form action="{{ route('admin.game-settings.store') }}" method="POST">
    @csrf
    <x-panel.form-section :title="__('Games Settings')" icon="fas fa-gamepad" :columns="1">
        @forelse ($fields as $f)
            <x-panel.field :label="__($f['label'])" :for="'field_' . $f['key']" :hint="$f['hint'] !== '' ? __($f['hint']) : null">
                <input type="text" inputmode="numeric" pattern="[0-9]*" data-min="{{ $f['min'] }}" id="field_{{ $f['key'] }}" name="field[{{ $f['key'] }}]" class="pnl-input" dir="ltr" value="{{ $f['value'] }}">
            </x-panel.field>
        @empty
            <x-panel.empty :title="__('No setting is registered')">{{ __('A feature that adds a setting to the games registers it here when it is installed.') }}</x-panel.empty>
        @endforelse
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>
