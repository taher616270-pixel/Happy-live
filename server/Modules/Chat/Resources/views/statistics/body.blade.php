@php
    $series = \Modules\Chat\Support\ChatStatistics::perDay($period === 'month' ? 30 : 14);
    $senders = \Modules\Chat\Support\ChatStatistics::topSenders($period);
    $rows = array_map(fn ($row) => [
        'user' => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$user" :href="$href" />', ['user' => $row['user'], 'href' => admin_url('users/' . $row['user']->id)])),
        'count' => number_format($row['count']),
    ], $senders);
@endphp
<div class="pnl-dsec__stack">
    @include('chat::statistics.cards', ['period' => $period])
    <x-panel.chart-card :title="__('Messages per day')" :subtitle="__('Every message people sent in the chat')" canvas="chat-stats-chart" :height="260" />
    <x-panel.data-table :columns="['user' => __('Person'), 'count' => ['label' => __('Messages'), 'num' => true]]" :rows="$rows" empty-icon="fas fa-comments" :empty-title="__('No messages in this period')" :title="__('Top senders')" />
</div>
@include('admin.partials.chartjs')
<script data-exec-on-popstate>
    panelReady(function () {
        var canvas = document.getElementById('chat-stats-chart');
        if (!canvas || typeof Chart === 'undefined') { return; }
        var series = {!! \Illuminate\Support\Js::from($series) !!};
        new Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {labels: series.labels, datasets: [{label: {!! \Illuminate\Support\Js::from(__('Messages')) !!}, data: series.values, backgroundColor: PanelChart.series(1)}]},
            options: PanelChart.bar()
        });
    });
</script>
