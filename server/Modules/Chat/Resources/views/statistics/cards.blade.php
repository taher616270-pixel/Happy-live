@php
    $period = $period ?? 'day';
    $now = \Modules\Chat\Support\ChatStatistics::figures($period);
    $before = \Modules\Chat\Support\ChatStatistics::figures($period, true);
    $change = fn (string $key) => \Modules\Chat\Support\ChatStatistics::change($now[$key], $before[$key]);
    $against = ['day' => __('vs yesterday'), 'week' => __('vs the 7 days before'), 'month' => __('vs the 30 days before')][$period] ?? '';
    $bars = \Modules\Chat\Support\ChatStatistics::perDay(7)['values'];
    $addOnCards = collect(\App\Admin\Support\PanelSlots::all('chat_statistics.card'))->sortBy(fn ($c) => $c['order'] ?? 100);
@endphp
<x-panel.stat-grid>
    <x-panel.stat-card :label="__('Messages')" icon="fa fa-comments" :value="number_format($now['messages'])" :delta="$change('messages')" :hint="$against" :bars="$bars" />
    <x-panel.stat-card :label="__('Active conversations')" icon="fa fa-exchange" tone="info" :value="number_format($now['rooms'])" :delta="$change('rooms')" :hint="$against" />
    <x-panel.stat-card :label="__('People who sent')" icon="fa fa-users" tone="success" :value="number_format($now['senders'])" :delta="$change('senders')" :hint="$against" />
    <x-panel.stat-card :label="__('Chat reports')" icon="fa fa-flag" tone="warning" :value="number_format($now['reports'])" :delta="$change('reports')" :invert="true" :hint="$against" :href="admin_url('chat-reports')" :more="__('View all')" />
    @foreach ($addOnCards as $card)
        @include($card['view'], ['period' => $period])
    @endforeach
</x-panel.stat-grid>
