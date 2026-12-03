{{-- The panel's badge (docs/PANEL-UI-KIT.md). Styles: public/css/panel-kit.css (.pnl-badge).
     tone: neutral|accent|success|danger|warning|info. dot: a status dot before the text. variant: pill (default), overlay
     (a count pinned to a corner of an avatar), corner (a label pinned to a card's corner). href makes it a link. --}}
@props(['tone' => 'neutral', 'variant' => 'pill', 'dot' => false, 'href' => null])
@php $href = \App\Admin\Support\SafeUrl::of($href); @endphp
@php
    $tones = ['neutral', 'accent', 'success', 'danger', 'warning', 'info'];
    $tone = in_array($tone, $tones, true) ? $tone : 'neutral';
    $variant = in_array($variant, ['overlay', 'corner'], true) ? $variant : 'pill';
    $classes = ['pnl-badge', 'pnl-badge--' . $tone, 'pnl-badge--dot' => (bool) $dot, 'pnl-badge--overlay' => $variant === 'overlay', 'pnl-badge--corner' => $variant === 'corner'];
@endphp
@if ($href)
<a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
<span {{ $attributes->class($classes) }}>{{ $slot }}</span>
@endif
