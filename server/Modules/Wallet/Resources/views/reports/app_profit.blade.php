{{-- App Earnings (panel kit). $report is AppProfitReport::build(): five cards (money in, money out, net, owed, left for you), the month-by-month table, where the net
     comes from, the coins people spent inside each feature, what the app owes and the coins not spent yet. Money is LTR; a zero is grey with no sign. --}}
@php
    $money = fn ($v) => '$' . number_format((float) $v, 2);
    // a figure with its sign; a zero is plain grey (no plus, no colour)
    $signed = function ($v) {
        $v = round((float) $v, 2);
        if ($v == 0.0) {
            return new \Illuminate\Support\HtmlString('<span class="pnl-hint">$0.00</span>');
        }

        return ($v < 0 ? '−' : '+') . '$' . number_format(abs($v), 2);
    };
    $signedText = fn ($v) => round((float) $v, 2) == 0.0 ? '$0.00' : ((float) $v < 0 ? '−' : '+') . '$' . number_format(abs((float) $v), 2);
    $cards = $report['cards'];
    $owed = $report['owed'];
    $monthLabel = fn (?string $key) => $key ? \Carbon\Carbon::createFromFormat('Y-m-d', $key . '-01')->translatedFormat('F Y') : '—';
    $periodMonth = $monthLabel($report['month']);
    $periodSince = $monthLabel($report['since']);
    // a money figure inside a sentence keeps its own direction (a "$" or a sign never jumps to the other end of a right-to-left line)
    $iso = fn (string $text) => "\u{2066}" . $text . "\u{2069}";
    // a count with its unit: the number is always left-to-right, the pair reads in the direction of the unit's own language
    $unit = fn ($v, string $u) => new \Illuminate\Support\HtmlString('<bdi dir="auto"><bdi dir="ltr">' . number_format((int) $v) . '</bdi> ' . e($u) . '</bdi>');
    $tone = fn ($v) => round((float) $v, 2) < 0 ? 'danger' : 'accent';
@endphp
<p class="pnl-hint" id="app-earned-period">{{ __('wallet::admin.period_line', ['month' => $periodMonth, 'since' => $periodSince]) }} · {{ __('wallet::admin.app_profit_rate', ['rate' => number_format($report['coin_price'])]) }}</p>
<x-panel.stat-grid>
    <x-panel.stat-card id="card-income" :label="__('wallet::admin.card_income')" :value="$money($cards['month']['income'])" icon="fa-solid fa-arrow-down" tone="success"
        :hint="$periodMonth . ' · ' . __('wallet::admin.all_time') . ': ' . $iso($money($cards['total']['income']))" />
    <x-panel.stat-card id="card-out" :label="__('wallet::admin.card_out')" :value="$money($cards['month']['out'])" icon="fa-solid fa-arrow-up" tone="warning"
        :hint="$periodMonth . ' · ' . __('wallet::admin.all_time') . ': ' . $iso($money($cards['total']['out']))" />
    <x-panel.stat-card id="card-net" :label="__('wallet::admin.card_net')" :value="$signedText($cards['month']['net'])" icon="fa-solid fa-scale-balanced" :tone="$tone($cards['month']['net'])"
        :hint="__('wallet::admin.card_net_hint') . ' · ' . __('wallet::admin.all_time') . ': ' . $iso($signedText($cards['total']['net']))" />
    <x-panel.stat-card id="card-owed" :label="__('wallet::admin.card_owed')" :value="$money($cards['owed'])" icon="fa-solid fa-hand-holding-dollar" tone="info" :help="__('wallet::admin.card_owed_hint')"
        :hint="__('wallet::admin.today') . ' · ' . __('wallet::admin.owed_pending') . ': ' . $iso($money($owed['pending']['total']))" />
    <x-panel.stat-card id="card-left" :label="__('wallet::admin.card_left')" :value="$signedText($cards['left'])" icon="fa-solid fa-piggy-bank" :tone="$tone($cards['left'])" :help="__('wallet::admin.card_left_help')"
        :hint="__('wallet::admin.card_left_hint')" />
</x-panel.stat-grid>

