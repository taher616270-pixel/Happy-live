{{-- The cover of a profile (docs/PANEL-UI-KIT.md): every cover picture of the person as a carousel that fills its band - the arrows, a swipe or the dots
     move between them, the dots say which one is shown. images = a list of links (each one goes through SafeUrl; a link that is not http(s) or a path is
     dropped), alt = what the pictures are (the person's name). One picture: no arrows and no dots. None: nothing is drawn (the band keeps its plain background).
     The behaviour is in public/js/panel-kit.js (data-pnl-cover). --}}
@props(['images' => [], 'alt' => ''])
@php
    $slides = array_values(array_filter(array_map(fn ($url) => \App\Admin\Support\SafeUrl::of($url), (array) $images), fn ($url) => $url !== null && $url !== ''));
    $count = count($slides);
@endphp
@if ($count > 0)
    <div {{ $attributes->class(['pnl-cover']) }} data-pnl-cover role="group" aria-roledescription="carousel" aria-label="{{ $alt }}">
        <div class="pnl-cover__track" tabindex="0">
            @foreach ($slides as $i => $src)
                <figure class="pnl-cover__slide" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ $count }}"><img src="{{ $src }}" alt="{{ $alt }}" loading="{{ $i === 0 ? 'eager' : 'lazy' }}" draggable="false"></figure>
            @endforeach
        </div>
        @if ($count > 1)
            <button type="button" class="pnl-cover__go pnl-cover__go--prev" data-cover-go="-1" aria-disabled="true" aria-label="{{ __('Previous') }}"><i class="fa fa-chevron-left" aria-hidden="true"></i></button>
            <button type="button" class="pnl-cover__go pnl-cover__go--next" data-cover-go="1" aria-label="{{ __('Next') }}"><i class="fa fa-chevron-right" aria-hidden="true"></i></button>
            <div class="pnl-cover__dots">
                @foreach ($slides as $i => $src)
                    <button type="button" class="pnl-cover__dot{{ $i === 0 ? ' is-active' : '' }}" data-cover-dot="{{ $i }}" aria-label="{{ $i + 1 }} / {{ $count }}" @if ($i === 0) aria-current="true" @endif></button>
                @endforeach
            </div>
        @endif
    </div>
@endif
