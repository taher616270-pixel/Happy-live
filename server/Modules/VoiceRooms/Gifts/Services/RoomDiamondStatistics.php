<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Services;

use Modules\VoiceRooms\Gifts\Http\Resources\AudioGiftsListResource;
use Modules\Wallet\Support\DiamondStatisticsSources;
use Carbon\Carbon;

/**
 * The two room gift tabs of the wallet's "diamonds received" statistics (1 live, 2 audio): what WalletService::diamondsStatistic
 * used to read through GiftLogRepository. The window is the day-wide range of the two dates the app sends and applies only
 * when both are given (RoomGiftLedger::listReceived).
 */
final class RoomDiamondStatistics
{
    public const TAB_LIVE = 1;
    public const TAB_AUDIO = 2;

    public static function register(): void
    {
        DiamondStatisticsSources::register(self::TAB_LIVE, 'rooms', fn ($userId, $start, $end, $perPage, $page) => self::tab($userId, $start, $end, $perPage, $page, 'live'));
        DiamondStatisticsSources::register(self::TAB_AUDIO, 'rooms', fn ($userId, $start, $end, $perPage, $page) => self::tab($userId, $start, $end, $perPage, $page, 'audio'));
    }

    private static function tab($userId, $start, $end, $perPage, $page, string $kind): array
    {
        $list = RoomGiftLedger::listReceived(
            (int) $userId,
            $start ? Carbon::parse($start)->startOfDay() : null,
            $end ? Carbon::parse($end)->endOfDay() : null,
            $perPage === null ? 15 : (int) $perPage,
            $page === null ? 1 : (int) $page,
            $kind
        );

        return ['total' => $list->sum('total'), 'list' => AudioGiftsListResource::collection($list)];
    }
}
