{{-- A number with a slider (docs/PANEL-UI-KIT.md): a percentage or a strength the admin drags or types. The number is what posts (full precision); the slider
     and the number follow each other (public/js/panel-kit.js, [data-range-for]). label, hint as in <x-panel::field>; name/id the number's; min max step value;
     unit a short text after the number (%). The "note" slot is a line under the control the page fills by script (a live ceiling). --}}
@props(['label', 'name', 'id', 'min' => 0, 'max' => 100, 'step' => 1, 'value' => 0, 'unit' => null, 'hint' => null])
<x-panel.field :label="$label" :for="$id" :hint="$hint">
    <div class="pnl-rangefield">
        <input type="range" class="pnl-range" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" value="{{ $value }}" data-range-for="{{ $id }}" aria-label="{{ $label }}">
        <div class="pnl-rangefield__num">
            <input type="text" inputmode="{{ (string) (int) $step === (string) $step ? 'numeric' : 'decimal' }}" autocomplete="off" data-numeric class="pnl-input" id="{{ $id }}" name="{{ $name }}" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" value="{{ $value }}" dir="ltr">
            @if ($unit)<span class="pnl-hint">{{ $unit }}</span>@endif
        </div>
    </div>
    @isset($note)<div class="pnl-hint">{{ $note }}</div>@endisset
</x-panel.field>
