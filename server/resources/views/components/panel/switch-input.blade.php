@props(['name', 'value' => '1', 'checked' => false, 'disabled' => false])
{{-- The panel's toggle switch (.pnl-switch in public/css/panel-kit.css) over a form checkbox: the one control every on/off column of a form-table uses --}}
<label class="pnl-switch">
    <input {{ $attributes }} type="checkbox" name="{{ $name }}" value="{{ $value }}" role="switch" @checked($checked) @disabled($disabled)>
    <i aria-hidden="true"></i>
</label>
