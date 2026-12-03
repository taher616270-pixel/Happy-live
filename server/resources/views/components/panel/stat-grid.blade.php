{{-- The grid of statistic tiles (docs/PANEL-UI-KIT.md): puts <x-panel.stat-card> items in columns that fill the row, one column under 560px.
     size sm (min 180) | md (min 230) | lg (min 300) is the narrowest a tile may get. dense: six tiles or more (a tab of figures), two columns
     on a phone with the tile tightened (padding 14, value 20, icon 32), as the design's stat-card spec says. --}}
@props(['size' => 'md', 'dense' => false])
@php $size = in_array($size, ['sm', 'lg'], true) ? $size : 'md'; @endphp
<div {{ $attributes->class(['pnl-statgrid', 'pnl-statgrid--' . $size, 'pnl-statgrid--dense' => $dense]) }}>{{ $slot }}</div>
