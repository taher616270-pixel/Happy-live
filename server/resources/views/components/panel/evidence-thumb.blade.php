{{-- A proof picture (a ban's evidence, a report's screenshot): a square thumbnail that opens full size in the kit lightbox (public/js/panel-kit.js,
     [data-pnl-lightbox]); a dashed empty square when there is none. Styles: public/css/panel-kit.css (.pnl-ev). --}}
@props(['img' => null, 'size' => 48])
@php
    $__url = getImagePath($img);
@endphp
@if ($__url)
<button type="button" class="pnl-ev" style="--s:{{ (int) $size }}px" data-pnl-lightbox="{{ $__url }}" data-close-label="{{ __('Close') }}" title="{{ __('Open full size') }}" aria-label="{{ __('Open full size') }}"><img src="{{ $__url }}" alt="" loading="lazy"></button>
@else
<span class="pnl-ev pnl-ev--none" style="--s:{{ (int) $size }}px" title="{{ __('No evidence') }}">–</span>
@endif
