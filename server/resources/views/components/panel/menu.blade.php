{{-- The panel's dropdown menu (docs/PANEL-UI-KIT.md): a trigger (the "trigger" slot, or the default kebab button) and
     items in the slot: <a> or <button> elements, a dangerous one with class="danger", an <hr> before it. Row actions of a
     table are this component. up opens the menu above the trigger. public/js/panel-kit.js opens and closes it. --}}
@props(['label' => null, 'up' => false, 'size' => 'sm'])
<div {{ $attributes->class(['pnl-pop'])->merge(['data-pop' => '']) }}>
    @isset($trigger)
        {{ $trigger }}
    @else
        <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon{{ $size === 'sm' ? ' pnl-btn--sm' : '' }}" aria-haspopup="menu" aria-expanded="false" aria-label="{{ $label ?? __('Actions') }}"><i class="fa fa-ellipsis-v" aria-hidden="true"></i></button>
    @endisset
    <div class="pnl-menu{{ $up ? ' is-up' : '' }}" role="menu">{{ $slot }}</div>
</div>
