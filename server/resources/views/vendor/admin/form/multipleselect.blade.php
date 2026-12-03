{{-- A multiple select of a laravel-admin form (form engine): the kit field around it; the picker shows the chosen values as kit tags. --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); @endphp
<x-panel.field :label="$kit['label']" :for="$kit['for']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :hide-label="$kit['hideLabel']">
    <div class="pnl-selectwrap pnl-selectwrap--picker">
        <select class="pnl-select {{ $class }}" id="{{ $id }}" name="{{ $name }}[]" multiple="multiple" data-placeholder="{{ $placeholder === trans('admin.input') . ' ' . $label ? __('Choose') : $placeholder }}" {!! $attributes !!}>
            @foreach ($options as $select => $option)
                <option value="{{ $select }}" @selected(in_array($select, (array) old($column, $value)))>{{ $option }}</option>
            @endforeach
        </select>
    </div>
    <input type="hidden" name="{{ $name }}[]" />
</x-panel.field>
