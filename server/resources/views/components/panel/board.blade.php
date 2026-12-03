{{-- A page of statistics the signed-in administrator arranges card by card (docs/PANEL-UI-KIT.md; behaviour: public/js/panel-kit.js, "The board").
     "Customize" (shown when save-url is given) puts tools on every card of the page - a stat tile, a chart, a list, a table: drag it anywhere, move it with the
     arrows, hide or show it with the eye - and on every section (<section class="pnl-dsec" data-key="...">, put in the slot). A card is known by its data-card, else
     its id; the arrangement is kept for him alone at save-url as {order, hidden, cards, hidden_cards} and comes back as layout ({cards: {container: [keys]},
     hidden_cards: [keys]}) when the page opens. A card of any feature is arranged the same way: nothing to register. --}}
@props(['saveUrl' => null, 'layout' => []])
@php
    $words = [
        'failed' => __('Could not save your arrangement'), 'saving' => __('Saving...'), 'saved' => __('Saved'), 'drag' => __('Drag to move'), 'hide' => __('Hide'), 'show' => __('Show'),
        'customize' => __('Customize'), 'done' => __('Done'),
        'reset_title' => __('Reset the dashboard?'), 'reset_message' => __('Every card and section goes back to its original place and everything hidden is shown again.'), 'reset_confirm' => __('Reset'),
    ];
@endphp
<div {{ $attributes->class(['pnl-dsecs']) }} data-board data-layout="{{ json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS) }}" @if ($saveUrl) data-save-url="{{ $saveUrl }}" @endif data-words="{{ json_encode($words, JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS) }}">
    @if ($saveUrl)
        <div class="pnl-dsecs__bar">
            <span class="pnl-dsecs__hint">{{ __('Drag a card or a section by its handle; the eye hides it') }}</span>
            <span class="pnl-savestate" data-board-state role="status" aria-live="polite"></span>
            <x-panel.button size="sm" variant="ghost" icon="fa fa-undo" data-board-reset>{{ __('Reset') }}</x-panel.button>
            <x-panel.button size="sm" icon="fa fa-sliders" data-dash-edit aria-pressed="false">{{ __('Customize') }}</x-panel.button>
            <div class="pnl-dsecs__tray" data-board-tray><span class="pnl-dsecs__tray-title">{{ __('Hidden') }}</span><span class="pnl-dsecs__tray-list" data-board-tray-list></span></div>
        </div>
    @endif
    {{ $slot }}
</div>
