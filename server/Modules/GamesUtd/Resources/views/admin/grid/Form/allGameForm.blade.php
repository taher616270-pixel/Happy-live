{{-- The date search of the games table. --}}
<x-panel.card :title="__('search')" icon="fa fa-search">
    <form action="">
        <x-panel.toolbar>
            <x-panel.field :label="__('from date')" for="from_date"><input type="date" id="from_date" name="from_date" class="pnl-input" dir="ltr" value="{{ request('from_date') }}"></x-panel.field>
            <x-panel.field :label="__('to date')" for="to_date"><input type="date" id="to_date" name="to_date" class="pnl-input" dir="ltr" value="{{ request('to_date') }}"></x-panel.field>
            <x-slot:end><x-panel.button variant="primary" type="submit">{{ __('submit') }}</x-panel.button></x-slot:end>
        </x-panel.toolbar>
    </form>
</x-panel.card>
