{{-- The target system ("choose the system from one place"): the levels or the units, nothing else. A switch asks once more in
     the kit's dialog when it closes open windows. Everything comes from the kit; no colour, no inline style. --}}
@php
    $selected = old('target_system', $liveSystem);
    $errorItems = [];
    foreach ($errors->keys() as $key) {
        $errorItems[] = ['message' => $errors->first($key), 'target' => str_replace('.', '-', $key)];
    }
@endphp

<div class="pnl-settings">
    <x-panel.page-head :title="__('agency_target_system_title')" :description="__('agency_target_system_description')" />

    <form method="POST" action="{{ admin_url('agency-target-system') }}" id="agency_target_system_form" class="pnl-form" data-live-system="{{ $liveSystem }}">
        @csrf

        @if (session('agency_target_saved'))
            <x-panel.alert tone="success">{{ session('agency_target_saved') }}</x-panel.alert>
        @endif
        @if ($errorItems !== [])
            <x-panel.error-summary :items="$errorItems" />
        @endif

        <x-panel.form-section :title="__('agency_target_settings_active_system')" :description="__('agency_target_settings_active_system_help')" icon="fa fa-sliders" columns="1">
            <div class="pnl-choices pnl-choices--cards" role="radiogroup">
                <x-panel.option-card name="target_system" value="levels" :title="__('agency_target_settings_system_levels')" :description="__('agency_target_settings_system_levels_help')" :checked="$selected === 'levels'" icon="fa fa-signal" />
                <x-panel.option-card name="target_system" value="units" :title="__('agency_target_settings_system_units')" :description="__('agency_target_settings_system_units_help')" :checked="$selected === 'units'" icon="fa fa-cubes" />
            </div>

            {{-- what each system pays with, set on its own page --}}
            <div class="pnl-actions">
                <x-panel.button variant="secondary" size="sm" icon="fa fa-signal" :href="admin_url('agency-target-levels')">{{ __('agency_target_levels_title') }}{{ $ladderInForce ? '' : ' · ' . __('agency_target_not_set') }}</x-panel.button>
                <x-panel.button variant="secondary" size="sm" icon="fa fa-cubes" :href="admin_url('agency-target-units')">{{ __('agency_target_units_title') }}{{ $unitPriceInForce ? '' : ' · ' . __('agency_target_not_set') }}</x-panel.button>
            </div>

            {{-- shown only while the choice differs from the live one; the dialog on save asks once more --}}
            <x-panel.alert tone="warning" id="agency_target_switch_notice" :hidden="$selected === $liveSystem">{{ __('agency_target_settings_switch_warning') }}</x-panel.alert>

            @if ($hostsClosedOnSwitch > 0)
                <input type="hidden" name="{{ \Modules\Targets\Http\Controllers\Admin\AgencyTargetSystemController::CONFIRM_SWITCH }}" id="agency_target_confirm_switch" value="">
            @endif
        </x-panel.form-section>

        <x-panel.save-bar :more="false" attached :cancel="admin_url('agency-target-system')" />
    </form>
</div>

<x-panel.modal id="agency_target_switch_modal" variant="confirm" tone="warning" :title="__('agency_target_settings_switch_title')">
    <p id="agency_target_switch_text">{{ __('agency_target_settings_switch_warning') }}</p>
    <x-slot:foot>
        <x-panel.button variant="secondary" data-modal-close>{{ __('Cancel') }}</x-panel.button>
        <x-panel.button variant="primary" icon="fa fa-exchange" id="agency_target_switch_go">{{ __('agency_target_settings_switch_and_save') }}</x-panel.button>
    </x-slot:foot>
</x-panel.modal>

<script>
(function () {
    var form = document.getElementById('agency_target_system_form');
    if (!form) return;
    var live = form.getAttribute('data-live-system');
    var notice = document.getElementById('agency_target_switch_notice');
    var confirmField = document.getElementById('agency_target_confirm_switch');
    function chosen() { var r = form.querySelector('input[name="target_system"]:checked'); return r ? r.value : live; }
    function syncNotice() { if (notice) notice.hidden = chosen() === live; }
    form.addEventListener('change', function (e) { if (e.target.name === 'target_system') syncNotice(); });
    var go = document.getElementById('agency_target_switch_go');
    var confirmed = false;
    form.addEventListener('submit', function (e) {
        if (chosen() === live || confirmed) return;
        e.preventDefault();
        if (window.adminModal) window.adminModal.open('agency_target_switch_modal');
    });
    if (go) go.addEventListener('click', function () {
        confirmed = true;
        if (confirmField) confirmField.value = '1';
        if (window.adminModal) window.adminModal.close('agency_target_switch_modal');
        form.requestSubmit ? form.requestSubmit() : form.submit();
    });
    syncNotice();
})();
</script>
