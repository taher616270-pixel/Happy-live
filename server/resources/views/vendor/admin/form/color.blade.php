{{-- `$form->color()` of a laravel-admin form (App\Admin\Fields\Color): the kit's colour input, HEX first (resources/views/components/panel/color-input.blade.php). --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); @endphp
<x-panel.field :label="$kit['label']" :for="$kit['for']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :hide-label="$kit['hideLabel']">
    <x-panel.color-input :name="$name" :id="$id" :value="old($column, $value)" :required="$kit['required']" />
</x-panel.field>
