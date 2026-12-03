{{-- Chat > Statistics (the kit): one tab per period (Day, Week, Month), each the same body. --}}
@include('chat::partials.needs_pusher')
<x-panel.tab-page place="chat_statistics.tab" :label="__('Statistics')" :base="[
    'day' => ['label' => __('Day period'), 'icon' => 'fa fa-calendar-o', 'view' => 'chat::statistics.body', 'view_data' => ['period' => 'day']],
    'week' => ['label' => __('Week'), 'icon' => 'fa fa-calendar', 'view' => 'chat::statistics.body', 'view_data' => ['period' => 'week']],
    'month' => ['label' => __('Month'), 'icon' => 'fa fa-calendar-check-o', 'view' => 'chat::statistics.body', 'view_data' => ['period' => 'month']],
]" />
