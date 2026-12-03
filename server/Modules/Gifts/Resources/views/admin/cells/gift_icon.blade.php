{{-- The icon cell of a gift in the gifts grid; a music gift wears the kit corner badge. $image is the media markup of the icon. --}}
<div class="pnl-rel">
    {!! $image !!}
    @if ($music)
        <x-panel.badge variant="corner" tone="accent"><i class="fa fa-music" aria-hidden="true"></i><span class="pnl-sr">{{ __('Music Gift') }}</span></x-panel.badge>
    @endif
</div>
