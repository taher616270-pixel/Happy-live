<?php

namespace Modules\VoiceRooms\Tests\Support;

use Carbon\Carbon;
use Modules\Gifts\Entities\GiftLog;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * The two queries the gifts a user received were read with before they went through the GiftLedger port
 * (GiftLogRepository::listGiftReceiveLive / listGiftReceiveAudio, deleted when nothing but the port read them). Kept ONLY as the
 * oracle of the tests that pin the ledger's page to the page those queries gave: a copy, not a second implementation.
 */
final class LegacyGiftReceiveLists
{
    public static function live($userId, $startDate, $endDate, $perPage, $page)
    {
        return self::page($userId, $startDate, $endDate, $perPage, $page, 'live');
    }

    public static function audio($userId, $startDate, $endDate, $perPage, $page)
    {
        return self::page($userId, $startDate, $endDate, $perPage, $page, 'audio');
    }

    private static function page($userId, $startDate, $endDate, $perPage, $page, string $roomType)
    {
        $start = $startDate ? Carbon::parse($startDate)->startOfDay() : null;
        $end = $endDate ? Carbon::parse($endDate)->endOfDay() : null;

        $query = GiftLog::query()
            ->where('receiver_id', $userId)
            ->when($start !== null && $end !== null, function ($q) use ($start, $end) {
                $q->whereBetween('created_at', [$start, $end]);
            })
            ->whereHas('room', function ($q) use ($roomType) {
                $q->where('type', $roomType);
            });

        if ($roomType === 'live') {
            $query->selectRaw('sender_id, room_id,created_at,giftId,SUM( giftPrice) AS total')
                ->groupBy('sender_id', LedgerNames::PLACE_COLUMN, 'giftId', 'created_at')
                ->orderByDesc('created_at');
        } else {
            $query->selectRaw('sender_id,created_at, room_id,giftId,SUM( giftPrice) AS total')
                ->orderByDesc('created_at')
                ->groupBy('sender_id', LedgerNames::PLACE_COLUMN, 'giftId', 'created_at');
        }

        return $query->with(['room', 'sender', 'gift'])->paginate($perPage, ['*'], 'page', $page);
    }
}
