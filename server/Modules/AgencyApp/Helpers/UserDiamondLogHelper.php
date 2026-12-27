<?php

namespace Modules\AgencyApp\Helpers;

use Modules\AgencyApp\Enum\UserDiamondLogType;
use Modules\AgencyApp\Entities\UserDiamondLog;
use DB;


class UserDiamondLogHelper
{
    public static function logByType(
        int $userId,
        float $amount,
        float $diamondBefore,
        UserDiamondLogType $type,
        ?int $getById = null,
        ?float $coin = null,

    ): void {
        $meta = $type->meta();

        $logData = [
            'user_id'       => $userId,
            'amount'        => $amount,
            'diamond_before' => $diamondBefore,
            'type'          => $type->value,
            'sub_type'      => $meta['sub_type'],
            'item_name'     =>  $meta['item_name'],
            'get_by_id' => $getById,
            'coin'     => $coin,
        ];

        UserDiamondLog::create($logData);
    }

    /**
     * A bulk insert bypasses Eloquent, so the timestamps have to be written by
     * hand. Without them the row lands with created_at NULL, which drops it out
     * of every date filter over the ledger and out of the all_user_logs view's
     * ordering - logByType() above, being an Eloquent create(), never had the
     * problem, and the two must produce the same row.
     */
    public static function bulkLogByType($receivedUsers, $featureType, $totalPrice, $senderUserId, $coin = null): void {
        $now  = now();
        $meta = $featureType->meta();

        // diamond_before came from $receivedUser->getMonthlyDiamondReceived(),
        // which is one SUM query PER receiver - a room-wide send to 20 mics ran
        // 20 of them inside the gift transaction. Same aggregate, same month and
        // year source, read once and grouped by user.
        $monthlyBefore = self::monthlyReceivedFor($receivedUsers->pluck('id')->all());

        $logsData = $receivedUsers->map(function ($receivedUser) use ($featureType, $totalPrice, $senderUserId, $coin, $now, $meta, $monthlyBefore) {
            return [
                'user_id'        => $receivedUser->id,
                'amount'         => $totalPrice,
                'diamond_before' => $monthlyBefore[(int) $receivedUser->id] ?? 0,
                'type'           => $featureType->value,
                'sub_type'       => $meta['sub_type'],
                'item_name'      => $meta['item_name'],
                'get_by_id'      => $senderUserId,
                'coin'           => $coin,
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        })->toArray();

        DB::table('user_diamond_logs')->insert($logsData);
    }

    /**
     * user id => diamonds received this month, summed across the user's rows the
     * way User::getMonthlyDiamondReceived() sums them (a host who changed agency
     * mid-month has one row per agency, and both count).
     *
     * @param  array<int, int|string> $userIds
     * @return array<int, float>
     */
    private static function monthlyReceivedFor(array $userIds): array
    {
        if (empty($userIds)) {
            return [];
        }

        $now = now();

        $rows = DB::table('monthly_diamond_receives')
            ->selectRaw('user_id, SUM(monthly_diamond_received) as total')
            ->whereIn('user_id', $userIds)
            ->where('month', $now->month)
            ->where('year', $now->year)
            ->groupBy('user_id')
            ->get();

        $byUser = [];
        foreach ($rows as $row) {
            $byUser[(int) $row->user_id] = $row->total;
        }

        return $byUser;
    }
}
