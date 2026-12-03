{{-- A read-only value of a laravel-admin form (form engine): shown as text in the field's place (sunken, copyable), not a box. The value is the
     screen's own (a closure may build markup), as laravel-admin prints it. --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); @endphp
<x-panel.field :label="$kit['label']" :hint="$kit['hint']" :hide-label="$kit['hideLabel']">
    <div class="pnl-readonly">{!! $value !!}</div>
</x-panel.field>
