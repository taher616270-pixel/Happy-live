{{-- A sortable tree (laravel-admin's Tree: the menu editor) on the kit: one card, its tools in the card's actions, the nestable list in the body. The
     classes {id}-tree-tools / {id}-save / {id}-refresh are what the tree's script binds to. --}}
<x-panel.card flush>
    <x-slot:actions>
        <x-panel.button size="sm" icon="fa fa-plus-square-o" class="{{ $id }}-tree-tools" data-action="expand">{{ trans('admin.expand') }}</x-panel.button>
        <x-panel.button size="sm" icon="fa fa-minus-square-o" class="{{ $id }}-tree-tools" data-action="collapse">{{ trans('admin.collapse') }}</x-panel.button>
        @if ($useSave)
            <x-panel.button size="sm" variant="primary" icon="fa fa-save" class="{{ $id }}-save">{{ trans('admin.save') }}</x-panel.button>
        @endif
        @if ($useRefresh)
            <x-panel.button size="sm" icon="fa fa-refresh" class="{{ $id }}-refresh">{{ trans('admin.refresh') }}</x-panel.button>
        @endif
        {!! $tools !!}
        @if ($useCreate)
            <x-panel.button size="sm" variant="primary" icon="fa fa-plus" :href="url($path) . '/create'">{{ trans('admin.new') }}</x-panel.button>
        @endif
    </x-slot:actions>
    <div class="dd pnl-tree" id="{{ $id }}">
        <ol class="dd-list">
            @each($branchView, $items, 'branch')
        </ol>
    </div>
</x-panel.card>
