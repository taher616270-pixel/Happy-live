<x-panel.stat-grid size="sm">
    <x-panel.stat-card :label="__('Total Played')" icon="fa fa-gamepad" tone="info" :value="number_format((int) ($totals->total_played ?? 0))" />
    <x-panel.stat-card :label="__('Total Loss')" icon="fa fa-times-circle" tone="danger" :value="number_format((int) ($totals->total_loss ?? 0))" />
    <x-panel.stat-card :label="__('Total Win')" icon="fa fa-trophy" tone="warning" :value="number_format((int) ($totals->total_win ?? 0))" />
    <x-panel.stat-card :label="__('App Profit')" icon="fa fa-dollar" tone="success" :value="number_format((int) ($totals->app_profit ?? 0))" />
</x-panel.stat-grid>
