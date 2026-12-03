{{-- Read-only coin-movement feed (issue 339) on the kit: a filter row (type, dates) over the kit table and its pager. The date inputs are dir="ltr":
     on an RTL page the browser mirrors the native placeholder ("yyyy/mm/dd") along with the text (issue 378). --}}
@php
    $rows = $movements->getCollection()->map(fn ($movement) => [
        'type' => $typeOptions[$movement->type] ?? $movement->type,
        'from' => $movement->fromLabel,
        'to' => $movement->toLabel,
        'amount' => number_format($movement->amount) . ' 🪙',
        'at' => $movement->occurredAt->format('Y-m-d h:i A'),
    ])->all();
@endphp
<x-panel.data-table :columns="['type' => __('type'), 'from' => __('from'), 'to' => __('Recipient'), 'amount' => ['label' => __('coins'), 'num' => true], 'at' => __('created_at')]"
    :rows="$rows" :empty-title="__('wallet::admin.no_data')">
    <x-slot:toolbar>
        <form method="GET" class="pnl-filterform">
            <div class="pnl-selectwrap">
                <select name="type" class="pnl-select" aria-label="{{ __('type') }}">
                    <option value="">{{ __('all_types') }}</option>
                    @foreach ($typeOptions as $key => $label)
                        <option value="{{ $key }}" @selected($filters['type'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <input type="date" name="from" class="pnl-input" dir="ltr" value="{{ $filters['from'] }}" aria-label="{{ __('from_date') }}">
            <input type="date" name="to" class="pnl-input" dir="ltr" value="{{ $filters['to'] }}" aria-label="{{ __('to_date') }}">
            <x-panel.button variant="primary" type="submit">{{ __('admin.search') }}</x-panel.button>
            @if ($filters['type'] || $filters['from'] || $filters['to'])
                <x-panel.button :href="request()->url()">{{ __('admin.reset') }}</x-panel.button>
            @endif
        </form>
    </x-slot:toolbar>
    <x-slot:foot>
        <x-panel.pagination :paginator="$movements->appends(request()->query())" />
    </x-slot:foot>
</x-panel.data-table>
