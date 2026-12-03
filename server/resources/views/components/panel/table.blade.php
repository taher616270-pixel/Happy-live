{{-- The panel's table (docs/PANEL-UI-KIT.md): a flush card whose "toolbar" slot (search, filters, columns) sits above
     the rows and whose "foot" slot (count, per-page, pager) sits below. The slot is the <table> itself: <thead>/<tbody>
     with <td data-label="..."> so the row reads as a card under 720px (mobile = stack); mobile = scroll keeps the table
     and scrolls it sideways. density: default|compact. A <x-panel::empty> in the slot replaces the table when there are
     no rows. --}}
@props(['title' => null, 'density' => 'default', 'mobile' => 'stack'])
<x-panel.card :title="$title" flush {{ $attributes }}>
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
    @isset($toolbar)
        <div class="pnl-toolbar">{{ $toolbar }}</div>
    @endisset
    <div class="pnl-tablewrap">
        <div class="pnl-table-host {{ $density === 'compact' ? 'pnl-table--compact' : '' }} {{ $mobile === 'scroll' ? 'pnl-table--scroll' : 'pnl-table--stack' }}">{{ $slot }}</div>
    </div>
    @isset($foot)
        <x-slot:foot>{{ $foot }}</x-slot:foot>
    @endisset
</x-panel.card>
