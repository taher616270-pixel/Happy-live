{{-- A group of radio buttons or checkboxes (docs/PANEL-UI-KIT.md, design: the panel kit, form-engine/SPEC.md): inline choices, or option cards
     when an option explains itself (cards). options = [value => label] or [value => [label, description]]; value = the checked value (a list for
     checkboxes, whose inputs are named name[]). Every label is escaped. --}}
@props(['name', 'options' => [], 'value' => null, 'type' => 'radio', 'cards' => false, 'disabled' => false])
@php
    $type = $type === 'checkbox' ? 'checkbox' : 'radio';
    $checked = array_map('strval', (array) $value);
    $inputName = $type === 'checkbox' ? $name . '[]' : $name;
@endphp
<div {{ $attributes->class(['pnl-choices', 'pnl-choices--cards' => $cards])->merge(['role' => $type === 'radio' ? 'radiogroup' : 'group']) }}>
    @foreach ($options as $optionValue => $option)
        @php [$label, $description] = is_array($option) ? $option + [null, null] : [$option, null]; @endphp
        @if ($cards)
            <x-panel.option-card :name="$inputName" :value="$optionValue" :title="$label" :description="$description" :type="$type" :checked="in_array((string) $optionValue, $checked, true)" :disabled="$disabled" />
        @else
            <label class="pnl-choice"><input type="{{ $type }}" name="{{ $inputName }}" value="{{ $optionValue }}" @checked(in_array((string) $optionValue, $checked, true)) @disabled($disabled)><span>{{ $label }}</span></label>
        @endif
    @endforeach
</div>