<x-panel.data-table :title="__('wallet::admin.app_profit_monthly')" :rows="$report['months']" :empty-title="__('Nothing here yet')" empty-icon="fa fa-line-chart">
    <table class="pnl-table">
        <thead><tr>
            <th scope="col">{{ __('wallet::admin.month') }}</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.coins_sold') }} ({{ __('wallet::admin.coins_unit') }})</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.sales_revenue') }}</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.total_payout') }}</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.net_profit') }}</th>
        </tr></thead>
        <tbody>
            @foreach ($report['months'] as $r)
                <tr @class(['is-selected' => $r['is_current']])>
                    <td class="cell-user"><b>{{ $monthLabel($r['key']) }}</b>@if ($r['is_current']) <x-panel.badge tone="accent">{{ __('wallet::admin.current') }}</x-panel.badge>@endif</td>
                    <td class="is-num" data-label="{{ __('wallet::admin.coins_sold') }}"><bdi dir="ltr">{{ number_format($r['coins_sold']) }}</bdi></td>
                    <td class="is-num" data-label="{{ __('wallet::admin.sales_revenue') }}"><bdi dir="ltr">{{ $money($r['income_usd']) }}</bdi></td>
                    <td class="is-num" data-label="{{ __('wallet::admin.total_payout') }}"><bdi dir="ltr">{{ $money($r['out_usd']) }}</bdi>@if ($r['out_bd_usd'] > 0)<span class="pnl-hint pnl-block">BD: <bdi dir="ltr">{{ $money($r['out_bd_usd']) }}</bdi></span>@endif</td>
                    <td class="is-num" data-label="{{ __('wallet::admin.net_profit') }}"><span @class(['pnl-delta', 'is-down' => $r['net_usd'] < 0])><bdi dir="ltr">{{ $signed($r['net_usd']) }}</bdi></span></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-panel.data-table>

<x-panel.data-table :title="__('wallet::admin.features_title')" :subtitle="__('wallet::admin.features_desc')" :rows="$report['features']" :empty-title="__('Nothing here yet')" empty-icon="fa fa-puzzle-piece">
    <table class="pnl-table" id="feature-profit">
        <thead><tr>
            <th scope="col">{{ __('wallet::admin.feature') }}</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.col_net_usd_m') }}</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.col_net_usd_t') }}</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.col_in') }}</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.col_out') }}</th>
            <th scope="col"></th>
        </tr></thead>
        <tbody>
            @foreach ($report['features'] as $f)
                <tr data-feature="{{ $f['slug'] }}">
                    <td class="cell-user"><b>{{ $f['name'] }}</b></td>
                    <td class="is-num" data-label="{{ __('wallet::admin.col_net_usd_m') }}"><b @class(['pnl-delta', 'is-down' => $f['net_usd_m'] < 0])><bdi dir="ltr">{{ $signed($f['net_usd_m']) }}</bdi></b></td>
                    <td class="is-num" data-label="{{ __('wallet::admin.col_net_usd_t') }}"><b @class(['pnl-delta', 'is-down' => $f['net_usd_t'] < 0])><bdi dir="ltr">{{ $signed($f['net_usd_t']) }}</bdi></b></td>
                    <td class="is-num" data-label="{{ __('wallet::admin.col_in') }}"><span class="pnl-hint"><bdi dir="ltr">{{ number_format($f['in_m']) }}</bdi></span></td>
                    <td class="is-num" data-label="{{ __('wallet::admin.col_out') }}"><span class="pnl-hint"><bdi dir="ltr">{{ number_format($f['out_m']) }}</bdi></span></td>
                    <td>@if ($f['drill'])<x-panel.button :href="admin_url('coin-reports?name=' . $f['drill'])" icon="fa fa-list">{{ __('wallet::admin.details') }}</x-panel.button>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <x-slot:foot><span>{{ __('wallet::admin.features_apart') }} {{ __('wallet::admin.features_note') }} {{ $report['ledger_since'] ? __('wallet::admin.ledger_note', ['month' => $monthLabel($report['ledger_since'])]) : '' }}</span></x-slot:foot>
</x-panel.data-table>

<x-panel.card :title="__('wallet::admin.sources_title')" :subtitle="__('wallet::admin.sources_desc')">
    <div id="net-equation">
        @foreach (['month' => 'net_line_month', 'total' => 'net_line_total'] as $span => $line)
            <p><b>{{ __('wallet::admin.' . $line, ['sales' => $iso($money($cards[$span]['income'])), 'out' => $iso($money($cards[$span]['out'])), 'net' => $iso($signedText($cards[$span]['net']))]) }}</b></p>
        @endforeach
    </div>
</x-panel.card>

