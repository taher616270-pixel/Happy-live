<?php

namespace Modules\Events\Services;

use Modules\Events\Ports\EventRewardReports;
use Modules\Wallet\Enum\UserCoinLogType;
use App\Helpers\UserCommon;
use Modules\Events\Transformers\ReportEventResource;
use Illuminate\Support\Facades\DB;
use Modules\Events\Entities\WinnerReward;
use Modules\Events\Support\EventRewardKinds;

class EventRewardReportsService implements EventRewardReports
{
    public function list(string $type, ?int $id, int $perPage, int $page): array
    {
        if ($type === 'weekly_star') {
            $query = WinnerReward::where('type', 'weekly_star')
                ->orWhere('type', null)
                ->with('winner', 'reward');
        } elseif ($list = EventRewardKinds::list($type)) {
            // an event add-on keeps its prizes in its own table and answers for them (the PK event's)
            return $list($id, $perPage, $page);
        } else {
            return ['items' => [], 'total' => 0];
        }

        $paginator = $query->when($id !== null, fn ($q) => $q->where('id', $id))
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()
                ->map(fn ($row) => (new ReportEventResource($row))->resolve())
                ->values()
                ->all(),
            'total' => $paginator->total(),
        ];
    }

    public function userCoinReport(int $userId, ?string $startDate, ?string $endDate): array
    {
        // the rows other features registered (the daily prize's, ...) come first, the events' own last: the order the report always had
        $rows = [];
        foreach (CoinReportSources::all() as $type => $query) {
            $rows = array_merge($rows, $this->coinRows($query($userId), $type, $startDate, $endDate));
        }

        return array_merge(
            $rows,
            $this->coinRows(
                WinnerReward::query()
                    ->whereHas('winnerRow', fn ($q) => $q->where('user_id', $userId))
                    ->whereHas('reward', fn ($q) => $q->where('type', 'coins')),
                'events',
                $startDate,
                $endDate
            )
        );
    }

    /** @return list<array<string,mixed>> */
    private function coinRows($query, string $type, ?string $startDate, ?string $endDate): array
    {
        $query->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
            $q->whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate);
        });

        return $query->get()
            ->map(fn ($item) => (new \Modules\Wallet\Http\Resources\EventCoinsReportResource($item, $type))->resolve())
            ->all();
    }

    /**
     * lockForUpdate() inside the transaction is the idempotency claim: a second, concurrent submit of the same reward id
     * blocks on this row until the first one commits and deletes it, then finds nothing and no-ops.
     */
    public function reclaim(string $type, int $rewardId): bool
    {
        return $this->reclaimOrReason($type, $rewardId) === null;
    }

    /**
     * The same take-back, saying why it refused: null = done (or nothing to do), else the lang key of the reason the admin sees.
     * The admin button asks this; reclaim() is its yes/no.
     */
    public function reclaimOrReason(string $type, int $rewardId): ?string
    {
        return DB::transaction(function () use ($type, $rewardId): ?string {
            $kind = null;
            if ($type === 'weekly') {
                $winnerReward = WinnerReward::query()->lockForUpdate()->find($rewardId);
            } elseif ($kind = EventRewardKinds::reclaim($type)) {
                $winnerReward = ($kind['find'])($rewardId);
            } else {
                return 'events::dashboard.reward_winner_not_found';
            }

            if (! $winnerReward) {
                // claimed by a concurrent submit, or never existed: a no-op, not a failure
                return null;
            }

            // an add-on's own prize row resolves its winner itself (the PK prize has two historical shapes of pk_winner_id)
            $winner = $kind !== null
                ? ($kind['winner'])($winnerReward)
                : $winnerReward->winner;

            if (! $winner) {
                // leave the prize and its only record standing rather than declare it collected
                return 'events::dashboard.reward_winner_not_found';
            }

            $receiveType = $kind !== null ? $kind['receive'] : 'weekly-star';
            $reward = $winnerReward->reward;

            if ($reward->type == 'coins') {
                $logType = $kind !== null ? ($kind['log'])() : UserCoinLogType::WEEKLY_STAR;

                if (! \Modules\Wallet\Services\Ledger\CoinReclaim::reclaim($winner, (int) $reward->target, $logType)) {
                    return 'events::dashboard.insufficient_balance_for_take_back';
                }
            } elseif ($reward->type == 'vip') {
                \App\Support\Rewards\PrizeKinds::of('vip')->revoke($winner, $reward->target, $receiveType);
            } elseif ($reward->type == 'ware') {
                app(\Modules\Mall\Support\Packs\PackGrant::class)->removeEventsWareFromUser($winner, $reward->target, $receiveType, app(\Modules\Mall\Contracts\WareCatalog::class)->valueOf($reward->target, 'type'));
            }
            $winnerReward->delete();

            return null;
        });
    }
}
