{{-- The panel's side drawer (docs/PANEL-UI-KIT.md): opens from the end edge, size sm (360) | md (480), head with title and
     a close button, scrolling body (the slot), sticky "foot" slot with the actions, a scrim; full screen under 720px.
     Open it with any element carrying data-drawer="<id>"; public/js/panel-kit.js handles open/close/Escape. --}}
@props(['id', 'title', 'size' => 'md', 'open' => false])
<div {{ $attributes->class(['pnl-drawer', 'pnl-drawer--sm' => $size === 'sm', 'is-open' => (bool) $open])->merge(['id' => $id, 'role' => 'dialog', 'aria-modal' => 'true', 'aria-labelledby' => $id . '-title', 'hidden' => $open ? null : 'hidden']) }}>
    <div class="pnl-drawer__scrim" data-drawer-close></div>
    <div class="pnl-drawer__panel">
        <div class="pnl-drawer__head">
            <h3 class="pnl-card__title" id="{{ $id }}-title">{{ $title }}</h3>
            <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon" data-drawer-close aria-label="{{ __('Close') }}"><i class="fa fa-times" aria-hidden="true"></i></button>
        </div>
        <div class="pnl-drawer__body">{{ $slot }}</div>
        @isset($foot)
            <div class="pnl-drawer__foot">{{ $foot }}</div>
        @endisset
    </div>
</div>
