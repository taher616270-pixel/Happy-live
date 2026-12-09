@if (@$agency->notice)
    <x-panel.alert tone="info"><b>{{ __('Notice') }}</b>: {{ $agency->notice }}</x-panel.alert>
@endif

{{-- the EXP is the gifts' coin value: the platform admin's alone; a portal (no showsMoney) sees the ranking --}}
<div class="pnl-grid pnl-grid--even">
    @include('agencyapp::partials.performers', [
        'title' => __('Agency Stars'),
        'icon' => 'fa fa-star',
        'rows' => $giftLog->values()->map(fn ($log, $i) => ['user' => $log->receiver, 'note' => ($showsMoney ?? false) ? number_format($log->exp) . ' EXP' : '#' . ($i + 1)])->all(),
        'emptyText' => __('No stars data available'),
    ])
    @include('agencyapp::partials.performers', [
        'title' => __('Agency Admins'),
        'icon' => 'fa fa-user-shield',
        'rows' => $agency->admins->map(fn ($admin) => ['user' => $admin->user, 'tone' => 'success', 'icon' => 'fa fa-shield'])->all(),
        'emptyText' => __('No admins found'),
    ])
</div>
