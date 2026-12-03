{{-- The button that opens the kit's colour picker (docs/PANEL-UI-KIT.md): used inside <x-panel.color-input> and <x-panel.color-field>, never alone. value = the colour it starts on;
     the texts of the picker are said here so public/js/panel-kit.js speaks the panel language. --}}
@props(['value' => ''])
<button type="button" class="pnl-color__pick" data-color-pick data-value="{{ $value }}" aria-label="{{ __('Pick a colour') }}" aria-haspopup="dialog" data-t-pick="{{ __('Pick a colour') }}" data-t-hex="{{ __('HEX colour code') }}" data-t-hue="{{ __('Hue') }}" data-t-eye="{{ __('Pick a colour from the screen') }}" data-t-done="{{ __('Done') }}" data-t-bad="{{ __('validation.panel_hex_color') }}"></button>
