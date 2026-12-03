{{-- The panel's avatar (docs/PANEL-UI-KIT.md, design: the panel kit): the picture when there is one, otherwise the first letter of the name on one of
     eight fills taken from the name (the same person is always the same colour). size xs 24 | md 36 | lg 56 | xl 80. --}}
@props(['src' => null, 'name' => '', 'size' => 'md', 'alt' => ''])
@php
    $size = in_array($size, ['xs', 'lg', 'xl'], true) ? $size : ($size === 'sm' ? 'xs' : 'md');
    $name = trim((string) $name);
    $letter = $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : '?';
    $fill = 1 + (crc32($name) % 8);
@endphp
<span {{ $attributes->class(['pnl-av', 'pnl-av--' . $size => $size !== 'md', 'pnl-av--c' . $fill]) }} @if ($alt !== '') role="img" aria-label="{{ $alt }}" @else aria-hidden="true" @endif data-l="{{ $letter }}">@if ($src)<img src="{{ $src }}" alt="" loading="lazy" onerror="this.parentNode.classList.add('pnl-av--none');this.replaceWith(document.createTextNode(this.parentNode.dataset.l))">@else{{ $letter }}@endif</span>
