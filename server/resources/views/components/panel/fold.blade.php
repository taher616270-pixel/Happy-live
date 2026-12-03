{{-- A row that opens to show its fields (docs/PANEL-UI-KIT.md): a native <details>, the title in the summary, the slot as the body. open: starts open. --}}
@props(['title', 'open' => false])
<details {{ $attributes->class(['pnl-fold']) }} @if ($open) open @endif>
    <summary>{{ $title }}</summary>
    <div class="pnl-fold__body">{{ $slot }}</div>
</details>
