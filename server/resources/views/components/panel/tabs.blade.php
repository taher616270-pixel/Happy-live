{{-- The panel's tab strip (docs/PANEL-UI-KIT.md). variant: underline (pages, settings) | pill (a segmented switch of a view inside a page, never navigation). wrap: many tabs fold into rows instead of scrolling sideways (a long list, one per feature). Put <x-panel::tab> items in the slot.
     With links (href) each tab is an anchor; with panels each tab is a button that shows its pane (data-pane = the pane's id):
     the one script of the kit (public/js/panel-kit.js) switches .is-active on the tab and the pane. --}}
@props(['label' => null, 'variant' => 'underline', 'wrap' => false])
@php \App\Admin\Grid\KitEmpty::noteTabs((string) $slot); @endphp
<div {{ $attributes->class(['pnl-tabs', 'pnl-tabs--pill' => $variant === 'pill', 'pnl-tabs--wrap' => $wrap])->merge(['role' => 'tablist', 'aria-label' => $label]) }}>{{ $slot }}</div>
