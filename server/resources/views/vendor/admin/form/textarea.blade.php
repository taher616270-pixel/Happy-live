{{-- A textarea of a laravel-admin form (form engine): pnl-textarea across both columns. --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); @endphp
<x-panel.field :label="$kit['label']" :for="$kit['for']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :hide-label="$kit['hideLabel']" span>
    <textarea name="{{ $name }}" class="pnl-textarea {{ $class }}" rows="3" @if ($placeholder !== trans('admin.input') . ' ' . $label) placeholder="{{ $placeholder }}" @endif {!! $attributes !!}>{{ old($column, $value) }}</textarea>
    {!! $append !!}
</x-panel.field>
