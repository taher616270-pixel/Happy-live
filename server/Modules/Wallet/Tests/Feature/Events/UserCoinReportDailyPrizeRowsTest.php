<?php

namespace Modules\Wallet\Tests\Feature\Events;

use Modules\Events\Ports\EventRewardReports;
use Modules\Wallet\Http\Resources\EventCoinsReportResource;
use App\Models\User;
use Modules\Wallet\Support\UserCoinReportSources;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Entities\DailyUserGift;
use Modules\Events\Entities\WinnerReward;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * Neither the base nor the events feature names the daily prize: the daily prize registers its coin rows with the base's UserCoinReportSources. On real rows the
 * report is what it always was: the daily-prize coin rows first, the events' own after, the same rows, the same order, the same window.
 */
class UserCoinReportDailyPrizeRowsTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['daily_user_gifts']);
    }

    use DatabaseTransactions, FillsRows;

    private int $seq = 0;

    private function daily(int $userId, string $type, int $target, string $at): int
    {
        return $this->fillRow('daily_user_gifts', ['user_id' => $userId, 'gift_type' => $type, 'target' => $target, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function weekly(int $userId, int $coins, string $at): int
    {
        $rewardId = DB::table('rewards')->insertGetId(['type' => 'coins', 'level' => 1, 'target' => (string) $coins, 'created_at' => $at, 'updated_at' => $at]);
        $winner = DB::table('winners')->insertGetId(['weekly_star_id' => 7000000 + ++$this->seq, 'user_id' => $userId, 'level' => 1, 'created_at' => $at, 'updated_at' => $at]);

        return DB::table('winner_rewards')->insertGetId(['winner_id' => $winner, 'reward_id' => $rewardId, 'type' => 'weekly_star', 'created_at' => $at, 'updated_at' => $at]);
    }

    /** the report as EventRewardReportsService built it before the registry: the daily prize named inline */
    private function legacy(int $userId, ?string $start, ?string $end): array
    {
        $rows = function ($query, string $type) use ($start, $end) {
            $query->when($start && $end, fn ($q) => $q->whereDate('created_at', '>=', $start)->whereDate('created_at', '<=', $end));

            return $query->get()->map(fn ($item) => (new EventCoinsReportResource($item, $type))->resolve())->all();
        };

        return array_merge(
            $rows(DailyUserGift::where(['user_id' => $userId, 'gift_type' => 'coins']), 'daily_prize'),
            $rows(
                WinnerReward::query()->whereHas('winnerRow', fn ($q) => $q->where('user_id', $userId))->whereHas('reward', fn ($q) => $q->where('type', 'coins')),
                'events'
            )
        );
    }

    /** what CoinReportController::eventCoins answers: the registered rows first, the events' own after */
    private function report(int $userId, ?string $start, ?string $end): array
    {
        return array_merge(UserCoinReportSources::rows($userId, $start, $end), app(EventRewardReports::class)->userCoinReport($userId, $start, $end));
    }

    public function test_the_report_is_the_daily_prize_rows_then_the_events_rows_exactly_as_before(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $d1 = $this->daily($user->id, 'coins', 11, '2031-05-02 10:00:00');
        $d2 = $this->daily($user->id, 'coins', 22, '2031-05-20 10:00:00');
        $this->daily($user->id, 'ware', 33, '2031-05-03 10:00:00');
        $this->daily($other->id, 'coins', 44, '2031-05-04 10:00:00');
        $w1 = $this->weekly($user->id, 500, '2031-05-05 10:00:00');
        $w2 = $this->weekly($user->id, 700, '2031-06-05 10:00:00');
        $this->weekly($other->id, 900, '2031-05-06 10:00:00');

        foreach ([[null, null], ['2031-05-01', '2031-05-31'], ['2031-05-10', '2031-05-31'], ['2031-07-01', '2031-07-31']] as [$start, $end]) {
            $this->assertSame($this->legacy($user->id, $start, $end), $this->report($user->id, $start, $end), "window {$start} {$end}");
        }

        $all = $this->report($user->id, null, null);
        $this->assertSame(['daily_prize', 'daily_prize', 'events', 'events'], array_column($all, 'type'));
        $this->assertSame([$d1, $d2, $w1, $w2], array_column($all, 'operation_no'));
        $this->assertSame([11, 22, 500, 700], array_column($all, 'diamonds'));
    }

    public function test_without_the_daily_prize_registration_its_rows_are_gone_and_the_events_rows_stay(): void
    {
        $user = User::factory()->create();
        $this->daily($user->id, 'coins', 11, '2031-05-02 10:00:00');
        $this->weekly($user->id, 500, '2031-05-05 10:00:00');

        $had = UserCoinReportSources::all();
        UserCoinReportSources::forget('daily_prize', 'dailyprize');
        try {
            $this->assertSame(['events'], array_column($this->report($user->id, null, null), 'type'));
        } finally {
            foreach ($had as $type => $query) {
                UserCoinReportSources::register($type, 'dailyprize', $query);
            }
        }
    }

    public function test_a_type_has_one_owner_and_events_is_not_for_a_feature_to_take(): void
    {
        $this->assertArrayHasKey('daily_prize', UserCoinReportSources::all());
        try {
            UserCoinReportSources::register('daily_prize', 'somebody-else', fn () => DailyUserGift::query());
            $this->fail('a second owner must be refused');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(\InvalidArgumentException::class);
        UserCoinReportSources::register('events', 'dailyprize', fn () => DailyUserGift::query());
    }
}
