{{-- The columns of a grid (laravel-admin's column selector, on the kit): a kit menu of checkable columns with "All" and "Apply"; applying keeps the
     choice in the URL (_columns_, dropped when it is the default set). Behaviour: public/js/panel-kit.js ([data-columns]). --}}
<div class="pnl-pop column-selector" data-pop data-columns data-defaults="{{ json_encode(array_values($defaults)) }}">
    <button type="button" class="pnl-btn pnl-btn--secondary pnl-btn--icon pnl-btn--sm" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Columns') }}"><i class="fa fa-columns" aria-hidden="true"></i></button>
    <div class="pnl-menu pnl-menu--columns" role="menu">
        <div class="pnl-menu__label">{{ __('Columns') }}</div>
        @foreach ($columns as $key => $label)
            <label class="pnl-choice"><input type="checkbox" value="{{ $key }}" @checked(empty($visible) || in_array($key, $visible))><span>{{ $label }}</span></label>
        @endforeach
        <hr>
        <div class="pnl-actions pnl-menu__actions">
            <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--sm" data-columns-all>{{ __('admin.all') }}</button>
            <button type="button" class="pnl-btn pnl-btn--primary pnl-btn--sm" data-columns-apply>{{ __('Apply') }}</button>
        </div>
    </div>
</div>
