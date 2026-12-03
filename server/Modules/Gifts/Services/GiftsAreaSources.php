<?php

namespace Modules\Gifts\Services;

use Modules\AdminPositions\Support\Area\AreaBoards;
use Carbon\CarbonInterface;
use Modules\Gifts\Entities\GiftLog;

/**
 * What the gifts feature shows inside a country of the administrative positions: the boards of its most generous senders and its best
 * receivers over the last 30 days. The positions feature draws the page and knows none of it (Modules\AdminPositions\Support\Area\AreaBoards); registered
 * from GiftsServiceProvider::boot().
 */
final class GiftsAreaSources
{
    public static function register(): void
    {
        AreaBoards::register('topSenders', fn (int $countryId, CarbonInterface $from, CarbonInterface $to): array => self::topSenders($countryId, $from, $to));
        AreaBoards::register('topReceivers', fn (int $countryId, CarbonInterface $from, CarbonInterface $to): array => self::topReceivers($countryId, $from, $to));
    }

    /** @return list<array{name: string, image: ?string, value: string}> */
    private static function topSenders(int $countryId, CarbonInterface $from, CarbonInterface $to): array
    {
        return GiftLog::select('sender_id')
            ->selectRaw('SUM(giftPrice) as total_sent')
            ->join('users', 'gift_logs.sender_id', '=', 'users.id')
            ->where('users.country_id', $countryId)
            ->whereBetween('gift_logs.created_at', [$from, $to])
            ->groupBy('sender_id')
            ->having('total_sent', '>', 0)
            ->orderByDesc('total_sent')
            ->limit(3)
            ->with([
                'sender:id,name,country_id',
                'sender.profile:id,user_id,avatar',
            ])
            ->get()
            ->map(fn ($s) => [
                'name' => $s->sender?->name ?? '-',
                'image' => \App\Support\Avatar::of($s->sender),
                'value' => number_format(($s->total_sent ?? 0) / 1000, 1) . 'K',
            ])->values()->all();
    }

    /** @return list<array{name: string, image: ?string, value: string}> */
    private static function topReceivers(int $countryId, CarbonInterface $from, CarbonInterface $to): array
    {
        return GiftLog::select('gift_logs.receiver_id')
            ->selectRaw('SUM(gift_logs.giftPrice) as total_sent')
            ->join('users', 'gift_logs.receiver_id', '=', 'users.id')
            ->where('users.country_id', $countryId)
            ->whereBetween('gift_logs.created_at', [$from, $to])
            ->groupBy('gift_logs.receiver_id')
            ->having('total_sent', '>', 0)
            ->orderByDesc('total_sent')
            ->limit(3)
            ->get()
            ->load([
                'receiver:id,name,country_id',
                'receiver.profile:id,user_id,avatar',
            ])
            ->map(fn ($r) => [
                'name' => $r->receiver?->name ?? '-',
                'image' => \App\Support\Avatar::of($r->receiver),
                'value' => number_format(($r->total_sent ?? 0) / 1000, 1) . 'K',
            ])->values()->all();
    }
}
