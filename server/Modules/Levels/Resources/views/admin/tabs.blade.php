{{-- The tabs of the VIP levels screens (kit): a strip of pill tabs. $tabs: key => label. --}}
@php
    $strip = [];
    foreach ($tabs as $key => $label) {
        $strip[] = [
            'name' => $label,
            'url' => request()->url() . '?' . http_build_query(array_merge(request()->except('tab'), ['tab' => $key])),
            'active' => request('tab') === $key || (empty(request('tab')) && $key === 'Appsender'),
        ];
    }
@endphp
@include('panel.partials.pill-tab-strip', ['tabs' => $strip])
@include('levels::admin.recalc-status')
