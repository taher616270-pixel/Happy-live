<?php

namespace Modules\PaymentGateways\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;
use Modules\PaymentGateways\Exceptions\AgencyRequestRefused;

/**
 * What the home of the charging agency shows (owner 2026-11-18): the figures of a period and the list of the latest movements. Both are read in a fixed number
 * of grouped queries (no query per row), and both ask the agency of the signed-in account only. The periods run on the time zone the reports and targets already use
 * (config app.timezone).
 *
 * The figures: `transfers` are the rows the agency itself sent (charger_type agency); `topups_in` is every positive row written to the agency by the panel (the admin's
 * charge and an approved top-up request both end as such a row); `pending` is the top-up and withdraw requests still waiting; `withdrawn` is the approved withdrawals.
 */
class AgencyActivityService
{
    public const PERIODS = ['day', 'week', 'month'];
    public const PAGE = 20;
    public const KINDS = ['topup', 'transfer', 'withdraw'];
    public const STATUSES = ['pending', 'approved', 'rejected'];

    public function __construct(private readonly AgencyTopupService $agencies)
    {
    }

    private function since(string $period): CarbonImmutable
    {
        $now = CarbonImmutable::now(config('app.timezone'));

        return match ($period) {
            'week' => $now->startOfWeek(CarbonImmutable::SUNDAY),
            'month' => $now->startOfMonth(),
            default => $now->startOfDay(),
        };
    }

