<?php

declare(strict_types=1);

namespace Modules\Wallet\Support\AppProfit;

use App\Support\FeatureSwitch;
use App\Support\SchemaProbe;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\CoinLedgerClasses;
use Modules\Wallet\Support\DollarPots;
use Modules\Wallet\Support\ProfitSources\AppEarnedIndicators;

/**
 * The figures of the App Earnings page, read-only (nothing here writes a row).
 *
 * Every figure the coin ledger knows is read from the ledger itself (f_wallet__coin_ledger: three grouped reads for ALL months at once, never a query per month
 * per source). The money that came IN from sales is the payment rows (`charges`, `coin_logs`: the ledger does not carry the dollars of a sale) and the cash that
 * went OUT before the withdrawal add-on is the old withdrawals table; a month before the first ledger line has no ledger figures and is marked `before_ledger`.
 *
 * Money out = cash that left (withdrawals paid). Profit sources = what the app kept (deleted accounts, lucky margin, withdrawal fees, the three feature shares).
 * What is still owed = what people can still withdraw: dollars of hosts, agencies and BDs plus user diamonds at the coin price; a withdrawal that is pending is part of
 * those balances (shown as "of which pending", never added twice). Coins that were paid for and not spent yet are NOT cash owed: they are reported on their own.
 * Amounts: USD floats rounded to cents; coins whole numbers; the coin price N is read once.
 */
final class AppProfitReport
{
    public const MONTHS = 6;

    private const LEDGER = 'f_wallet__coin_ledger';

    /** @var list<string> the ledger classes that are not a feature's income or payout (sales, exchanges, give-ups and the wallet's own corrections) */
    private const NOT_A_FEATURE = [CoinLedgerClasses::MINT_PAID, CoinLedgerClasses::MINT_EXCHANGE, CoinLedgerClasses::MINT_DOLLAR, CoinLedgerClasses::BURN_FORFEIT];

    public static function build(CarbonInterface $now): array
    {
        $coinPrice = self::coinPrice();
        $usdOf = fn (float|int $coins): float => $coinPrice > 0 ? round($coins / $coinPrice, 2) : 0.0;

        $monthKeys = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $monthKeys[] = $now->copy()->startOfMonth()->subMonths($i)->format('Y-m');
        }
        $currentKey = $now->format('Y-m');

        $firstLedger = SchemaProbe::hasTable(self::LEDGER) ? DB::table(self::LEDGER)->min('created_at') : null;
        $firstKey = $firstLedger === null ? null : substr((string) $firstLedger, 0, 7);

        $sales = self::sales();
        $out = self::cashOut($currentKey);
        $ledger = self::ledgerFigures($usdOf);
        $features = self::featureRows($ledger['flow'], $usdOf, $currentKey);
        $feeUsd = $ledger['fee'];

        $months = [];
        foreach ($monthKeys as $key) {
            $income = round($sales['income'][$key] ?? 0.0, 2);
            $outUsd = round($out['out'][$key] ?? 0.0, 2);
            $months[] = [
                'key' => $key,
                'label' => \Carbon\Carbon::createFromFormat('Y-m-d', $key . '-01')->format('M Y'),
                'is_current' => $key === $currentKey,
                'coins_sold' => (float) ($sales['coins'][$key] ?? 0.0),
                'income_usd' => $income,
                'out_usd' => $outUsd,
                'out_bd_usd' => round($out['bd'][$key] ?? 0.0, 2),
                'net_usd' => round($income - $outUsd, 2),
            ];
        }

        $incomeTotal = round(array_sum($sales['income']), 2);
        $outTotal = round(array_sum($out['out']), 2);
        $incomeMonth = round($sales['income'][$currentKey] ?? 0.0, 2);
        $outMonth = round($out['out'][$currentKey] ?? 0.0, 2);

        $indicators = self::indicators($now, $usdOf, $firstLedger);
        $sources = self::sources($ledger, $feeUsd, $indicators, $currentKey, $usdOf);
        $owed = self::owed($coinPrice);
        $sinceKeys = array_merge(array_keys($sales['income']), array_keys($out['out']), $firstKey === null ? [] : [$firstKey]);
        $netTotal = round($incomeTotal - $outTotal, 2);

