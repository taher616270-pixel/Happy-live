{{-- The error line of a laravel-admin field view the form engine has not redrawn (a feature's own field): the kit error. --}}
@php $message = \App\Admin\Form\KitField::error($errors ?? null, $errorKey ?? ($column ?? null)); @endphp
@if ($message !== null)
    <span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ $message }}</span>
@endif
