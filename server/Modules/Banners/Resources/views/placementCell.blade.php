<div class="pnl-stack pnl-text-center">
    <label class="pnl-switch">
        <input type="checkbox" class="display-switch" data-home-carousel-id="{{ $carouselId }}" data-display-type="{{ $type }}" data-id="{{ $displayId }}" @checked($on)>
        <i aria-hidden="true"></i>
    </label>
    <small class="pnl-hint">{{ $remaining }} <i class="fa fa-clock-o"></i></small>
</div>
