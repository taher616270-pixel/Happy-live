{{-- The target settings: what the target is measured and settled with. The system, the levels and the unit are each a page of
     their own (agency-target-system, agency-target-levels, agency-target-units). Everything comes from the kit; no colour, no inline style. --}}
@php
    // the period window is the levels system's (the unit system has none), so its tab shows only while the levels are live
    $sections = [];
    if (! $unitsAreLive) {
        $sections['target_period'] = __('agency_target_period_label');
    }
    $sections += [
        'user_days' => __('Achieved Day Calculation'),
        'PercentageTarget' => __('Percentage target'),
        'remaining_diamonds' => __('excess_diamonds_over_target'),
    ];
    $openSection = array_key_exists($tab, $sections) ? $tab : array_key_first($sections);
    $updateUrl = route('admin.app.settings.update');
    $formErrors = $errors->first('msg') ?: null;
@endphp

<div class="pnl-settings">
    <x-panel.page-head :title="__('agency_target_settings_title')" :description="__('agency_target_settings_measure_description')" />

    <x-panel.tabs :label="__('agency_target_settings_title')">
        @foreach ($sections as $key => $label)
            <x-panel.tab :pane="$key" :active="$openSection === $key">{{ $label }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>

    @include('targets::partials.agency_target_measure_tabs')
</div>
