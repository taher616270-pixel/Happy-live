@props(['ban'])
@php
    $full = in_array($ban->type, ['normal', 'device'], true);
@endphp
<x-panel.badge :tone="$full ? 'danger' : 'warning'">{{ \App\Support\BanView::typeLabel($ban) }}</x-panel.badge>
