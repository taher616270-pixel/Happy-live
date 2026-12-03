{{-- A colour as a HEX code (docs/PANEL-UI-KIT.md): the code is always in view and takes a paste (#RGB, RGB, #RRGGBB, RRGGBB), the swatch opens the kit's own picker
     (a colour square, a hue slider, the HEX field, an eyedropper where the browser has one) instead of the browser's, which starts on RGB. The two follow each other at once and
     the value that is posted is always #RRGGBB (upper case). Server side validate it with new \App\Admin\Rules\PanelHexColor(). name · id · value · placeholder · required.
     For a colour that carries text with a contrast verdict, use <x-panel.color-field>. Put it inside <x-panel.field>. --}}
@props(['name', 'id' => null, 'value' => null, 'placeholder' => null, 'required' => false])
@php
    $id = $id ?: $name;
    $hex = \App\Admin\Rules\PanelHexColor::normalize((string) old($name, $value));
    $typed = (string) old($name, $value);
@endphp
<div {{ $attributes->class(['pnl-colorinput']) }} data-color-input>
    <span class="pnl-colorinput__swatch" @if ($hex) style="--c:{{ $hex }}" @endif><x-panel.color-pick :value="$hex ?? ''" /></span>
    <input type="text" class="pnl-input pnl-colorinput__hex" id="{{ $id }}" name="{{ $name }}" value="{{ $hex ?? $typed }}" dir="ltr" maxlength="9" spellcheck="false" autocomplete="off" data-hex-input
           placeholder="{{ $placeholder ?? __('HEX colour code') }}" @required($required)>
</div>
