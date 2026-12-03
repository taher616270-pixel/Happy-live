{{-- A bar that shows how far something got (docs/PANEL-UI-KIT.md): a quota, an upload, a profile's completeness. value 0-100 (clamped); tone accent|success|
     warning|danger; label on the start side and the figure on the end side (show-value); hint under the bar (isolated, so a Latin hint keeps its order on an Arabic page: 4.2 GB of 10 GB). Not for a state without a measure: use a badge. --}}
@props(['value' => 0, 'label' => null, 'tone' => 'accent', 'hint' => null, 'showValue' => true])
@php
    $value = max(0, min(100, (float) $value));
    $tone = in_array($tone, ['accent', 'success', 'warning', 'danger'], true) ? $tone : 'accent';
@endphp
<div {{ $attributes->class(['pnl-progress', 'pnl-progress--' . $tone]) }}>
    @if ($label !== null || $showValue)
        <div class="pnl-progress__head">
            <span>{{ $label }}</span>
            @if ($showValue)<b><bdi dir="ltr">{{ rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.') }}%</bdi></b>@endif
        </div>
    @endif
    <div class="pnl-progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $value }}" @if ($label !== null) aria-label="{{ $label }}" @endif><i style="--p:{{ $value }}%"></i></div>
    @if ($hint)<small class="pnl-progress__hint"><bdi>{{ $hint }}</bdi></small>@endif
</div>
