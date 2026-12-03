{{-- A page that writes something and shows how it will look (docs/PANEL-UI-KIT.md): the form's cards in the default slot and, beside them, the "aside"
     slot (a preview, a summary) that stays in view while the page scrolls. Under 1100px the aside goes below the cards. --}}
<div {{ $attributes->class(['pnl-compose']) }}>
    <div class="pnl-compose__main">{{ $slot }}</div>
    @isset($aside)
        <aside class="pnl-compose__aside">{{ $aside }}</aside>
    @endisset
</div>
