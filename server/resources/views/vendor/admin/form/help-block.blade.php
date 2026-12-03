{{-- The help line of a laravel-admin field view the form engine has not redrawn (a feature's own field): the kit hint. --}}
@php $hint = \App\Admin\Form\KitField::hint($help ?? null); @endphp
@if ($hint !== null)
    <span class="pnl-hint">{{ $hint }}</span>
@endif
