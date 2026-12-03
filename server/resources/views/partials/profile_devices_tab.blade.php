{{-- The devices this account has signed in from, newest first. $profile['history'] = App\Admin\Support\UserProfileData::history(). --}}
@php
    $deviceRows = $profile['history']->map(fn ($h) => [
        'name' => new \Illuminate\Support\HtmlString(e($h['name'] ?: '—') . ($h['current'] ? ' ' . \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="accent">{{ $text }}</x-panel.badge>', ['text' => __('Current')]) : '')),
        'token' => new \Illuminate\Support\HtmlString('<bdi dir="ltr" class="pnl-num">' . e(\Illuminate\Support\Str::limit($h['token'], 28, '…')) . '</bdi>'),
        'first' => $h['first'],
        'last' => $h['last'],
        'others' => $h['others'] > 0 ? new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="warning"><bdi dir="ltr">{{ $n }}</bdi></x-panel.badge>', ['n' => $h['others']])) : null,
    ]);
@endphp
<div id="devices-tab">
    <x-panel.data-table
        :title="__('Sign-in devices')"
        :columns="['name' => __('Device'), 'token' => __('Device ID'), 'first' => __('First seen'), 'last' => __('Last used'), 'others' => __('Other accounts')]"
        :rows="$deviceRows"
        :empty-title="__('No devices yet')"
        empty-icon="fa fa-mobile" />
</div>
