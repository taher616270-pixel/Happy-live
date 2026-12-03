{{-- A form in steps (docs/PANEL-UI-KIT.md): the strip that shows where the person is - numbered steps, done ones ticked, the current one marked.
     steps: [[label, hint?, pane?]] or a list of labels; current: the 1-based step now (0: none is under way, the steps are a list to follow). stacked: one step under the other, the text wrapped in full (instructions to read, not a strip to watch). Without panes the strip only shows progress (a server that renders
     one step per request). With a pane id per step the kit's script shows that pane and hides the others: the buttons marked data-steps-next and
     data-steps-back (anywhere inside the same .pnl-stepsform, or the form that holds the strip) move between them, and a step that is done can be
     clicked to go back. The panes are the page's own: <div id="..." data-step-pane>. --}}
@props(['steps' => [], 'current' => 1, 'label' => null, 'stacked' => false])
@php
    $items = array_values(array_map(fn ($s) => is_array($s) ? array_values($s) + [null, null, null] : [$s, null, null], (array) $steps));
    $current = max(0, min(count($items) ?: 1, (int) $current));
    $live = collect($items)->contains(fn ($s) => ($s[2] ?? null) !== null);
@endphp
<ol {{ $attributes->class(['pnl-steps', 'pnl-steps--stacked' => (bool) $stacked])->merge(['aria-label' => $label ?? __('Steps'), 'data-steps' => $live ? '' : null]) }}>
    @foreach ($items as $i => $step)
        @php $n = $i + 1; $state = $n < $current ? 'is-done' : ($n === $current ? 'is-current' : ''); @endphp
        <li class="pnl-steps__item {{ $state }}" @if ($n === $current) aria-current="step" @endif @if ($step[2]) data-step-for="{{ $step[2] }}" @endif>
            <span class="pnl-steps__dot">@if ($n < $current)<i class="fa fa-check" aria-hidden="true"></i>@else{{ $n }}@endif</span>
            <span class="pnl-steps__text"><b>{{ $step[0] }}</b>@if ($step[1])<small>{{ $step[1] }}</small>@endif</span>
        </li>
    @endforeach
</ol>
