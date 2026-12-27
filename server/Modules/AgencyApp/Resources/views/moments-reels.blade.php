@php
    $moment = $extras['moment'] ?? [];
    $reel   = $extras['reel'] ?? [];
@endphp

<x-panel.detail-list columns="2" :items="[
    [__('Moments') . ' - ' . __('Uploads'), $moment['upload'] ?? '-', 'number'],
    [__('Moments') . ' - ' . __('Likes'), $moment['likes'] ?? '-', 'number'],
    [__('Moments') . ' - ' . __('Comments'), $moment['comments'] ?? '-', 'number'],
    [__('Reels') . ' - ' . __('Uploads'), $reel['upload'] ?? '-', 'number'],
    [__('Reels') . ' - ' . __('Likes'), $reel['likes'] ?? '-', 'number'],
    [__('Reels') . ' - ' . __('Comments'), $reel['comments'] ?? '-', 'number'],
]" />
