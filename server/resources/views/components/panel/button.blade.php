{{-- The panel's button (docs/PANEL-UI-KIT.md). variant: primary|secondary|ghost|danger. size: default|sm|lg|icon; block fills the row.
     href makes it a link. loading shows a spinner in place of the text at the same width; disabled greys it out. --}}
@props(['variant' => 'secondary', 'size' => 'default', 'icon' => null, 'href' => null, 'type' => 'button', 'loading' => false, 'disabled' => false, 'block' => false])
@php $href = \App\Admin\Support\SafeUrl::of($href); @endphp
@php
    $variant = in_array($variant, ['primary', 'secondary', 'ghost', 'danger'], true) ? $variant : 'secondary';
    $size = in_array($size, ['sm', 'lg', 'icon'], true) ? $size : 'default';
    $classes = ['pnl-btn', 'pnl-btn--' . $variant, 'pnl-btn--sm' => $size === 'sm', 'pnl-btn--lg' => $size === 'lg', 'pnl-btn--icon' => $size === 'icon', 'pnl-btn--block' => (bool) $block, 'is-loading' => (bool) $loading];
    $inner = ($icon && ! $loading ? '<i class="' . e($icon) . '" aria-hidden="true"></i>' : '') . ($loading ? '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i>' : '') . ($size === 'icon' ? '<span class="pnl-sr">' . e(trim((string) $slot)) . '</span>' : '<span>' . trim((string) $slot) . '</span>');
@endphp
@if ($href && ! $disabled)
<a {{ $attributes->class($classes)->merge(['href' => $href]) }}>{!! $inner !!}</a>
@else
<button {{ $attributes->class($classes)->merge(['type' => $type, 'disabled' => $disabled || $loading ? 'disabled' : null, 'aria-busy' => $loading ? 'true' : null]) }}>{!! $inner !!}</button>
@endif