        return [
            'months' => $months,
            'coin_price' => $coinPrice,
            'cards' => [
                'month' => ['income' => $incomeMonth, 'out' => $outMonth, 'net' => round($incomeMonth - $outMonth, 2)],
                'total' => ['income' => $incomeTotal, 'out' => $outTotal, 'net' => $netTotal],
                'owed' => $owed['owed_usd'],
                // what is left for the app: everything it took in and did not pay out, less what people can still withdraw
                'left' => round($netTotal - $owed['owed_usd'], 2),
            ],
            'out_parts' => $out['parts'],
            'sources' => $sources,
            'features' => $features,
            'owed' => $owed,
            'issued' => self::issued($ledger['user_legs'], $currentKey, $usdOf),
            'ledger_since' => $firstKey,
            'since' => $sinceKeys === [] ? null : min($sinceKeys),
            'month' => $currentKey,
        ];
    }

    private static function coinPrice(): int
    {
        try {
            return (int) app(\App\Contracts\CoinRate::class)->current();
        } catch (\Throwable) {
            return 0;
        }
    }

    /** the money that came in by sales, by month: one read of each payment table over all months */
    private static function sales(): array
    {
        $income = [];
        $coins = [];
        $ym = "DATE_FORMAT(created_at, '%Y-%m')";
        if (SchemaProbe::hasTable('charges')) {
            // an admin's sale of coins: the dollars taken and the coins given (a row with no dollars is not a sale)
            foreach (DB::table('charges')->where('charger_type', 'dash')->selectRaw("$ym m, COALESCE(SUM(usd), 0) u, COALESCE(SUM(CASE WHEN usd > 0 AND amount > 0 THEN amount ELSE 0 END), 0) c")->groupBy('m')->get() as $r) {
                $income[$r->m] = ($income[$r->m] ?? 0.0) + (float) $r->u;
                $coins[$r->m] = ($coins[$r->m] ?? 0.0) + (float) $r->c;
            }
        }
        if (SchemaProbe::hasTable('coin_logs')) {
            // a store test purchase (is_test, a license tester) took no money: it is neither income nor coins sold
            foreach (DB::table('coin_logs')->where('status', 1)->whereNotIn('method', ['huawei_pay', 'apple_pay'])->when(SchemaProbe::hasColumn('coin_logs', 'is_test'), fn ($q) => $q->where('is_test', 0))
                ->selectRaw("$ym m, COALESCE(SUM(paid_usd), 0) u, COALESCE(SUM(obtained_coins), 0) c")->groupBy('m')->get() as $r) {
                $income[$r->m] = ($income[$r->m] ?? 0.0) + (float) $r->u;
                $coins[$r->m] = ($coins[$r->m] ?? 0.0) + (float) $r->c;
            }
        }

        return ['income' => $income, 'coins' => $coins];
    }

    /** the cash that left, by month: the old withdrawals table, the old transfers table and the withdrawal ledger (burn:withdrawal, class withdraw_paid, dollars) */
    private static function cashOut(string $currentKey): array
    {
        $out = [];
        $bd = [];
        $parts = ['withdrawals_old' => ['m' => 0.0, 't' => 0.0], 'withdrawals' => ['m' => 0.0, 't' => 0.0], 'transfers' => ['m' => 0.0, 't' => 0.0]];
        $add = function (string $part, string $month, float $usd) use (&$parts, $currentKey): void {
            $parts[$part]['t'] += $usd;
            $parts[$part]['m'] += $month === $currentKey ? $usd : 0.0;
        };
        $ym = "DATE_FORMAT(created_at, '%Y-%m')";
        if (SchemaProbe::hasTable('user_withdrawals')) {
            $hasBd = SchemaProbe::hasColumn('user_withdrawals', 'bd_id');
            $bdSql = $hasBd ? 'COALESCE(SUM(CASE WHEN bd_id IS NOT NULL THEN amount ELSE 0 END), 0)' : '0';
            foreach (DB::table('user_withdrawals')->where('status', 'approved')->selectRaw("$ym m, COALESCE(SUM(amount), 0) a, $bdSql b")->groupBy('m')->get() as $r) {
                $out[$r->m] = ($out[$r->m] ?? 0.0) + (float) $r->a;
                $bd[$r->m] = (float) $r->b;
                $add('withdrawals_old', $r->m, (float) $r->a);
            }
        }
        if (SchemaProbe::hasTable('usd_transfers')) {
            foreach (DB::table('usd_transfers')->selectRaw("$ym m, COALESCE(SUM(value), 0) v")->groupBy('m')->get() as $r) {
                $out[$r->m] = ($out[$r->m] ?? 0.0) + (float) $r->v;
                $add('transfers', $r->m, (float) $r->v);
            }
        }
        if (SchemaProbe::hasTable(self::LEDGER)) {
            foreach (DB::table(self::LEDGER)->where('leg_no', 2)->where('unit', 'usd')->where('account_kind', 'burn')->where('class', CoinLedgerClasses::WITHDRAW_PAID)
                ->selectRaw("$ym m, COALESCE(SUM(amount), 0) a")->groupBy('m')->get() as $r) {
                $usd = (int) $r->a / 10000;
                $out[$r->m] = ($out[$r->m] ?? 0.0) + $usd;
                $add('withdrawals', $r->m, $usd);
            }
        }

        return ['out' => $out, 'bd' => $bd, 'parts' => array_map(fn (array $v): array => ['m' => round($v['m'], 2), 't' => round($v['t'], 2)], $parts)];
    }

    /**
     * The three grouped reads of the ledger.
     *
     * @return array{burn: array, forfeit: array, user_legs: array, flow: array, fee: array<string, float>}
     */
    private static function ledgerFigures(callable $usdOf): array
    {
        $empty = ['burn' => [], 'forfeit' => [], 'user_legs' => [], 'flow' => [], 'fee' => []];
        if (! SchemaProbe::hasTable(self::LEDGER)) {
            return $empty;
        }
        $ym = "DATE_FORMAT(created_at, '%Y-%m')";

        // what the app side gained: the burn account of each movement (lucky margin, deleted accounts, cash out) and the withdrawal fee leg
        $burn = DB::table(self::LEDGER)->where('leg_no', 2)->where(fn ($q) => $q->where('account_kind', 'burn')->orWhere('class', CoinLedgerClasses::WITHDRAW_FEE))
            ->selectRaw("$ym m, unit, class, account_kind kind, account_ref ref, COALESCE(SUM(amount), 0) a, COALESCE(SUM(usd_value), 0) u")->groupBy('m', 'unit', 'class', 'account_kind', 'account_ref')->get();

        // what each kind of account gave up (leg 1 of the deletion line): the account of a user, of an agency, of a BD, and the feature that asked for an agency's
        $forfeit = DB::table(self::LEDGER)->where('leg_no', 1)->where('class', CoinLedgerClasses::BURN_FORFEIT)
            ->selectRaw("$ym m, unit, account_kind kind, COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta, '$.feature')), '') feat, COALESCE(SUM(-amount), 0) a, COALESCE(SUM(usd_value), 0) u")
            ->groupBy('m', 'unit', 'account_kind', 'feat')->get();

        // the user's side of every coin movement: what each feature took from users (spends) and gave to them (prizes, rewards)
        $userLegs = DB::table(self::LEDGER)->where('leg_no', 1)->where('account_kind', 'user')->where('unit', 'coin')
            ->selectRaw("$ym m, feature, class, COALESCE(legacy_type, '') type, COALESCE(SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END), 0) spent, COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) got")
            ->groupBy('m', 'feature', 'class', 'type')->get();

        // a feature's own coins, by the account that holds them: the accounts of the feature (feature:<slug> and pool:<name>, any leg), what the app kept out of it (a burn_final
        // leg, burn:lucky_app_profit) and what the app issued for it (a mint leg: rewards, a pool topped up). Each leg belongs to the ONE feature that wrote it, so none counts twice.
        // The coins people hold are not here (a user leg is read for the issued coins only), and a pool is the feature's account, so what is still in it is not a profit: its feed is a mint leg that cancels it.
        $flow = DB::table(self::LEDGER)->where('unit', 'coin')->where('feature', '<>', 'wallet')->whereNotIn('class', self::NOT_A_FEATURE)
            ->where(fn ($q) => $q->whereIn('account_kind', ['feature', 'mint'])->orWhere(fn ($b) => $b->where('account_kind', 'burn')->where('class', CoinLedgerClasses::BURN_FINAL)))
            ->selectRaw("$ym m, feature, account_kind kind, COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) pos, COALESCE(SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END), 0) neg")
            ->groupBy('m', 'feature', 'account_kind')->get();

        $fee = [];
        foreach ($burn as $r) {
            if ($r->class === CoinLedgerClasses::WITHDRAW_FEE && $r->unit === 'usd') {
                $fee[$r->m] = ($fee[$r->m] ?? 0.0) + (int) $r->a / 10000;
            }
        }

        return ['burn' => $burn->all(), 'forfeit' => $forfeit->all(), 'user_legs' => $userLegs->all(), 'flow' => $flow->all(), 'fee' => $fee];
    }

    /** @return list<array{slug: string, name: string, in_m: int, out_m: int, net_m: int, in_t: int, out_t: int, net_t: int, net_usd_t: float, drill: ?string}> */
    private static function featureRows(array $flow, callable $usdOf, string $currentKey): array
    {
        $rows = [];
        foreach ($flow as $r) {
            // gained = a leg that raised an account of the feature, or the burn side that kept coins for the app; given = a leg that lowered one, or a mint leg that issued coins (negative on the mint side)
            $in = (int) $r->pos;
            $out = (int) $r->neg;
            $row = &$rows[$r->feature];
            $row ??= ['in_m' => 0, 'out_m' => 0, 'in_t' => 0, 'out_t' => 0];
            $row['in_t'] += $in;
            $row['out_t'] += $out;
            if ($r->m === $currentKey) {
                $row['in_m'] += $in;
                $row['out_m'] += $out;
            }
            unset($row);
        }
        $drill = ['lucky_gifts' => 'lucky_gift', 'games' => 'games'];
        $list = [];
        foreach ($rows as $slug => $r) {
            $list[] = [
                'slug' => (string) $slug,
                'name' => self::featureName((string) $slug),
                'in_m' => $r['in_m'], 'out_m' => $r['out_m'], 'net_m' => $r['in_m'] - $r['out_m'],
                'in_t' => $r['in_t'], 'out_t' => $r['out_t'], 'net_t' => $r['in_t'] - $r['out_t'],
                'net_usd_t' => $usdOf($r['in_t'] - $r['out_t']),
                'net_usd_m' => $usdOf($r['in_m'] - $r['out_m']),
                'drill' => isset($drill[$slug]) && \App\Admin\Support\PanelSlots::get('coin_report.tab', $drill[$slug]) !== null ? $drill[$slug] : null,
            ];
        }
        usort($list, fn (array $a, array $b): int => $b['net_t'] <=> $a['net_t']);

        return $list;
    }

    /** a feature's name is its English product name, never translated */
    private static function featureName(string $slug): string
    {
        $key = FeatureSwitch::manifests()['features'][$slug]['name']['key'] ?? null;
        if (is_string($key) && $key !== '') {
            $name = trans($key, [], 'en');
            if ($name !== $key) {
                return self::acronyms((string) $name);
            }
        }

        return self::acronyms(ucwords(str_replace('_', ' ', $slug)));
    }

    /** VIP, CP, BD, PK, ID are written in capitals wherever a feature's name carries them */
    private static function acronyms(string $name): string
    {
        $words = array_map(fn (string $w): string => in_array(strtolower($w), ['vip', 'cp', 'bd', 'pk', 'id', 'sms', 'api'], true) ? strtoupper($w) : $w, explode(' ', $name));

        return implode(' ', $words);
    }

    /** rewards the app issued: coins given by features (prizes excluded: those are in each feature's row) and by an admin */
    private static function issued(array $userLegs, string $currentKey, callable $usdOf): array
    {
        $admin = ['m' => 0, 't' => 0];
        $rewards = ['m' => 0, 't' => 0];
        foreach ($userLegs as $r) {
            if ($r->type === 'admin_reward') {
                $admin['t'] += (int) $r->got;
                $admin['m'] += $r->m === $currentKey ? (int) $r->got : 0;
            } elseif ($r->class === CoinLedgerClasses::MINT_FREE && $r->feature !== 'wallet') {
                $rewards['t'] += (int) $r->got;
                $rewards['m'] += $r->m === $currentKey ? (int) $r->got : 0;
            }
        }

        return ['admin_coins' => $admin, 'reward_coins' => $rewards];
    }

    /** the three feature shares, each asked once for this month and once for all time (a feature's own provider reads its tables) */
    private static function indicators(CarbonInterface $now, callable $usdOf, mixed $firstLedger): array
    {
        $from = $now->copy()->startOfMonth();
        $to = $now->copy()->endOfMonth();
        $epoch = $now->copy()->setDate(2000, 1, 1)->startOfDay();
        $read = fn (string $name): array => [
            'm' => AppEarnedIndicators::sum($name, $from, $to),
            't' => AppEarnedIndicators::sum($name, $epoch, $to),
        ];

        return [
            'target' => $read(AppEarnedIndicators::TARGET_SHARE_USD),
            'gifts' => $read(AppEarnedIndicators::GIFT_SHARE_COINS),
        ];
    }

    /** @return list<array{key: string, month: float, total: float, from_ledger: bool, unit: string}> */
    private static function sources(array $ledger, array $fee, array $indicators, string $currentKey, callable $usdOf): array
    {
        $subjects = ['users' => [0.0, 0.0], 'agencies' => [0.0, 0.0], 'bds' => [0.0, 0.0], 'charge_agencies' => [0.0, 0.0]];
        foreach ($ledger['forfeit'] as $r) {
            $usd = $r->unit === 'usd' ? (int) $r->a / 10000 : (int) $r->u / 10000;
            $subject = match (true) {
                $r->kind === 'bd' => 'bds',
                $r->kind === 'agency' && $r->feat === 'payment_gateways' => 'charge_agencies',
                $r->kind === 'agency' => 'agencies',
                default => 'users',
            };
            $subjects[$subject][1] += $usd;
            $subjects[$subject][0] += $r->m === $currentKey ? $usd : 0.0;
        }
        $lucky = ['m' => 0, 't' => 0];
        foreach ($ledger['burn'] as $r) {
            if ($r->kind === 'burn' && $r->ref === 'lucky_app_profit' && $r->unit === 'coin') {
                $lucky['t'] += (int) $r->a;
                $lucky['m'] += $r->m === $currentKey ? (int) $r->a : 0;
            }
        }
        $rows = [];
        foreach ($subjects as $key => [$m, $t]) {
            $rows[] = ['key' => 'forfeit_' . $key, 'month' => round($m, 2), 'total' => round($t, 2), 'from_ledger' => true, 'unit' => 'usd'];
        }
        $rows[] = ['key' => 'lucky_margin', 'month' => $usdOf($lucky['m']), 'total' => $usdOf($lucky['t']), 'from_ledger' => true, 'unit' => 'usd'];
        $rows[] = ['key' => 'withdraw_fee', 'month' => round((float) ($fee[$currentKey] ?? 0.0), 2), 'total' => round(array_sum($fee), 2), 'from_ledger' => true, 'unit' => 'usd'];
        $rows[] = ['key' => 'target_share', 'month' => round($indicators['target']['m'], 2), 'total' => round($indicators['target']['t'], 2), 'from_ledger' => false, 'unit' => 'usd'];
        $rows[] = ['key' => 'gift_share', 'month' => $usdOf($indicators['gifts']['m']), 'total' => $usdOf($indicators['gifts']['t']), 'from_ledger' => false, 'unit' => 'usd'];

        return $rows;
    }

    /** what the app still owes today, and the coins that were paid for and not spent yet */
    private static function owed(int $coinPrice): array
    {
        $units = ['hosts' => 0, 'agencies' => 0, 'bds' => 0];
        if (SchemaProbe::hasTable('users_wallets')) {
            $units['hosts'] = (int) round((float) DB::table('users_wallets')->selectRaw('COALESCE(SUM(GREATEST(balance - cut_amount, 0)), 0) t')->value('t') * 10000);
        }
        if (SchemaProbe::hasTable('agency_wallets')) {
            $units['agencies'] = (int) round((float) DB::table('agency_wallets')->selectRaw('COALESCE(SUM(GREATEST(balance - cut_amount, 0)), 0) t')->value('t') * 10000);
        }
        if (SchemaProbe::hasTable('bd_monthly_earnings')) {
            $units['bds'] = (int) round((float) DB::table('bd_monthly_earnings')->selectRaw('COALESCE(SUM(GREATEST(earning_usd - cut_amount, 0)), 0) t')->value('t') * 10000);
        }
        $feature = [];
        foreach (DollarPots::kinds() as $kind) {
            if (in_array($kind, ['user', 'agency', 'bd'], true)) {
                continue;
            }
            try {
                $feature[$kind] = array_sum(DollarPots::balances($kind) ?? []);
            } catch (\Throwable) {
                $feature[$kind] = 0;
            }
        }

        $diamonds = SchemaProbe::hasColumn('users', 'exchange_diamonds') ? (int) DB::table('users')->whereNull('deleted_at')->sum('exchange_diamonds') : 0;
        $diamondsUsd = $coinPrice > 0 ? round($diamonds / $coinPrice, 2) : 0.0;

        $pending = ['old' => 0.0, 'new' => 0.0];
        if (SchemaProbe::hasTable('user_withdrawals')) {
            $pending['old'] = (float) DB::table('user_withdrawals')->where('status', 'pending')->sum('amount');
        }
        if (SchemaProbe::hasTable('f_withdrawal__requests')) {
            $pending['new'] = (float) DB::table('f_withdrawal__requests')->where('status', 'pending')->sum('payout');
        }

        $dollars = round((array_sum($units) + array_sum($feature)) / 10000, 2);

        $coinsHeld = ['users' => (int) DB::table('users')->whereNull('deleted_at')->sum('coin_balance'), 'regions' => 0, 'countries' => 0, 'charge_agencies' => 0];
        foreach (['regions' => 'regions', 'countries' => 'countries', 'charge_agencies' => 'agencies'] as $key => $table) {
            if (SchemaProbe::hasTable($table) && SchemaProbe::hasColumn($table, 'coins')) {
                $coinsHeld[$key] = (int) DB::table($table)->sum('coins');
            }
        }
        $coinsTotal = array_sum($coinsHeld);

        return [
            'owed_usd' => round($dollars + $diamondsUsd, 2),
            'dollars' => ['hosts' => round($units['hosts'] / 10000, 2), 'agencies' => round($units['agencies'] / 10000, 2), 'bds' => round($units['bds'] / 10000, 2)]
                + array_map(fn (int $u): float => round($u / 10000, 2), $feature),
            'diamonds' => $diamonds,
            'diamonds_usd' => $diamondsUsd,
            'pending' => ['old' => round($pending['old'], 2), 'new' => round($pending['new'], 2), 'total' => round($pending['old'] + $pending['new'], 2)],
            'coins' => $coinsHeld + ['total' => $coinsTotal, 'usd' => $coinPrice > 0 ? round($coinsTotal / $coinPrice, 2) : 0.0],
            'top' => self::topBalances(),
        ];
    }

    /** the ten users who hold the most dollars (the detail of "owed" that the standalone user-wallets page used to be) */
    private static function topBalances(): array
    {
        if (! SchemaProbe::hasTable('users_wallets')) {
            return [];
        }

        return DB::table('users_wallets as w')->join('users as u', 'u.id', '=', 'w.user_id')
            ->selectRaw('w.user_id id, u.name name, u.uid uid, (w.balance - w.cut_amount) held, w.pending_amount pending')
            ->whereRaw('(w.balance - w.cut_amount) > 0')->orderByRaw('(w.balance - w.cut_amount) DESC')->limit(10)->get()
            ->map(fn ($r): array => ['id' => (int) $r->id, 'name' => (string) $r->name, 'uid' => (string) $r->uid, 'held' => round((float) $r->held, 2), 'pending' => round((float) $r->pending, 2)])->all();
    }
}
