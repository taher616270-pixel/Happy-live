{{-- A switch of a laravel-admin form (form engine, App\Admin\Fields\SwitchField): the kit switch row; the hidden input carries on / off, which the
     field turns back into the state's value (SwitchField::prepare). --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); $on = old($column, $value) == 'on'; @endphp
<div @class(['pnl-switchrow', 'pnl-field', 'is-error' => $kit['error']])>
    <div>
        <label class="pnl-switchrow__t" for="{{ $id }}">{{ $kit['label'] }}@if ($kit['required'])<span class="req" aria-hidden="true">*</span>@endif</label>
        @if ($kit['hint'])<div class="pnl-switchrow__d" id="{{ $id }}-d">{{ $kit['hint'] }}</div>@endif
        @if ($kit['error'])<span class="pnl-error" id="{{ $id }}-e" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ $kit['error'] }}</span>@endif
    </div>
    <label class="pnl-switch"><input type="checkbox" id="{{ $id }}" class="{{ $class }} la_checkbox" data-switch role="switch" @checked($on) @if ($kit['error']) aria-invalid="true" @endif @if ($kit['hint'] || $kit['error']) aria-describedby="{{ trim(($kit['hint'] ? $id.'-d ' : '').($kit['error'] ? $id.'-e' : '')) }}" @endif {!! $attributes !!} /><i></i></label>
    <input type="hidden" class="{{ $class }}" name="{{ $name }}" value="{{ $on ? 'on' : 'off' }}" />
</div>
