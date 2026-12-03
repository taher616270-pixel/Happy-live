{{-- The Export button of a grid (laravel-admin draws a Bootstrap split button with a caret; the panel draws the kit's menu): the whole list, the page you are on, or
     the rows you ticked (panel-kit.js fills __rows__ from the grid's selection). --}}
<x-panel.menu :label="trans('admin.export')">
    <x-slot:trigger>
        <button type="button" class="pnl-btn pnl-btn--secondary pnl-btn--sm" aria-haspopup="menu" aria-expanded="false"><i class="fa fa-download" aria-hidden="true"></i><span>{{ trans('admin.export') }}</span><i class="fa fa-angle-down" aria-hidden="true"></i></button>
    </x-slot:trigger>
    <a href="{{ $grid->getExportUrl('all') }}" target="_blank" rel="noopener">{{ trans('admin.all') }}</a>
    <a href="{{ $grid->getExportUrl('page', request('page', 1)) }}" target="_blank" rel="noopener">{{ trans('admin.current_page') }}</a>
    <a href="{{ $grid->getExportUrl('selected', '__rows__') }}" target="_blank" rel="noopener" data-export-selected>{{ trans('admin.selected_rows') }}</a>
</x-panel.menu>
