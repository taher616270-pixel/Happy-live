<div class="btn-group pull-right pnl-filter-modal">
    <a href="" class="pnl-btn pnl-btn--primary pnl-btn--sm" data-toggle="modal" data-target="#{{ $modalID }}"><i class="fa fa-filter"></i>&nbsp;&nbsp;{{ trans('admin.filter') }}</a>
    <a href="{!! $action !!}" class="pnl-btn pnl-btn--secondary pnl-btn--sm"><i class="fa fa-undo"></i>&nbsp;&nbsp;{{ trans('admin.reset') }}</a>
</div>

<div class="modal fade" id="{{ $modalID }}" role="dialog" aria-labelledby="myModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}">
                    <span aria-hidden="true">&times;</span>
                    <span class="sr-only">{{ __('Close') }}</span>
                </button>
                <h4 class="modal-title" id="myModalLabel">{{ trans('admin.filter') }}</h4>
            </div>
            <form action="{!! $action !!}" method="get" pjax-container>
                <div class="modal-body">
                    <div class="form">
                        @foreach($filters as $filter)
                            <div class="form-group">
                                {!! $filter->render() !!}
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="pnl-btn pnl-btn--primary submit">{{ trans('admin.submit') }}</button>
                    <button type="reset" class="pnl-btn pnl-btn--secondary pull-left">{{ trans('admin.reset') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>