{{-- A row of controls above a list or a form (docs/PANEL-UI-KIT.md): the slot (search, filters, tabs) and the "end" slot (actions) with the panel's one
     gap between neighbours; it wraps on a narrow screen and the end slot takes the full row under 720px. Inside a card the card's own toolbar is used. --}}
<div {{ $attributes->class(['pnl-toolbar', 'pnl-toolbar--bare']) }}>
    {{ $slot }}
    @isset($end)<div class="pnl-toolbar__end">{{ $end }}</div>@endisset
</div>
