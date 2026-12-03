{{-- Radio buttons of a laravel-admin form (form engine): the kit choices, inline. --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); $current = old($column, $value); @endphp
<x-panel.field :label="$kit['label']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :hide-label="$kit['hideLabel']" span>
    <div class="pnl-choices" role="radiogroup" id="{{ $id }}">
        @foreach ($options as $option => $optionLabel)
            <label class="pnl-choice"><input type="radio" name="{{ $name }}" value="{{ $option }}" class="{{ $class }}" @checked($option == $current || ($value === null && in_array($optionLabel, $checked))) {!! $attributes !!} /><span>{{ $optionLabel }}</span></label>
        @endforeach
    </div>
</x-panel.field>
