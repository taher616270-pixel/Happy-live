<?php

namespace Modules\DailyPrize\Http\Controllers\Api;

use App\Helpers\Common;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Modules\DailyPrize\Contracts\GrantsPrize;
use Modules\DailyPrize\Entities\DailyUserGift;
use Modules\DailyPrize\Entities\DailyGiftCount;
use Modules\DailyPrize\Http\Services\DailyPrizeService;

class DailyGiftController extends Controller
{

    public function __construct(private DailyPrizeService $dailyPrizeService) {}

    public function current_day()
    {
        $user = Auth::user();

        //reset daily

        $this->dailyPrizeService->reset($user->id);

        $currentDay = $this->getCurrentDay();


        $check_received = DailyGiftCount::query()
            ->where('user_id', $user->id)
            ->where("day_count", $currentDay)
            ->where('last_active', '>=', now()->subHours(24))
            ->first();
        $data = [
            'total_days'    => $currentDay,
            'current_day'   => ($currentDay % 7 == 0 ? 7 : $currentDay % 7),
            'gift'          => $this->getWeekGifts($currentDay),
            'is_received'   => $check_received != null ? true : false,
        ];
        return Common::apiResponse(1, '', $data);
    }

    public function getWeekGifts(int $currentDay): array
    {
        $DAYS_IN_WEEK = 7;
        $currentWeek = intdiv($currentDay - 1, $DAYS_IN_WEEK);

        $startDay = 1 + ($DAYS_IN_WEEK * $currentWeek);
        $endDay = $startDay + $DAYS_IN_WEEK - 1;

        $gifts = [];

        for ($day = $startDay; $day <= $endDay; $day++) {
            $gifts[] = [
                'day'  => $day,
                'gift' => $this->dailyPrizeService->getListedGift($day) ?? (object) [],
            ];
        }

        return $gifts;
    }
    public function receive_daily_prize()
    {
        $user = Auth::user();

        try {
            // The row is locked and eligibility is judged again on the locked copy, so two concurrent claims cannot both pass.
            // (An affected-rows guard does not work here: MySQL counts changed rows, not matched ones.)
            $outcome = DB::transaction(function () use ($user) {
                // The unique index on user_id makes a concurrent first-ever claim fall back to the winner's row.
                DailyGiftCount::query()->firstOrCreate(['user_id' => $user->id]);
                $existing = DailyGiftCount::query()->where('user_id', $user->id)->lockForUpdate()->first();

                if (!$this->dailyPrizeService->isNewDayFor($existing)) {
                    return ['status' => 'not_yet_eligible'];
                }

                $currentDay = $this->dailyPrizeService->nextDayFor($existing);
                $dailyGift = $this->dailyPrizeService->getDayGift($currentDay);

                // the day moves on whether or not it has a prize: a day with none is counted as the user's day and pays nothing
                if (!$dailyGift) {
                    $existing->update([
                        'last_active' => now(),
                        'day_count'   => $currentDay,
                    ]);

                    return ['status' => 'counted_without_prize'];
                }

                $type = $dailyGift->gift_type;
                $target = $dailyGift->target;
                $expire = $dailyGift->expire;

                // The lock is held to the end of the transaction: a second claim waits, re-reads last_active and is refused.
                $existing->update([
                    'last_active' => now(),
                    'day_count'   => $currentDay,
                ]);

                // a prize whose feature is closed is not there (as if that feature's code did not exist): the day is still the user's day, the streak
                // goes on, and nothing is paid or recorded as received
                if (! $this->dailyPrizeService->isPayableKind($type)) {
                    return ['status' => 'counted_without_prize'];
                }

                $this->assignGiftToUser($type, $user, $target, $expire);

                DailyUserGift::create([
                    'user_id'   => $user->id,
                    'gift_type' => $type,
                    'target'    => $target,
                ]);

                return ['status' => 'granted'];
            });
        } catch (\Exception $exception) {
            // nothing in the claim throws on purpose: whatever reaches here is internal and is not shown to the user
            \Log::error('DailyGiftController: claim failed', ['user_id' => $user->id] + \App\Support\FailureForLog::of($exception));
            return Common::apiResponse(0, __('api_responses.something_went_wrong'), null, 400);
        }

        return match ($outcome['status']) {
            'not_yet_eligible' => Common::apiResponse(0, __('It has not been 24 hours yet to receive the next gift.'), [], 400),
            'counted_without_prize' => Common::apiResponse(1, __('dailyprize::api.day_counted_without_prize'), [], 200),
            default            => Common::apiResponse(1, __('dailyprize::api.prize_received'), [], 200),
        };
    }

    public function getCurrentDay()
    {
        $user = Auth::user();

        // the same "next day" the locked claim uses
        return $this->dailyPrizeService->nextDayFor(
            $this->dailyPrizeService->getUserDailyGiftData($user->id)
        );
    }
    public function assignGiftToUser(mixed $type,  $user, mixed $target, mixed $expire): void
    {
        app(GrantsPrize::class)->grant($type, $user, $target, $expire);
    }
}
