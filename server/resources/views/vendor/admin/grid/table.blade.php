{{-- Every laravel-admin grid of the panel, on the kit's table (docs/PANEL-UI-KIT.md): a flush card, the tools in a toolbar,
     the filter under it, the rows with data-label so each row reads as a card under 720px, the count / per-page / pager in
     the card's foot. The class names laravel-admin's scripts and the tests look for (grid-box, grid-table, filter-box) stay. --}}
<div class="pnl-card pnl-card--flush grid-box">
    @php
        // the search field, the filter fields and the scopes report to GridFind while they render; the bar below is drawn from what they said
        \App\Admin\Support\GridFind::begin();
        $__tools = $grid->showTools() ? $grid->renderHeaderTools() : '';
        $__fields = $grid->renderFilter();
        $__find = \App\Admin\Support\GridFind::state();
        $__hasBar = $__find['search'] !== null || $__find['filters'] !== null;
        // a create that opens a dialog / drawer (KitCreate) sits where the create link of a form screen sits
        $__create = \App\Admin\Grid\KitCreate::get($grid);
    @endphp
    @if (isset($title) || trim((string) $__tools) !== '' || $__hasBar || $grid->showExportBtn() || $grid->showCreateBtn() || $__create !== '')
    <div class="pnl-toolbar grid-toolbar">
        @if (isset($title))
            <h3 class="pnl-card__title">{{ $title }}</h3>
        @endif
        @if (trim((string) $__tools) !== '')
            <div class="grid-toolbar__tools">{!! $__tools !!}</div>
        @endif
        @if ($__hasBar)
            @php
                $__owned = array_merge(
                    $__find['search'] ? [$__find['search']['name']] : [],
                    array_map(fn ($f) => explode('.', (string) $f->getColumn())[0], $grid->getFilter()->filters())
                );
            @endphp
            <x-panel.find
                :id="$__find['filters']['id'] ?? null"
                :action="\App\Admin\Support\GridFind::listUrl()"
                :search="$__find['search']['name'] ?? null"
                :value="$__find['search']['value'] ?? ''"
                :placeholder="$__find['search']['placeholder'] ?? null"
                :chips="$__find['chips']"
                :clear="\App\Admin\Support\GridFind::listUrl()"
                :keep="\App\Admin\Support\GridFind::kept($__owned)"
            >{!! $__fields !!}</x-panel.find>
        @endif
        <span class="pnl-toolbar__sp"></span>
        <div class="grid-toolbar__actions">
            {!! $grid->renderColumnSelector() !!}
            @if ($grid->showExportBtn())
                @include('admin::grid.export')
            @endif
            @if ($__create !== '')
                <div class="grid-create-btn">{!! $__create !!}</div>
            @endif
            @if ($grid->showCreateBtn())
                <div class="grid-create-btn"><x-panel.button variant="primary" size="sm" icon="fa fa-plus" :href="$grid->getCreateUrl()" :title="trans('admin.new')">{{ trans('admin.new') }}</x-panel.button></div>
            @endif
        </div>
    </div>
    @endif

    {!! $grid->renderHeader() !!}
    {!! \App\Admin\Grid\KitDialogs::get($grid) !!}

    <div class="pnl-tablewrap grid-tablewrap">
        <table class="table table-hover grid-table pnl-table pnl-table--stack" id="{{ $grid->tableID }}">
            <thead>
                <tr>
                    @foreach($grid->visibleColumns() as $column)
                    <th {!! $column->formatHtmlAttributes() !!}>{!! $column->getLabel() !!}{!! $column->renderHeader() !!}</th>
                    @endforeach
                </tr>
            </thead>

            @if ($grid->hasQuickCreate())
                {!! $grid->renderQuickCreate() !!}
            @endif

            <tbody>

                @if($grid->rows()->isEmpty() && $grid->showDefineEmptyPage())
                    @include('admin::grid.empty-grid')
                @endif

                {{-- No template indentation around the cells (it was ~25 B x 3 lines per cell, every cell, every row).
                     data-label carries the column's text so the stacked row (under 720px) names each value. --}}
                @php $__labels = []; foreach ($grid->visibleColumns() as $__c) { $__labels[$__c->getName()] = trim(strip_tags((string) $__c->getLabel())); } @endphp
                @foreach($grid->rows() as $row)
<tr {!! $row->getRowAttributes() !!}>@foreach($grid->visibleColumnNames() as $name)<td data-label="{{ $__labels[$name] ?? '' }}" {!! $row->getColumnAttributes($name) !!}>{!! \App\Admin\Support\PanelDate::cell(\App\Admin\Support\HtmlWhitespace::squeeze($row->column($name))) !!}</td>@endforeach</tr>
                @endforeach
            </tbody>

            {!! $grid->renderTotalRow() !!}

        </table>
    </div>

    {!! $grid->renderFooter() !!}

    @if ($grid->showPagination())
    <div class="pnl-card__foot grid-foot">
        @php
            // the page links keep what the list was asked with (the filters, the sort and, in the picker modal, `selectable` and `args`), as laravel-admin's own pager did
            $__pages = $grid->model()->eloquent();
            if ($__pages instanceof \Illuminate\Contracts\Pagination\Paginator) {
                $__pages->appends(request()->except(['_pjax']));
            }
        @endphp
        <x-panel.pagination :paginator="$__pages" :per-page="$grid->perPages" />
    </div>
    @endif
</div>
