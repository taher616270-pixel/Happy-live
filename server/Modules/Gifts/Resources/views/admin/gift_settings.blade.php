@php
    // Same class the Timing Settings combo section reads — bounds/defaults are
    // defined there once (Modules\Gifts\Support\GiftComboSettings) and never hard-coded
    // here, so a change to the limits never needs touching two views.
    $combo = Modules\Gifts\Support\GiftComboSettings::class;
@endphp

{{-- Standalone page (the kit): reached from its own leaf in the Gifts menu section. --}}
<x-panel.page-head :title="__('Gift settings')" :description="__('Every gift-related setting on one page: the combo, the stop switch and the platform percentage.')" />

{{-- 1) the combo: the same fields, keys, bounds and save route (admin.app.settings.update) as the Timing Settings had --}}
<form action="{{ route('admin.app.settings.update') }}" method="POST">
    @csrf
    <x-panel.form-section :title="__('Gift combo')" :description="__('How long the user waits before the gift is sent.')" icon="fas fa-gift">
        {{-- Normal gifts: a send delay --}}
        <x-panel.field :label="__('Normal gift combo (seconds)')" for="gift_combo_normal"
            :hint="__('The normal delay is the window in which sends pile up: nothing is sent while it runs, every tap raises the count and restarts the timer, and when it ends the whole batch goes at once. The ring the user sees empties over exactly the same period.')">
            <input type="text" inputmode="numeric" class="pnl-input" id="gift_combo_normal" dir="ltr"
                   name="{{ $combo::NORMAL_KEY }}"
                   value="{{ $settings[$combo::NORMAL_KEY] ?? $combo::NORMAL_DEFAULT_SECONDS }}"
                   min="{{ $combo::NORMAL_MIN_SECONDS }}" max="{{ $combo::MAX_SECONDS }}" step="1" required>
            <b class="pnl-hint">{{ __('Zero means instant sending: the gift goes with the tap, with no combo.') }}</b>
        </x-panel.field>

    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>

{{-- 1b) the gift banner: the threshold and the default strip --}}
@include('gifts::admin.banner_settings')

{{-- 2) the kill switch: it used to be on the users settings screen of the base --}}
@if ($killSwitch !== null)
    <x-panel.form-section :title="__('Stop everyone from sending gifts')" icon="fas fa-ban" :columns="1">
        @include('gifts::admin.close_open_gifts', ['stop_gifts' => $killSwitch])
    </x-panel.form-section>
@endif

{{-- the sections the add-ons of the gifts feature draw (lucky gifts): empty without them --}}
{!! $addOnSections !!}