<x-panel.data-table :title="__('wallet::admin.kept_title')" :subtitle="__('wallet::admin.kept_desc')" :rows="$report['sources']" :empty-title="__('Nothing here yet')">
    <table class="pnl-table" id="kept-by-app">
        <thead><tr>
            <th scope="col">{{ __('wallet::admin.source') }}</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.this_month') }}</th>
            <th scope="col" class="is-num">{{ __('wallet::admin.all_time') }}</th>
        </tr></thead>
        <tbody>
            @foreach ($report['sources'] as $s)
                <tr>
                    <td class="cell-user"><b>{{ __('wallet::admin.source_' . $s['key']) }}</b></td>
                    <td class="is-num" data-label="{{ __('wallet::admin.this_month') }}"><bdi dir="ltr">{{ $signed($s['month']) }}</bdi></td>
                    <td class="is-num" data-label="{{ __('wallet::admin.all_time') }}"><bdi dir="ltr">{{ $signed($s['total']) }}</bdi></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <x-slot:foot><span>{{ __('wallet::admin.sources_note') }}</span></x-slot:foot>
</x-panel.data-table>

@php
    $n = fn ($v) => $unit($v, __('wallet::admin.coins_unit'));
    $part = fn (string $label, array $p) => [$label, $money($p['t']), __('wallet::admin.this_month') . ': ' . $iso($money($p['m']))];
    $outItems = [
        $part(__('wallet::admin.out_withdrawals'), $report['out_parts']['withdrawals']),
        $part(__('wallet::admin.out_withdrawals_old'), $report['out_parts']['withdrawals_old']),
        $part(__('wallet::admin.out_transfers'), $report['out_parts']['transfers']),
        [__('wallet::admin.issued_admin'), $n($report['issued']['admin_coins']['t']), new \Illuminate\Support\HtmlString(e(__('wallet::admin.this_month')) . ': ' . $n($report['issued']['admin_coins']['m']))],
        [__('wallet::admin.issued_rewards'), $n($report['issued']['reward_coins']['t']), new \Illuminate\Support\HtmlString(e(__('wallet::admin.this_month')) . ': ' . $n($report['issued']['reward_coins']['m']))],
    ];
    $owedItems = [
        [__('wallet::admin.owed_hosts'), $money($owed['dollars']['hosts'])],
        [__('wallet::admin.owed_agencies'), $money($owed['dollars']['agencies'])],
        [__('wallet::admin.owed_bds'), $money($owed['dollars']['bds'])],
        [__('wallet::admin.owed_diamonds'), $money($owed['diamonds_usd']), $unit($owed['diamonds'], __('wallet::admin.diamonds_unit'))],
        [__('wallet::admin.owed_pending'), $money($owed['pending']['total'])],
    ];
    $coinItems = [
        [__('wallet::admin.coins_users'), $n($owed['coins']['users'])],
        [__('wallet::admin.coins_regions'), $n($owed['coins']['regions'])],
        [__('wallet::admin.coins_countries'), $n($owed['coins']['countries'])],
        [__('wallet::admin.coins_charge_agencies'), $n($owed['coins']['charge_agencies'])],
        [__('wallet::admin.coins_value'), $money($owed['coins']['usd']), $n($owed['coins']['total'])],
    ];
@endphp
<x-panel.card :title="__('wallet::admin.out_title')" :subtitle="__('wallet::admin.out_desc')"><x-panel.kv :items="$outItems" id="out-parts" /></x-panel.card>

<x-panel.card :title="__('wallet::admin.owed_title')" :subtitle="__('wallet::admin.owed_desc')">
    <x-panel.kv :items="$owedItems" id="owed-parts" />
    @if ($owed['top'])
        <div class="pnl-table-host pnl-table--stack"><table class="pnl-table" id="top-balances">
            <thead><tr><th scope="col">{{ __('wallet::admin.owed_top') }}</th><th scope="col" class="is-num">{{ __('wallet::admin.balance') }}</th><th scope="col" class="is-num">{{ __('wallet::admin.pending') }}</th></tr></thead>
            <tbody>
                @foreach ($owed['top'] as $t)
                    <tr>
                        <td class="cell-user"><a href="{{ admin_url('users/' . $t['id']) }}">{{ $t['name'] }}</a> <span class="pnl-hint">#{{ $t['uid'] }}</span></td>
                        <td class="is-num" data-label="{{ __('wallet::admin.balance') }}"><bdi dir="ltr">{{ $money($t['held']) }}</bdi></td>
                        <td class="is-num" data-label="{{ __('wallet::admin.pending') }}"><bdi dir="ltr">{{ $money($t['pending']) }}</bdi></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</x-panel.card>

<x-panel.card :title="__('wallet::admin.coins_title')" :subtitle="__('wallet::admin.coins_note')"><x-panel.kv :items="$coinItems" id="coins-held" /></x-panel.card>
