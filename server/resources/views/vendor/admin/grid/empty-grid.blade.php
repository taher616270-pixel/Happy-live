{{-- The empty table (App\Admin\Grid\KitEmpty): filtered -> "no results" + clear link; otherwise the screen's own words, or for a table that has a create
     button a guiding line and that button; a table with neither keeps "No data available". --}}
@php
    $__state = \App\Admin\Grid\KitEmpty::get($grid);
    $__filtered = \App\Admin\Grid\KitEmpty::isFiltered(request()->query(), $__state['ignore'] ?? []);
    $__create = \App\Admin\Grid\KitCreate::get($grid);
    $__url = $__state['url'] ?? ($grid->showCreateBtn() ? $grid->getCreateUrl() : null);
    $__label = $__state['label'] ?? trans('admin.new');
    $__guided = $__state !== null || $__create !== '' || $__url !== null;
@endphp
<tr>
    <td colspan="{{ $grid->visibleColumns()->count() }}" class="empty-grid">
        @if ($__filtered)
            <x-panel.empty variant="filtered" :clear="\App\Admin\Grid\KitEmpty::clearUrl(request()->url(), request()->query(), $__state['ignore'] ?? [])" />
        @elseif ($__guided)
            <x-panel.empty :title="$__state['title'] ?? __('Nothing here yet')">
                {{ $__state['text'] ?? __('Add the first one and it will show in this list.') }}
                @if (! empty($__state['url']) || ($__create === '' && $__url !== null))
                    @if (\App\Admin\Support\SafeUrl::of($__url) !== null)
                        <x-slot:action><x-panel.button variant="primary" icon="fa fa-plus" :href="\App\Admin\Support\SafeUrl::of($__url)">{{ $__label }}</x-panel.button></x-slot:action>
                    @endif
                @elseif ($__create !== '')
                    <x-slot:action><div class="grid-create-btn">{!! $__create !!}</div></x-slot:action>
                @endif
            </x-panel.empty>
        @else
            <x-panel.empty :title="__('No data available')" />
        @endif
    </td>
</tr>
