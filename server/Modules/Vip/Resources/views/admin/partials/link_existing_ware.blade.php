{{-- Links an existing store item to the level for the privilege type (POST admin/ware-gift/{level}/{type}/link). $wares are the eligible items. --}}
<form action="{{ $action }}" method="POST" class="pnl-row-c pnl-row-c--tight">
    @csrf
    <span class="pnl-selectwrap">
        <select name="ware_id" class="pnl-select" required>
            @foreach ($wares as $ware)
                <option value="{{ $ware->id }}">{{ $ware->name ?: $ware->title ?: ('#' . $ware->id) }}</option>
            @endforeach
        </select>
    </span>
    <x-panel.button size="sm" variant="primary" icon="fa fa-link" type="submit">{{ __('link an existing store item') }}</x-panel.button>
</form>
