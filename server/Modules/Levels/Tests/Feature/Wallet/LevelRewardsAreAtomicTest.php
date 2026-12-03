<?php

namespace Modules\Levels\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\AdminPositions\Country\Actions\Admin\DedicateCountryRewardAction;
use Modules\HostLevel\Http\Services\HostLevelService;
use Modules\Levels\Entities\WinnerLevelInterval;
use Modules\Levels\Jobs\RewardWinnerLevel;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#623 (Mariam): the level, interval, host-level and country-admin coin rewards wrote
 * `$user->coin_balance += target; $user->save()` on a model nobody locked, so whatever the user spent in between came back
 * (1000, spend 900, a 10-coin reward -> 1010 where 110 is right) and the ledger "before" was the stale 1000.
 *
 * Every test builds the old shape on purpose: the user is loaded with 1000, then 900 is spent atomically BEFORE the
 * reward runs (or between two rewards of the same job), exactly as a gift or a shop purchase does.
 */
class LevelRewardsAreAtomicTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Vip', 'AdminPositions');
    }

    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    private int $seq = 0;

    private function user(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'i623-' . ++$this->seq, 'uid' => 'I623' . random_int(100000, 999999) . $this->seq, 'coin_balance' => 1000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function spend(int $userId, int $coins): void
    {
        DB::table('users')->where('id', $userId)->decrement('coin_balance', $coins);
    }

    private function balance(int $userId): float
    {
        return (float) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function lastLog(int $userId): object
    {
        return DB::table('user_coin_logs')->where('user_id', $userId)->latest('id')->first();
    }

    private function interval(int $type, int $coins1, int $coins2): int
    {
        $id = DB::table('level_intervals')->insertGetId(['name' => 'i623', 'min' => 1, 'max' => 100, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$coins1, $coins2] as $c) {
            DB::table('reward_level_intervals')->insert(['level_interval_id' => $id, 'type' => 'coins', 'target' => $c, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    /** Spend 900 once, right after the first reward row of the job is recorded (between its two coin rewards). */
    private function spendBetweenRewards(int $userId): void
    {
        $done = false;
        Event::listen('eloquent.created: ' . WinnerLevelInterval::class, function () use ($userId, &$done) {
            if (! $done) {
                $done = true;
                $this->spend($userId, 900);
            }
        });
    }

    public function test_host_level_reward_adds_to_the_balance_as_it_is_now(): void
    {
        $user = $this->user();
        $stale = User::findOrFail($user->id);
        $this->spend($user->id, 900);
        $reward = new \stdClass();
        $reward->type = 'coins';
        $reward->target = 10;

        (new HostLevelService())->assignReward($stale, [$reward]);

        $this->assertSame(110.0, $this->balance($user->id), 'the 900 the user spent came back');
        $log = $this->lastLog($user->id);
        $this->assertSame(100.0, (float) $log->amount_before, 'the ledger "before" is the balance the reward landed on');
        $this->assertSame(10.0, (float) $log->amount);
        $this->assertSame(110.0, (float) $stale->coin_balance, 'the caller model is brought in line');
    }

    public function test_level_reward_job_does_not_bring_back_what_was_spent_between_its_rewards(): void
    {
        $user = $this->user();
        $this->interval(9101, 10, 20);
        $this->spendBetweenRewards($user->id);

        try {
            (new RewardWinnerLevel($user->id, 5, 9101))->handle();
        } catch (\Throwable $e) {
            // the notification at the very end is not what is measured; both coin rewards are written before it
        }

        $this->assertSame(130.0, $this->balance($user->id), '1000 + 10 - 900 + 20');
        $logs = DB::table('user_coin_logs')->where('user_id', $user->id)->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([1000.0, 110.0], $logs->map(fn ($l) => (float) $l->amount_before)->all(), 'each ledger line starts from the balance it was added to');
    }

    public function test_level_interval_reward_job_does_not_bring_back_what_was_spent_between_its_rewards(): void
    {
        $user = $this->user();
        $this->interval(9102, 10, 20);
        $this->spendBetweenRewards($user->id);

        (new RewardWinnerLevelInterval($user->id, 5, 9102))->handle();

        $this->assertSame(130.0, $this->balance($user->id), '1000 + 10 - 900 + 20');
        $logs = DB::table('user_coin_logs')->where('user_id', $user->id)->orderBy('id')->get();
        $this->assertSame([1000.0, 110.0], $logs->map(fn ($l) => (float) $l->amount_before)->all());
    }

    public function test_country_admin_dedicate_reward_adds_to_the_balance_as_it_is_now(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'i623-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'i623',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(\App\Models\Admin::find($adminId), 'admin');
        $user = $this->user();
        $stale = User::findOrFail($user->id);
        $this->spend($user->id, 900);

        $action = new DedicateCountryRewardAction();
        $m = new \ReflectionMethod($action, 'dedicateToUser');
        $m->setAccessible(true);
        $m->invoke($action, 'coin', '10', 0, $stale);

        $this->assertSame(110.0, $this->balance($user->id), 'the 900 the user spent came back');
        $this->assertSame(100.0, (float) $this->lastLog($user->id)->amount_before);
    }
}
