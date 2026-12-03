@php
    // issue 714: one tab per store kind (the owner's order) and "All"; a tab keeps the filters and drops the page
    $kept = request()->except(['page', '_pjax']);
    $tabs = [[
        'name' => __('All'),
        'url' => url('admin/wares') . ($kept && array_diff_key($kept, ['type' => 1]) ? '?' . http_build_query(array_diff_key($kept, ['type' => 1])) : ''),
        'active' => ! is_numeric(request('type')),
    ]];
    foreach ($types as $id => $name) {
        $tabs[] = [
            'name' => $name,
            'url' => url('admin/wares') . '?' . http_build_query(array_merge($kept, ['type' => $id])),
            'active' => is_numeric(request('type')) && (int) request('type') === (int) $id,
        ];
    }
@endphp
@include('panel.partials.pill-tab-strip', ['tabs' => $tabs])
