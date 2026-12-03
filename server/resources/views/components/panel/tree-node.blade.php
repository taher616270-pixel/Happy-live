{{-- One row of <x-panel.tree> and, when it holds, its own list (an empty one too, so a page can be dropped into an empty section). --}}
@props(['node', 'words' => []])
@php
    $holds = (bool) ($node['holds'] ?? false);
    $icon = (string) ($node['icon'] ?? '');
    $isClass = str_starts_with($icon, 'fa-');
@endphp
<li {{ $attributes->class(['pnl-tree__node', 'is-section' => $holds, 'is-muted' => (bool) ($node['muted'] ?? false)]) }} data-tree-node data-id="{{ $node['id'] }}" @if ($holds) data-holds @endif data-node="{{ json_encode($node['data'] ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP) }}">
    <div class="pnl-tree__row">
        <button type="button" class="pnl-tree__handle" data-tree-handle aria-label="{{ $words['drag'] ?? '' }}" title="{{ $words['drag'] ?? '' }}"><i class="fa fa-ellipsis-v" aria-hidden="true"></i><i class="fa fa-ellipsis-v" aria-hidden="true"></i></button>
        <span class="pnl-tree__icon" aria-hidden="true">@if ($isClass)<i class="fa {{ $icon }}"></i>@else{{ $icon !== '' ? $icon : '•' }}@endif</span>
        <span class="pnl-tree__label">{{ $node['label'] }}</span>
        @if (($node['meta'] ?? '') !== '')<span class="pnl-tree__meta" dir="ltr" title="{{ $node['meta'] }}">{{ $node['meta'] }}</span>@endif
        @foreach (($node['chips'] ?? []) as [$chipText, $chipTone])
            <span class="pnl-badge pnl-badge--{{ $chipTone }}">{{ $chipText }}</span>
        @endforeach
        <span class="pnl-tree__actions">
            <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon pnl-btn--sm" data-tree-edit aria-label="{{ $words['edit'] ?? '' }}" title="{{ $words['edit'] ?? '' }}"><i class="fa fa-pencil" aria-hidden="true"></i></button>
            <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon pnl-btn--sm" data-tree-remove aria-label="{{ $words['remove'] ?? '' }}" title="{{ $words['remove'] ?? '' }}"><i class="fa fa-eye-slash" aria-hidden="true"></i></button>
        </span>
    </div>
    @if ($holds)
        <ul class="pnl-tree__list" data-tree-list data-parent="{{ $node['id'] }}" data-empty="{{ $words['empty'] ?? '' }}">
            @foreach (($node['children'] ?? []) as $child)
                <x-panel.tree-node :node="$child" :words="$words" />
            @endforeach
        </ul>
    @endif
</li>
