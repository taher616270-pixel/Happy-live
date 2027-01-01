{{-- A price with the coin picture (the level grid). --}}
<span class="pnl-row-c pnl-row-c--tight">
    <bdi dir="ltr" class="pnl-num">{{ number_format((float) $price) }}</bdi>
    <img src="{{ asset('images/coin.jpg') }}" alt="" aria-hidden="true" width="20" height="20">
</span>
