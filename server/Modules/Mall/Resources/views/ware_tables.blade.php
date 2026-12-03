@php
    $tabs = [];
    foreach ($types as $id => $name) {
        $tabs[] = ['name' => $name, 'url' => request()->fullUrlWithQuery(['type' => $id]), 'active' => request()->get('type', 4) == $id];
    }
@endphp
@include('panel.partials.pill-tab-strip', ['tabs' => $tabs])
