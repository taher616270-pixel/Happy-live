<?php

declare(strict_types=1);

namespace Modules\Moment\Services;

use Modules\Moment\Transformers\MomentGiftResource;
use Modules\Wallet\Support\DiamondStatisticsSources;
use Modules\Moment\Entities\MomentUserGift;

/** The moment-gifts tab (3) of the wallet's "diamonds received" statistics: what WalletService::diamondsStatistic used to read itself. */
final class MomentDiamondStatistics
{
    public const TAB = 3;

    public static function register(): void
    {
        DiamondStatisticsSources::register(self::TAB, 'moments', function ($userId, $start, $end, $perPage, $page): array {
            $list = MomentUserGift::selectRaw('user_id, moment_id, gift_id, SUM(num) as total')
                ->whereHas('moment', function ($q) use ($userId) {
                    $q->where('user_id', $userId);
                })
                ->groupBy('user_id', 'moment_id', 'gift_id')
                ->with(['user'])
                ->paginate($perPage, ['*'], 'page', $page);

            $cards = \App\Support\FeatureCalls::call('gift_catalogue.find_many', new \Illuminate\Support\Collection(), $list->getCollection()->pluck('gift_id'));
            $list->getCollection()->each(fn ($row) => $row->gift_name = $cards[(int) $row->gift_id]->name ?? '');

            return ['total' => $list->sum('total'), 'list' => MomentGiftResource::collection($list)];
        });
    }
}
