{{-- Checkboxes of a laravel-admin form (form engine): the kit choices; groups get a sub-heading, "all" checks the lot. --}}
@php
    $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null);
    $current = array_filter((array) old($column, $value ?? []));
    $isOn = fn ($option) => in_array($option, $current) || ($value === null && in_array($option, $checked));
@endphp
<x-panel.field :label="$kit['label']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :hide-label="$kit['hideLabel']" span>
    <div class="pnl-choicegroups" id="{{ $id }}">
        @if ($canCheckAll)
            <label class="pnl-choice"><input type="checkbox" class="{{ $checkAllClass }}" data-check-all/><span>{{ __('admin.all') }}</span></label>
        @endif
        @foreach (($groups ?: ['' => $options]) as $group => $groupOptions)
            @if ($group !== '')<div class="pnl-choicegroups__title">{{ $group }}</div>@endif
            <div class="pnl-choices" role="group">
                @foreach ($groupOptions as $option => $optionLabel)
                    <label class="pnl-choice"><input type="checkbox" name="{{ $name }}[]" value="{{ $option }}" class="{{ $class }}" @checked($isOn($option)) {!! $attributes !!} /><span>{{ $optionLabel }}</span></label>
                @endforeach
            </div>
        @endforeach
        <input type="hidden" name="{{ $name }}[]">
    </div>
</x-panel.field>
