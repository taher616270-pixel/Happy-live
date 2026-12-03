<?php

namespace Modules\DailyPrize\Http\Services;

use Carbon\Carbon;
use Modules\DailyPrize\Entities\DailyGift;
use Modules\DailyPrize\Entities\DailyGiftCount;
use Modules\DailyPrize\Transformers\DailyGiftResource;

class DailyPrizeService
{

    /** A streak survives one missed day: it breaks only when the last claim is more than this many hours old. */
    public const STREAK_GRACE_HOURS = 48;

    /**
     * Restart the streak when the user has not claimed for more than STREAK_GRACE_HOURS. The clock is the streak's own last_active, the
     * field the claim guard compares against. Between 24 and 48 hours the claim just moves to the next day. The reset leaves day_count at 0
     * so the next claim pays day 1, as a new user's does.
     */
    public function reset(int $userId)
    {
        // The row is read under its lock and the break is judged again on that copy: a claim that committed in between keeps its once-a-day limit.
        return \Illuminate\Support\Facades\DB::transaction(function () use ($userId) {
            $dailyGift = DailyGiftCount::query()->where('user_id', $userId)->lockForUpdate()->first();
            if (!$this->streakBrokenFor($dailyGift)) {
                return false;
            }

            $dailyGift->day_count   = 0;
            $dailyGift->last_active = null;
            $dailyGift->save();

            return true;
        });
    }

    /** True when the row has a last claim older than the grace window. */
    public function streakBrokenFor(?DailyGiftCount $dailyGift): bool
    {
        if (!$dailyGift || !$dailyGift->last_active) return false;

        return Carbon::parse($dailyGift->last_active)->addHours(self::STREAK_GRACE_HOURS) <= Carbon::now();
    }

    public function getUserDailyGiftData(int $userId): DailyGiftCount|null
    {
        return DailyGiftCount::query()->where('user_id', $userId)->first();
    }

    /** Is the next gift due, against an already fetched row (so a caller holding the row lock re-checks without an unlocked read). */
    public function isNewDayFor(?DailyGiftCount $dailyGift): bool
    {
        if (!$dailyGift || !$dailyGift->last_active) return true;
        $last_active      = Carbon::parse($dailyGift->last_active);
        $lastActiveAddDay = $last_active->copy()->addHours(24);
        return $lastActiveAddDay <= Carbon::now();
    }

    /**
     * The next day of the streak, against an already fetched row: shared by the read-only `current-day` and the locked claim. The cycle is a
     * fixed week of 7 days (a longer cycle only when the admin made more weeks): the day moves on every day the user checks in, whether or not
     * that day has a prize, and after the last day of the cycle it goes back to 1.
     */
    public function nextDayFor(?DailyGiftCount $dailyGift): int
    {
        if ($dailyGift === null) {
            return 1;
        }

        $currentDay = $this->streakBrokenFor($dailyGift) ? 0 : (int) $dailyGift->day_count;
        if (!$this->isNewDayFor($dailyGift)) {
            return max($currentDay, 1);
        }

        return $currentDay >= $this->cycleLength() ? 1 : $currentDay + 1;
    }

    /** The prize the admin set for exactly this day of the cycle, or null: a day is never given another day's prize. */
    public function getDayGift(int $day): ?DailyGift
    {
        return $this->giftOfDay($day);
    }

    private function giftOfDay(int $day): ?DailyGift
    {
        return DailyGift::query()->selectRaw('daily_gifts.*, (SELECT SUM((type - 1) * 7 + `order`) FROM daily_gifts as dg WHERE dg.id = daily_gifts.id) as day')
            ->having('day', '=', $day)
            ->first();
    }

    /** Days in the cycle: 7 for each week the admin made (one week unless a gift was made under a later week), read from the table. */
    public function cycleLength(): int
    {
        return 7 * max(1, (int) DailyGift::query()->max('type'));
    }

    /**
     * What the screen shows for one day of the week: the prize the admin set for exactly that day, or null when that day has none.
     * It never wraps by the cycle length and never falls back to day 1, so a single prize on day 1 is not repeated on days 2 to 7.
     */
    public function getListedGift(int $day)
    {
        $data = $this->giftOfDay($day);

        return $data != null && $this->isPayableKind((string) $data->gift_type) ? new DailyGiftResource($data) : null;
    }

    /** Coins are the wallet's own and always paid; any other kind is there only while the feature that owns it is on. */
    public function isPayableKind(string $type): bool
    {
        return $type === 'coins' || \Modules\DailyPrize\Support\PrizeTypes::available($type);
    }

}
