{{-- The page of a privilege that carries a text instead of products: its picture and its text (OvipGiftTapController). $image is the picture's html, $text the plain text. --}}
<div class="pnl-row-c">
    {!! $image !!}
    <x-panel.card><strong>{{ $text }}</strong></x-panel.card>
</div>
