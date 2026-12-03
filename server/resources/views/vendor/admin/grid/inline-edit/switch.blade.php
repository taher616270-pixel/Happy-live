{{-- $grid->column(...)->switch($states) on the kit (audit K1): every grid on/off column is drawn by laravel-admin's SwitchDisplay through this view, so the
     kit switch is here and no module changes. panel-kit.js [data-ajax-toggle] saves it with the engine's own inline edit (POST, _method=PUT, _edit_inline,
     the field's payload name = the value the page gave for on / off). No script per cell. $label is the row's label in a switchGroup; without it panel-kit.js names the switch after its column (the cell's data-label). --}}
@php
    $__url = rtrim((string) $resource, '/') . '/' . rawurlencode((string) $key);
    $__label = trim((string) ($label ?? '')) !== '' ? (string) $label : (string) ($states['on']['text'] ?? '');
@endphp
<label class="pnl-switch" @if (($states['on']['text'] ?? '') !== '' || ($states['off']['text'] ?? '') !== '') title="{{ $checked ? $states['on']['text'] : $states['off']['text'] }}" @endif>
    <input type="checkbox" role="switch" data-ajax-toggle data-url="{{ $__url }}" data-method="POST" data-field="{{ $name }}"
        data-on="{{ $states['on']['value'] }}" data-off="{{ $states['off']['value'] }}" data-params='{"_method":"PUT","_edit_inline":1}'
        data-error="{{ __('Something went wrong') }}" aria-label="{{ $__label }}" @if (trim((string) ($label ?? '')) === '') data-name-from-cell @endif {{ $checked }}>
    <i aria-hidden="true"></i>
</label>
