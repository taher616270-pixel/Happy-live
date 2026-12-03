{{-- A two-level tree the administrator arranges by dragging, saved the moment he drops (docs/PANEL-UI-KIT.md; behaviour: public/js/panel-kit.js, "The tree").
     nodes: [{id, label, icon?, meta?, chips?: [[text, tone]], holds?: bool (a section: it holds pages and never goes inside another), muted?: bool,
     data?: array (put on the node for the page's own dialog), children?: [...]}]. A row has a drag handle (the only place a drag starts), an icon, its name, a small
     line (meta) and the "Edit" / "Remove" buttons - which only say so (events pnl:tree-edit / pnl:tree-remove, detail {id, node}); nothing here knows what the
     rows are. A drop goes to move-url as {id, parent_id (0 = the top level), index}; the answer says when it is saved, and when it failed the row goes back
     to where it was, with the message. A drop that would break the rule (a section inside a section, a row inside itself) is refused on the spot.
     words: drag, edit, remove, saving, saved, failed, empty (a section with nothing in it). refresh: a CSS selector whose HTML is replaced by the page's own
     after every saved change (the sidebar that shows this tree). --}}
@props(['nodes' => [], 'moveUrl', 'words' => [], 'refresh' => null])
@php
    $words = $words + ['drag' => __('Drag to move'), 'edit' => __('Edit'), 'remove' => __('Remove'), 'saving' => __('Saving...'), 'saved' => __('Saved'), 'failed' => __('Could not save the change'), 'empty' => __('Drop pages here')];
@endphp
<div {{ $attributes->class(['pnl-tree']) }} data-tree data-move-url="{{ $moveUrl }}" @if ($refresh) data-refresh="{{ $refresh }}" @endif data-words="{{ json_encode($words, JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS) }}">
    <div class="pnl-tree__status" data-tree-status role="status" aria-live="polite" hidden></div>
    <ul class="pnl-tree__list is-root" data-tree-list data-parent="0">
        @foreach ($nodes as $node)
            <x-panel.tree-node :node="$node" :words="$words" />
        @endforeach
    </ul>
</div>
