{{-- A small panel that opens under its trigger (docs/PANEL-UI-KIT.md): filters, a quick form, a legend, an explanation. Not a menu (that is
     x-panel.menu): the slot is free content. The "trigger" slot is the button; align end (default) | start anchors it to that edge of
     the trigger; the panel is kept inside the screen in LTR and RTL by public/js/panel-kit.js. --}}
@props(['label' => null, 'align' => 'end', 'width' => 'md'])
@php $width = in_array($width, ['sm', 'lg'], true) ? $width : 'md'; @endphp
<div {{ $attributes->class(['pnl-pop', 'pnl-pop--popover'])->merge(['data-pop' => '']) }}>
    @isset($trigger)
        {{ $trigger }}
    @else
        <button type="button" class="pnl-btn pnl-btn--secondary" aria-haspopup="dialog" aria-expanded="false">{{ $label }}</button>
    @endisset
    <div class="pnl-menu pnl-popover pnl-popover--{{ $width }}{{ $align === 'start' ? ' is-start' : '' }}" role="dialog">{{ $slot }}</div>
</div>
