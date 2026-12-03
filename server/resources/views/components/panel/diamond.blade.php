{{-- A diamond: the picture of its kind (user, host ... set on the feature's settings page), the stock gem until one is uploaded. See App\Admin\Support\DiamondIcon. --}}
@props(['kind' => 'user'])
{!! \App\Admin\Support\DiamondIcon::html($kind) !!}
