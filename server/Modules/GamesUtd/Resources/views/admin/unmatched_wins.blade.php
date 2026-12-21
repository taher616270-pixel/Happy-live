{{-- Games > Wins with no matching bet: the ones over the limit first, then newest first, 30 to a page. --}}
@php
    $typeName = fn ($t) => isset($rewardTypes[$t]) ? __($rewardTypes[$t]) . ' (' . $t . ')' : __('Reward type') . ' ' . $t;
    $overBadge = new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="danger">{{ __("Over the limit") }}</x-panel.badge>'));
    $rows = $marks->appends(request()->all())->through(fn ($m) => [
        'id' => $m->id,
        'created_at' => $m->created_at,
        'player' => new \Illuminate\Support\HtmlString('<a href="' . e(admin_url('users/' . $m->user_id)) . '">' . e($m->user_name ?? ('#' . $m->user_id)) . '</a> <bdi dir="ltr">#' . (int) $m->user_id . '</bdi>'),
        'game_id' => $m->game_id,
        'round_id' => $m->round_id,
        'order_id' => $m->order_id,
        'reward_type' => $typeName((int) $m->reward_type),
        'source' => $m->source === \Modules\GamesUtd\Support\WinMarker::SOURCE_MAKE_UP ? __('Make-up order') : __('Game win'),
        'source_ip' => $m->source_ip,
        'coins' => number_format((int) $m->coins),
        'state' => $m->over_limit ? $overBadge : null,
    ]);
@endphp
<x-panel.card :title="__('Wins with no matching bet')" icon="fas fa-search-dollar">
    <p class="pnl-hint">
        @if ($limit > 0)
            {{ __('A win above :coins coins is marked over the limit and shown first.', ['coins' => number_format($limit)]) }}
        @else
            {{ __('No limit is set. Set one in Games Settings to see the big ones first.') }}
        @endif
    </p>
    <form action="" method="GET">
        <x-panel.toolbar>
            <x-panel.field :label="__('From')" for="um_from"><input type="date" id="um_from" name="from" class="pnl-input" value="{{ request('from') }}"></x-panel.field>
            <x-panel.field :label="__('To')" for="um_to"><input type="date" id="um_to" name="to" class="pnl-input" value="{{ request('to') }}"></x-panel.field>
            <x-panel.field :label="__('Player ID')" for="um_user"><input type="number" min="1" id="um_user" name="user_id" class="pnl-input" dir="ltr" value="{{ request('user_id') }}"></x-panel.field>
            <x-panel.field :label="__('Reward type')" for="um_type"><input type="number" min="0" id="um_type" name="reward_type" class="pnl-input" dir="ltr" value="{{ request('reward_type') }}"></x-panel.field>
            <x-panel.field :label="__('Smallest amount')" for="um_min"><input type="number" min="0" id="um_min" name="min_coins" class="pnl-input" dir="ltr" value="{{ request('min_coins') }}"></x-panel.field>
            <x-panel.field :label="__('Largest amount')" for="um_max"><input type="number" min="0" id="um_max" name="max_coins" class="pnl-input" dir="ltr" value="{{ request('max_coins') }}"></x-panel.field>
            <x-slot:end>
                <button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('Search') }}</button>
                <a href="{{ url()->current() }}" class="pnl-btn pnl-btn--secondary"><i class="fa fa-undo" aria-hidden="true"></i> {{ __('Reset') }}</a>
            </x-slot:end>
        </x-panel.toolbar>
    </form>
</x-panel.card>
<x-panel.data-table :columns="['state' => __('Status'), 'created_at' => __('Paid at'), 'player' => __('Player'), 'game_id' => ['label' => __('Game ID'), 'num' => true], 'round_id' => __('Round ID'), 'order_id' => ['label' => __('Order ID'), 'trunc' => 40], 'reward_type' => __('Reward type'), 'source' => __('Source'), 'source_ip' => __('Sent from'), 'coins' => ['label' => __('Amount'), 'num' => true]]"
    :rows="$rows" empty-icon="fas fa-search-dollar" :empty-title="__('No win without a matching bet')" />
