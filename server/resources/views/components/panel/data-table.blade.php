{{-- A table built in Blade (docs/PANEL-UI-KIT.md, design: the panel kit, data-table/SPEC.md): the kit table with its rows, its empty
     state and its pager drawn for the page. columns = [key => label] or [key => ['label' => .., 'num' => true, 'class' => .., 'sort' => none|ascending|descending]];
     rows = a list (arrays or models) or a Laravel paginator, a cell is data_get($row, key): plain values are escaped, an Htmlable is the caller's own
     markup (build it with e() or a view). Without columns the slot is the <thead>/<tbody> itself (<td data-label="..">). Under 720px each row is a
     card (mobile="stack"), never a sideways scroll of the page. Slots: toolbar, actions, empty (replaces the default empty state), foot. --}}
@props([
    'columns' => [],
    'rows' => [],
    'title' => null,
    'density' => 'default',
    'mobile' => 'stack',
    'perPage' => [],
    'emptyTitle' => null,
    'emptyText' => null,
    'emptyIcon' => 'fa fa-inbox',
])
@php
    $paginator = $rows instanceof \Illuminate\Contracts\Pagination\Paginator ? $rows : null;
    $list = $paginator ? $paginator->items() : (is_iterable($rows) ? $rows : []);
    $cols = [];
    foreach ($columns as $key => $col) {
        $col = is_array($col) ? $col : ['label' => $col];
        $col += ['label' => '', 'num' => false, 'class' => null, 'sort' => null, 'trunc' => null];
        $col['css'] = trim($col['class'] . ($col['num'] ? ' is-num' : ''));
        $cols[$key] = $col;
    }
    $isEmpty = ($cols || $paginator) && count($list) === 0;   // with its own <table> in the slot, a page of nothing is still the empty state
@endphp
<x-panel.table :title="$title" :density="$density" :mobile="$mobile" {{ $attributes->class(['pnl-datatable']) }}>
    @isset($toolbar)
        <x-slot:toolbar>{{ $toolbar }}</x-slot:toolbar>
    @endisset
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
    @if ($isEmpty)
        @isset($empty)
            {{ $empty }}
        @else
            <x-panel.empty :title="$emptyTitle ?? __('Nothing here yet')" :icon="$emptyIcon">{{ $emptyText }}</x-panel.empty>
        @endisset
    @elseif ($cols)
        <table class="pnl-table">
            <thead><tr>
                @foreach ($cols as $col)
                    <th scope="col"@if ($col['css']) class="{{ $col['css'] }}"@endif @if ($col['sort'])aria-sort="{{ $col['sort'] }}"@endif>{{ $col['label'] }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @foreach ($list as $row)
                    <tr>
                        @foreach ($cols as $key => $col)
                            @php $cell = data_get($row, $key); @endphp
                            <td data-label="{{ $col['label'] }}"@if ($col['css']) class="{{ $col['css'] }}"@endif>@if ($col['num'] && is_numeric($cell))<bdi dir="ltr">{{ $cell }}</bdi>@elseif ($cell === null || $cell === '')<span class="pnl-dash">—</span>@elseif ($col['trunc'])<span class="pnl-trunc" dir="auto">{{ \Illuminate\Support\Str::limit((string) $cell, is_int($col['trunc']) ? $col['trunc'] : 60, '…') }}</span>@else{{ $cell }}@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        {{ $slot }}
    @endif
    @if (isset($foot) || ($paginator && ($paginator->hasPages() || $perPage)))
        <x-slot:foot>
            @isset($foot){{ $foot }}@endisset
            @if ($paginator)<x-panel.pagination :paginator="$paginator" :per-page="$perPage" />@endif
        </x-slot:foot>
    @endif
</x-panel.table>
