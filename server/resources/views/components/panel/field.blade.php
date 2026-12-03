{{-- One field of a panel form (docs/PANEL-UI-KIT.md): label (for = the control's id), required mark, the control in the
     slot (<input class="pnl-input">, <select class="pnl-select"> inside .pnl-selectwrap, <textarea class="pnl-textarea">),
     a hint right under the label (title and description stay together, then the control), and the error under the control (red, with an icon, and the frame turns red too) when there is one. span fills
     both columns of the grid; hideLabel keeps the label for screen readers only (a field inside a table row). --}}
@props(['label', 'for' => null, 'hint' => null, 'error' => null, 'required' => false, 'span' => false, 'hideLabel' => false])
<div {{ $attributes->class(['pnl-field', 'span-2' => (bool) $span, 'is-error' => $error !== null && $error !== '']) }}>
    @if (($label !== null && $label !== '') || ($hint !== null && $hint !== ''))
        <div class="pnl-field__head">
            @if ($label !== null && $label !== '')
                <label @class(['pnl-label', 'pnl-sr' => $hideLabel]) @if ($for) for="{{ $for }}" @endif>{{ $label }}@if ($required)<span class="req" aria-hidden="true">*</span>@endif</label>
            @endif
            @if ($hint !== null && $hint !== '')
                <span class="pnl-hint" @if ($for) id="{{ $for }}-hint" @endif>{{ $hint }}</span>
            @endif
        </div>
    @endif
    {{ $slot }}
    @if ($error !== null && $error !== '')
        <span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ $error }}</span>
    @endif
</div>
