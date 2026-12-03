{{-- A colour (docs/PANEL-UI-KIT.md, design: the panel kit, color-file-fields/SPEC.md): a swatch that opens the kit's picker (HEX first, not the browser's RGB one), the hex in a mono LTR input
     (#RGB or #RRGGBB), a button preview, preset dots (presets = [hex => name], from the product palette the page passes) and the contrast verdict
     every colour that carries text must show: the light text when it reaches 4.5:1, otherwise the dark text (said so, with both ratios), otherwise an error.
     The two texts are the palette's own (App\Support\PanelTheme::textOnFill: the text-on-colour role and the text colour of Settings > App colors), the
     verdict is App\Admin\Support\AccentButton::verdict() over them, and public/js/panel-kit.js keeps it live from the data-light / data-dark the field
     prints; its sentences come from here so the script speaks the panel language. The colour itself is the only inline value (--c).
     contrast=false for a colour that carries no text (a page, a border, a gradient stop): no button preview and no verdict. placeholder = the
     colour used while the field is empty. Without a label the input takes no id (a repeated row, e.g. a gradient stop) and is named by label-for.
     alpha=true: the value may carry transparency, #AARRGGBB (the alpha byte first, as the apps read it; #RGB and #RRGGBB stay valid, meaning opaque). The swatch and a
     preview strip are drawn over a chequered ground so the transparency can be seen, the picker changes the colour and keeps the alpha typed, and there is no contrast
     verdict (a translucent colour has no fixed ratio): contrast is ignored. Default false: the field is exactly as before (#RGB / #RRGGBB, 7 characters). --}}
@props(['name', 'id' => null, 'value' => null, 'label' => null, 'presets' => [], 'hint' => null, 'error' => null, 'required' => false, 'contrast' => true, 'placeholder' => null, 'labelFor' => null, 'alpha' => false])
@php
    $id ??= ($label !== null && $label !== '') ? 'color-' . preg_replace('/[^a-z0-9_-]+/i', '-', $name) : null;
    $contrast = $contrast && ! $alpha;
    $hex = \App\Admin\Support\AccentButton::longHex((string) $value);
    $valid = \App\Admin\Support\AccentButton::isColour($hex);
    $texts = $contrast ? \App\Support\PanelTheme::textOnFill() : null;   // only a field that shows the verdict needs the palette
    $verdict = $contrast && $valid ? \App\Admin\Support\AccentButton::verdict($hex, $texts) : null;
    $argb = $alpha && preg_match('/^#([0-9a-f]{2})([0-9a-f]{6})$/i', $hex, $am) ? $am : null;   // #AARRGGBB -> [_, AA, RRGGBB]
    $invalid = $hex !== '' && ($alpha ? ($argb === null && ! preg_match('/^#[0-9a-f]{6}$/i', $hex)) : ! $valid);
    $solid = $alpha && ! $invalid && $hex !== '' ? '#' . ($argb ? $argb[2] : substr($hex, 1)) : '';
    $css = $solid !== '' ? $solid . ($argb ? $argb[1] : '') : '';   // CSS reads the alpha last: #RRGGBBAA
    $words = [
        'pass' => __('White text on the button: passes'),
        'dark' => __('Dark text is used automatically (white would be :ratio:1)'),
        'fail' => __('Text cannot be read on this colour, change it'),
        'invalid' => __('The colour is not valid'),
    ];
    [$tone, $ratio, $sentence] = match (true) {
        $verdict === null => ['neutral', null, $invalid ? $words['invalid'] : null],
        $verdict['text'] === 'light' => ['success', $verdict['light'], $words['pass']],
        $verdict['text'] === 'dark' => ['warning', $verdict['dark'], str_replace(':ratio', (string) $verdict['light'], $words['dark'])],
        default => ['danger', max($verdict['light'], $verdict['dark']), $words['fail']],
    };
@endphp
<div {{ $attributes->class(['pnl-field', 'pnl-color', 'is-error' => $invalid || ($error !== null && $error !== '')]) }} data-color-field @if ($alpha) data-alpha @endif @if ($contrast) data-dark="{{ $texts['dark'] }}" data-light="{{ $texts['light'] }}" @endif data-words="{{ json_encode($words, JSON_UNESCAPED_UNICODE) }}">
    @if ($label !== null && $label !== '')
        <label class="pnl-label" for="{{ $id }}">{{ $label }}@if ($required)<span class="req" aria-hidden="true">*</span>@endif</label>
    @endif
    <div class="pnl-color__row">
        @php
            $shown = $alpha ? $css : ($valid ? $hex : \App\Admin\Support\AccentButton::longHex((string) $placeholder));
            $picked = $alpha ? ($solid !== '' ? $solid : '') : $shown;
        @endphp
        <span class="pnl-color__swatch{{ $alpha ? ' pnl-color__swatch--alpha' : '' }}" @if ($shown !== '') style="--c:{{ $shown }}" @endif><x-panel.color-pick :value="$picked" /></span>
        <input type="text" class="pnl-input pnl-color__hex @if ($invalid) is-invalid @endif" @if ($id) id="{{ $id }}" @endif name="{{ $name }}" value="{{ $value }}" dir="ltr" data-hex-input maxlength="{{ $alpha ? 9 : 7 }}" spellcheck="false" autocomplete="off" @if ($placeholder) placeholder="{{ $placeholder }}" @endif @if ($labelFor) aria-label="{{ $labelFor }}" @endif @if ($required) required @endif>
        {{ $slot }}
        @if ($alpha)
            <span class="pnl-color__alpha" @if ($css !== '') style="--c:{{ $css }}" @endif aria-hidden="true"></span>
        @endif
        @if ($contrast)
            <span class="pnl-color__preview" @if ($verdict) style="--c:{{ $hex }};--on:{{ $verdict['on'] ?? $texts['light'] }}" @endif>{{ __('Button') }}</span>
        @endif
    </div>
    @if ($presets)
        <div class="pnl-color__presets">
            @foreach ($presets as $preset => $presetName)
                <button type="button" style="--c:{{ $preset }}" data-color="{{ $preset }}" aria-pressed="{{ strcasecmp(\App\Admin\Support\AccentButton::longHex($preset), $hex) === 0 ? 'true' : 'false' }}" aria-label="{{ $presetName }}"></button>
            @endforeach
        </div>
    @endif
    @if ($contrast)
        <div class="pnl-color__verdict" aria-live="polite" @if ($sentence === null) hidden @endif>
            <span class="pnl-badge pnl-badge--{{ $tone }}" @if ($ratio === null) hidden @endif><bdi dir="ltr">{{ $ratio !== null ? $ratio . ':1' : '' }}</bdi></span><span>{{ $sentence }}</span>
        </div>
    @elseif ($invalid)
        <span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ $words['invalid'] }}</span>
    @endif
    @if ($hint !== null && $hint !== '')
        <span class="pnl-hint">{{ $hint }}</span>
    @endif
    @if ($error !== null && $error !== '')
        <span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ $error }}</span>
    @endif
</div>
