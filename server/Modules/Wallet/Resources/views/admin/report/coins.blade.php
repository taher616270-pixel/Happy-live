{{-- The cards of the coin report tab (kit): the figures the active tab supplies. --}}
@php
    // Prepare data depending on the request type
    $tab = request()->name ?: (\App\Admin\Support\PanelSlots::get('coin_report.tab', 'lucky_gift') !== null ? 'lucky_gift' : (array_key_first(\App\Admin\Support\PanelSlots::all('coin_report.tab')) ?? ''));
    if (($luckyTab = \App\Admin\Support\PanelSlots::get('coin_report.tab', 'lucky_gift')) !== null && $tab == 'lucky_gift') {

        // the lucky gifts add-on's tab supplies its own cards
        $cards = ($luckyTab['cards'])();

    } elseif($tab == 'games' && ($gamesTab = \App\Admin\Support\PanelSlots::get('coin_report.tab', 'games')) !== null) {

        $cards = ($gamesTab['cards'])();
    }
@endphp

@php
    $icons = [
        'total_cost' => 'fa-money-bill-wave',
        'total_win' => 'fa-coins',
        'difference' => 'fa-scale-balanced',
        'total_lose' => 'fa-circle-xmark',
    ];
@endphp
<x-panel.stat-grid>
    @foreach($cards as $id => $amount)
        <x-panel.stat-card :id="$id" :label="__($id)" :value="$amount" :icon="'fa-solid ' . ($icons[$id] ?? 'fa-circle-info')" />
    @endforeach
</x-panel.stat-grid>
