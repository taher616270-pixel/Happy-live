{{-- The "Filters" button is part of the panel's one search-and-filter bar (<x-panel.find>, drawn by grid/table.blade.php). What this view draws is
     only a grid's SCOPES (the named views of a list: Active / Inactive / All) as the kit's menu, beside the bar. --}}
@if($scopes->isNotEmpty())
    <div class="pnl-pop pnl-scopes" data-pop>
        <button type="button" class="pnl-btn pnl-btn--secondary" aria-haspopup="menu" aria-expanded="false"><i class="fa fa-list" aria-hidden="true"></i><span>{{ trim(html_entity_decode(strip_tags($label)), " \t\n\r\0\x0B\xC2\xA0") ?: __('View') }}</span><i class="fa fa-angle-down" aria-hidden="true"></i><span class="pnl-sr">{{ __('Toggle Dropdown') }}</span></button>
        <ul class="pnl-menu" role="menu">
            @foreach($scopes as $scope)
                {!! $scope->render() !!}
            @endforeach
            <li role="separator" class="divider"></li>
            <li><a href="{{ $cancel }}">{{ trans('admin.cancel') }}</a></li>
        </ul>
    </div>
@endif
