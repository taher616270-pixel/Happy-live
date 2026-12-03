{{-- A number of a laravel-admin form (form engine, App\Admin\Fields\Number): the kit stepper, minus / the value / plus (public/js/panel-kit.js keeps
     it inside min and max). --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); @endphp
<x-panel.field :label="$kit['label']" :for="$kit['for']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :hide-label="$kit['hideLabel']">
    <div class="pnl-stepper">
        <button type="button" data-step="-1" aria-label="{{ __('Decrease') }}">−</button>
        <input {!! \App\Admin\Form\KitField::attrs($attributes, 'pnl-stepper__input', $label) !!} inputmode="decimal" autocomplete="off" data-numeric />
        <button type="button" data-step="1" aria-label="{{ __('Increase') }}">+</button>
    </div>
</x-panel.field>
