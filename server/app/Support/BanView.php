<?php

namespace App\Support;

use App\Models\Ban;
use Carbon\CarbonInterval;

/**
 * How a bans row reads on the panel (the bans list and the user's ban history),
 * so both say the same thing about the same row.
 */
class BanView
{
    /** Written by screens that no longer exist (network bans, route "action" bans): history, not enforced. */
    public const LEGACY_TYPES = ['ip', 'action'];

    /** @return 'legacy'|'lifted'|'active'|'expired' */
    public static function status(Ban $ban): string
    {
        if (in_array($ban->type, self::LEGACY_TYPES, true)) {
            return 'legacy';
        }
        if ($ban->lifted_at !== null) {
            return 'lifted';
        }
        $endsAt = $ban->endsAt();

        return $endsAt === null || $endsAt->isFuture() ? 'active' : 'expired';
    }

    public static function typeLabel(Ban $ban): string
    {
        if ($ban->type === 'restriction' && BanRestrictions::is((string) $ban->restriction)) {
            return __('Custom ban') . ': ' . \App\Support\BanRestrictions::label((string) $ban->restriction);
        }

        return match ($ban->type) {
            'normal' => __('normal'),
            'device' => __('device'),
            'ip' => __('ip'),
            default => __('Legacy'),
        };
    }

    /**
     * "Permanent", or the length ("1 day"). A lifted ban reads "Lifted after 2 minutes":
     * lifting trims bans.duration to the whole hours served (0 inside the first hour), so
     * the stored number is not the planned length.
     */
    public static function duration(Ban $ban): string
    {
        if ($ban->lifted_at !== null && $ban->created_at !== null) {
            $minutes = max(1, (int) $ban->created_at->diffInMinutes($ban->lifted_at, true));

            return __('Lifted after :time', ['time' => self::human($minutes)]);
        }

        $endsAt = $ban->endsAt();
        if ($endsAt === null) {
            return __('Permanent');
        }

        return self::human(max(1, (int) $ban->created_at->diffInMinutes($endsAt, true)));
    }

    private static function human(int $minutes): string
    {
        return CarbonInterval::minutes($minutes)->cascade()->locale(app()->getLocale())->forHumans(['parts' => 2]);
    }
}
