<x-panel.tabs :label="__('Charge Reports')">
    @foreach ([
        '' => ['dash_repo', request()->name == 'dash' || request()->name == null],
        'shipping-agency-activity' => ['app_repo', request()->name == 'shipping-agency-activity'],
        'host' => ['charge host agent', request()->name == 'host'],
        'stripe' => ['payment gateway', request()->name == 'stripe'],
        'in-app-purchas' => ['Recharge for self', request()->name == 'in-app-purchas'],
        'exchange' => ['Convert diamonds to coins', request()->name == 'exchange'],
    ] as $name => [$label, $active])
        <x-panel.tab :href="'?name=' . $name" :active="$active">{{ __($label) }}</x-panel.tab>
    @endforeach
</x-panel.tabs>

<h4 class="pnl-card__title">{{ __('Details') }}</h4>
<!-- Stats Cards: computed in ChargeReportController::tiles() from the grid's own query -->
<x-panel.stat-grid>
    @foreach ($tiles as $tile)
        <x-panel.stat-card :label="$tile['label']" :value="$tile['value']" :icon="'fa ' . $tile['icon']" :tone="$tile['tone']" :value-id="'charge-tile-' . $tile['key']" />
    @endforeach
</x-panel.stat-grid>