    /** @return array<string, mixed> */
    public function stats(User $user, string $period): array
    {
        if (! in_array($period, self::PERIODS, true)) {
            throw new AgencyRequestRefused('bad_period');
        }
        $agency = $this->agencies->agencyOf($user);
        $from = $this->since($period);

        $sent = DB::table('charges')->where('charger_type', 'agency')->where('charger_id', $agency->id)->where('created_at', '>=', $from)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as coins')->first();
        $in = DB::table('charges')->where('user_type', 'agency')->where('user_id', $agency->id)->where('charger_type', 'dash')->where('amount', '>', 0)->where('created_at', '>=', $from)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as coins')->first();
        $series = $this->series($agency->id, $period, $from);
        $topupPending = DB::table('f_payment_gateways__agency_topup_requests')->where('agency_id', $agency->id)->where('status', AgencyTopupRequest::PENDING)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(coins), 0) as coins')->first();
        $wd = DB::table('f_payment_gateways__agency_withdraw_requests')->where('agency_id', $agency->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) as pending_n, COALESCE(SUM(CASE WHEN status = 'pending' THEN coins ELSE 0 END), 0) as pending_coins, "
                . "COALESCE(SUM(CASE WHEN status = 'approved' AND decided_at >= ? THEN coins ELSE 0 END), 0) as withdrawn", [$from])->first();

        return [
            'period' => $period,
            'since' => $from->toIso8601String(),
            'series' => $series,
            'transfers' => ['count' => (int) $sent->n, 'coins' => (string) (int) $sent->coins],
            'topups_in' => ['count' => (int) $in->n, 'coins' => (string) (int) $in->coins],
            'pending' => [
                'topups' => ['count' => (int) $topupPending->n, 'coins' => (string) (int) $topupPending->coins],
                'withdrawals' => ['count' => (int) $wd->pending_n, 'coins' => (string) (int) $wd->pending_coins],
            ],
            'withdrawn' => ['coins' => (string) (int) $wd->withdrawn],
        ];
    }

    /**
     * The coins the agency transferred in each slice of the period, for the small chart of the home (the shape only: the figures beside it are the totals).
     * Day: four slices of six hours; week: seven days from the Sunday (the week is fixed Sunday to Saturday, owner 2026-11-26); month: ten slices of the days of the month. ONE grouped query, the slices with
     * nothing are 0.
     *
     * @return list<string>
     */
    private function series(int $agencyId, string $period, CarbonImmutable $from): array
    {
        [$slices, $expr, $bindings] = match ($period) {
            'week' => [7, 'DATEDIFF(DATE(created_at), ?)', [$from->format('Y-m-d')]],
            'month' => [10, 'FLOOR((DAYOFMONTH(created_at) - 1) * 10 / ?)', [$from->daysInMonth]],
            default => [4, 'FLOOR(HOUR(created_at) / 6)', []],
        };
        $rows = DB::table('charges')->where('charger_type', 'agency')->where('charger_id', $agencyId)->where('created_at', '>=', $from)
            ->selectRaw($expr . ' as slice, COALESCE(SUM(amount), 0) as coins', $bindings)->groupBy('slice')->get();
        $out = array_fill(0, $slices, '0');
        foreach ($rows as $r) {
            $i = (int) $r->slice;
            if ($i >= 0 && $i < $slices) {
                $out[$i] = (string) (int) $r->coins;
            }
        }

        return $out;
    }

    /**
     * The latest movements of the agency, newest first, a page at a time. The three kinds are read one query each (at most one row more than a page), merged
     * here and cut; the names and pictures of the other side are read once per kind with IN. The cursor is the last row given: (time, kind, id).
     *
     * @return array{items: list<array<string,mixed>>, next: ?string}
     */
    public function activity(User $user, string $type, string $status, ?string $cursor): array
    {
        if (($type !== 'all' && ! in_array($type, self::KINDS, true)) || ($status !== 'all' && ! in_array($status, self::STATUSES, true))) {
            throw new AgencyRequestRefused('bad_filter');
        }
        $agency = $this->agencies->agencyOf($user);
        $after = $this->decodeCursor($cursor);
        $rows = [];

        if (in_array($type, ['all', 'topup'], true)) {
            $q = DB::table('f_payment_gateways__agency_topup_requests')->where('agency_id', $agency->id);
            if ($status !== 'all') {
                $q->where('status', $status);
            }
            $this->before($q, 'created_at', 'topup', $after);
            foreach ($q->orderByDesc('created_at')->orderByDesc('id')->limit(self::PAGE + 1)->get(['id', 'coins', 'usd_due', 'status', 'gateway_id', 'created_at']) as $r) {
                $rows[] = ['kind' => 'topup', 'id' => (int) $r->id, 'at' => $r->created_at, 'coins' => (string) (int) $r->coins, 'usd' => bcadd((string) $r->usd_due, '0', 2), 'status' => (string) $r->status, '_gateway' => (int) $r->gateway_id];
            }
        }

        if (in_array($type, ['all', 'withdraw'], true)) {
            $q = DB::table('f_payment_gateways__agency_withdraw_requests')->where('agency_id', $agency->id);
            if ($status !== 'all') {
                $q->where('status', $status);
            }
            $this->before($q, 'created_at', 'withdraw', $after);
            foreach ($q->orderByDesc('created_at')->orderByDesc('id')->limit(self::PAGE + 1)->get(['id', 'coins', 'net', 'status', 'method_name', 'created_at']) as $r) {
                $rows[] = ['kind' => 'withdraw', 'id' => (int) $r->id, 'at' => $r->created_at, 'coins' => (string) (int) $r->coins, 'usd' => bcadd((string) $r->net, '0', 2), 'status' => (string) $r->status, 'counterparty' => ['name' => (string) $r->method_name, 'image' => '']];
            }
        }

        // a transfer the agency sent is final: it has no pending or rejected state, so a status filter other than approved/all leaves none
        if (in_array($type, ['all', 'transfer'], true) && in_array($status, ['all', 'approved'], true)) {
            $q = DB::table('charges')->where('charger_type', 'agency')->where('charger_id', $agency->id);
            $this->before($q, 'created_at', 'transfer', $after);
            foreach ($q->orderByDesc('created_at')->orderByDesc('id')->limit(self::PAGE + 1)->get(['id', 'amount', 'user_id', 'user_type', 'created_at']) as $r) {
                $rows[] = ['kind' => 'transfer', 'id' => (int) $r->id, 'at' => $r->created_at, 'coins' => (string) (int) $r->amount, 'usd' => null, 'status' => 'approved', '_to' => [(string) $r->user_type, (int) $r->user_id]];
            }
        }

        usort($rows, fn ($a, $b) => [(string) $b['at'], $a['kind'], $b['id']] <=> [(string) $a['at'], $b['kind'], $a['id']]);
        $more = count($rows) > self::PAGE;
        $page = array_slice($rows, 0, self::PAGE);

        $page = $this->named($page);
        $last = $page === [] ? null : end($page);

        return [
            'items' => array_map(fn ($r) => $this->shape($r), $page),
            'next' => $more && $last !== null ? $this->encodeCursor((string) $last['at'], (string) $last['kind'], (int) $last['id']) : null,
        ];
    }

    /** the rows older than the cursor, in the order (time desc, kind asc, id desc) */
    private function before($query, string $column, string $kind, ?array $after): void
    {
        if ($after === null) {
            return;
        }
        [$ts, $cursorKind, $id] = $after;
        $query->where(function ($w) use ($column, $kind, $ts, $cursorKind, $id) {
            $w->where($column, '<', $ts);
            if ($kind > $cursorKind) {
                $w->orWhere($column, '=', $ts);
            } elseif ($kind === $cursorKind) {
                $w->orWhere(fn ($same) => $same->where($column, '=', $ts)->where('id', '<', $id));
            }
        });
    }

    /** the other side of each transfer and the method of each top-up, one read per kind */
    private function named(array $page): array
    {
        $userIds = $agencyIds = $gatewayIds = [];
        foreach ($page as $r) {
            if (isset($r['_to'])) {
                [$type, $id] = $r['_to'];
                if ($type === 'agency') {
                    $agencyIds[$id] = $id;
                } else {
                    $userIds[$id] = $id;
                }
            }
            if (isset($r['_gateway'])) {
                $gatewayIds[$r['_gateway']] = $r['_gateway'];
            }
        }
        $users = $userIds === [] ? collect() : User::query()->whereIn('id', array_values($userIds))->get()->keyBy('id');
        $agencies = $agencyIds === [] ? collect() : DB::table('agencies')->whereIn('id', array_values($agencyIds))->get(['id', 'name', 'img'])->keyBy('id');
        $gateways = $gatewayIds === [] ? collect() : DB::table('payment_coins')->whereIn('id', array_values($gatewayIds))->get(['id', 'title', 'photo'])->keyBy('id');

        foreach ($page as &$r) {
            if (isset($r['_to'])) {
                [$type, $id] = $r['_to'];
                $row = $type === 'agency' ? $agencies->get($id) : $users->get($id);
                $r['counterparty'] = [
                    'name' => (string) ($row->name ?? ''),
                    'image' => $type === 'agency' ? (string) ($row->img ?? '') : ($row === null ? '' : (string) (\App\Support\Avatar::of($row) ?? '')),
                    'shape' => $type === 'agency' ? 'square' : 'circle',
                ];
            }
            if (isset($r['_gateway'])) {
                $g = $gateways->get($r['_gateway']);
                $r['counterparty'] = ['name' => (string) ($g->title ?? ''), 'image' => (string) ($g->photo ?? ''), 'shape' => 'square'];
            }
        }
        unset($r);

        return $page;
    }

    private function shape(array $r): array
    {
        return [
            'kind' => $r['kind'],
            'id' => $r['id'],
            'coins' => $r['coins'],
            'usd' => $r['usd'],
            'status' => $r['status'],
            'at' => \Carbon\Carbon::parse($r['at'])->toIso8601String(),
            'counterparty' => $r['counterparty'] ?? null,
        ];
    }

    private function encodeCursor(string $ts, string $kind, int $id): string
    {
        return rtrim(strtr(base64_encode($ts . '|' . $kind . '|' . $id), '+/', '-_'), '=');
    }

    /** @return array{0:string,1:string,2:int}|null a cursor that is not one of ours is no cursor (the first page) */
    private function decodeCursor(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '' || strlen($cursor) > 120) {
            return null;
        }
        $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
        $parts = $raw === false ? [] : explode('|', $raw);
        if (count($parts) !== 3 || ! in_array($parts[1], self::KINDS, true) || preg_match('/\A\d{1,18}\z/', $parts[2]) !== 1 || strtotime($parts[0]) === false) {
            return null;
        }

        return [$parts[0], $parts[1], (int) $parts[2]];
    }
}
