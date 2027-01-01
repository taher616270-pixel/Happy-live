{{-- Edit and delete of one product row on a level's privilege page. $editUrl / $deleteUrl are null when the admin may not do that. --}}
@if ($editUrl)
    <x-panel.button size="sm" variant="primary" icon="fa fa-edit" :href="$editUrl">{{ __('admin.edit') }}</x-panel.button>
@endif
@if ($deleteUrl)
    <form action="{{ $deleteUrl }}" method="POST" class="pnl-row-c pnl-row-c--tight" data-confirm="{{ __('Are you sure?') }}" data-confirm-tone="danger">
        @csrf
        @method('DELETE')
        <x-panel.button size="sm" variant="danger" icon="fa fa-trash" type="submit">{{ __('admin.delete') }}</x-panel.button>
    </form>
@endif
