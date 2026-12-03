<?php

namespace Modules\Levels\Tests\Feature\Wallet;

use App\Models\User;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RevokeOutcome;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardGranter;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Entities\WinnerLevelInterval;
use Modules\Levels\Jobs\RewardWinnerLevel;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Modules\Levels\Services\LevelRewardOnce;
use Tests\TestCase;

/**
 * #1278: a level reward is given to a user ONCE. Two runs of the same job (a double dispatch, a retry after the job died at its end)
 * used to give everything twice; and RewardWinnerLevel died at its last line on a relation that does not exist, after it had given
 * everything, which is what made the queue run it again.
 */
class LevelRewardsAreGivenOnceTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Wallet');
    }

    protected function tearDown(): void
    {
        LevelRewardOnce::$waitSeconds = 60;
        parent::tearDown();
    }

    private function user(): User
    {
        return User::factory()->create(['coin_balance' => 1000]);
    }

    /** a reward interval with a coin reward, a vip and a ware; granters that count what they were asked */
    private function setUpInterval(int $type): array
    {
        $id = DB::table('level_intervals')->insertGetId(['name' => 'i1278', 'min' => 1, 'max' => 100, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['coins', 25], ['vip', 501], ['ware', 502]] as [$kind, $target]) {
            DB::table('reward_level_intervals')->insert(['level_interval_id' => $id, 'type' => $kind, 'target' => $target, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        $calls = new \ArrayObject();
        \Modules\Levels\Tests\Support\LevelRewardKinds::bind($this->app, function (string $kind, int $userId) use ($calls) {
            $calls[] = [$kind, $userId];

            return GrantOutcome::granted();
        }, 'vip', 'ware');

        return [$id, $calls];
    }

    private function balance(User $user): float
    {
        return (float) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    public function test_the_level_reward_job_run_twice_gives_everything_once(): void
    {
        $user = $this->user();
        [, $calls] = $this->setUpInterval(9401);
        (app()->instance(\Modules\Levels\Services\LevelNotifier::class, app(\Modules\Levels\Services\LevelNotifier::class) instanceof \Mockery\MockInterface ? app(\Modules\Levels\Services\LevelNotifier::class) : \Mockery::mock(\Modules\Levels\Services\LevelNotifier::class)))->shouldReceive('levelReward')->once()->with($user->id, 9401, 5, 'coins');

        (new RewardWinnerLevel($user->id, 5, 9401))->handle();
        (new RewardWinnerLevel($user->id, 5, 9401))->handle();

        $this->assertSame(1025.0, $this->balance($user), 'the 25 coins came twice');
        $this->assertCount(2, $calls, 'the vip and the ware were given twice');
        $this->assertSame(3, WinnerLevelInterval::where('user_id', $user->id)->count());
    }

    public function test_the_interval_job_run_twice_gives_everything_once(): void
    {
        $user = $this->user();
        [, $calls] = $this->setUpInterval(9402);

        (new RewardWinnerLevelInterval($user->id, 5, 9402))->handle();
        (new RewardWinnerLevelInterval($user->id, 5, 9402))->handle();

        $this->assertSame(1025.0, $this->balance($user));
        $this->assertCount(2, $calls);
        $this->assertSame(3, WinnerLevelInterval::where('user_id', $user->id)->count());
    }

    public function test_the_level_reward_job_no_longer_dies_at_its_last_line_after_giving(): void
    {
        $user = $this->user();
        $this->setUpInterval(9403);
        (app()->instance(\Modules\Levels\Services\LevelNotifier::class, app(\Modules\Levels\Services\LevelNotifier::class) instanceof \Mockery\MockInterface ? app(\Modules\Levels\Services\LevelNotifier::class) : \Mockery::mock(\Modules\Levels\Services\LevelNotifier::class)))->shouldReceive('levelReward')->once()->with($user->id, 9403, 7, 'coins');

        (new RewardWinnerLevel($user->id, 7, 9403))->handle();   // used to throw "property type on null" after the rewards were written

        $this->assertSame(1025.0, $this->balance($user));
    }

    public function test_an_interval_with_no_rewards_gives_and_announces_nothing(): void
    {
        $user = $this->user();
        DB::table('level_intervals')->insert(['name' => 'empty', 'min' => 1, 'max' => 100, 'type' => 9404, 'created_at' => now(), 'updated_at' => now()]);
        (app()->instance(\Modules\Levels\Services\LevelNotifier::class, app(\Modules\Levels\Services\LevelNotifier::class) instanceof \Mockery\MockInterface ? app(\Modules\Levels\Services\LevelNotifier::class) : \Mockery::mock(\Modules\Levels\Services\LevelNotifier::class)))->shouldReceive('levelReward')->never();

        (new RewardWinnerLevel($user->id, 5, 9404))->handle();

        $this->assertSame(0, WinnerLevelInterval::where('user_id', $user->id)->count());
    }

    public function test_another_user_still_gets_the_same_interval(): void
    {
        $first = $this->user();
        $second = $this->user();
        [, $calls] = $this->setUpInterval(9405);
        (app()->instance(\Modules\Levels\Services\LevelNotifier::class, app(\Modules\Levels\Services\LevelNotifier::class) instanceof \Mockery\MockInterface ? app(\Modules\Levels\Services\LevelNotifier::class) : \Mockery::mock(\Modules\Levels\Services\LevelNotifier::class)))->shouldReceive('levelReward')->twice();

        (new RewardWinnerLevel($first->id, 5, 9405))->handle();
        (new RewardWinnerLevel($second->id, 5, 9405))->handle();

        $this->assertSame(1025.0, $this->balance($second));
        $this->assertCount(4, $calls);
    }

    public function test_two_intervals_of_different_types_on_the_same_range_are_each_rewarded_once(): void
    {
        // adam's case: the "taken" check must be about THIS interval, not about the range (min/max) alone
        $user = $this->user();
        (app()->instance(\Modules\Levels\Services\LevelNotifier::class, app(\Modules\Levels\Services\LevelNotifier::class) instanceof \Mockery\MockInterface ? app(\Modules\Levels\Services\LevelNotifier::class) : \Mockery::mock(\Modules\Levels\Services\LevelNotifier::class)))->shouldReceive('levelReward');
        foreach ([9411, 9412] as $type) {
            $id = DB::table('level_intervals')->insertGetId(['name' => 'same-range', 'min' => 1, 'max' => 10, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('reward_level_intervals')->insert(['level_interval_id' => $id, 'type' => 'coins', 'target' => 50, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        (new RewardWinnerLevel($user->id, 5, 9411))->handle();
        (new RewardWinnerLevel($user->id, 5, 9412))->handle();
        (new RewardWinnerLevel($user->id, 5, 9412))->handle();   // a replay of the second

        $this->assertSame(1100.0, $this->balance($user), 'each interval paid once: 2 x 50');
        $this->assertSame(2, WinnerLevelInterval::where('user_id', $user->id)->count());
    }

    public function test_a_worker_that_cannot_get_the_lock_gives_nothing_and_fails_to_be_retried(): void
    {
        $user = $this->user();
        [$intervalId, $calls] = $this->setUpInterval(9406);
        LevelRewardOnce::$waitSeconds = 1;
        $held = Cache::lock("level-reward:{$user->id}:{$intervalId}", 30);
        $this->assertTrue($held->get());

        try {
            (new RewardWinnerLevel($user->id, 5, 9406))->handle();
            $this->fail('the second worker must wait for the first and give up, not run beside it');
        } catch (LockTimeoutException $e) {
            $this->assertCount(0, $calls);
            $this->assertSame(1000.0, $this->balance($user));
        } finally {
            $held->release();
        }

        (app()->instance(\Modules\Levels\Services\LevelNotifier::class, app(\Modules\Levels\Services\LevelNotifier::class) instanceof \Mockery\MockInterface ? app(\Modules\Levels\Services\LevelNotifier::class) : \Mockery::mock(\Modules\Levels\Services\LevelNotifier::class)))->shouldReceive('levelReward')->once();
        (new RewardWinnerLevel($user->id, 5, 9406))->handle();   // the retry
        $this->assertSame(1025.0, $this->balance($user));
    }

    public function test_the_lock_is_let_go_even_when_the_giving_throws(): void
    {
        $user = $this->user();
        [$intervalId] = $this->setUpInterval(9407);
        $interval = \Modules\Levels\Entities\LevelInterval::findOrFail($intervalId);

        try {
            LevelRewardOnce::run($user->id, $interval, function () {
                throw new \RuntimeException('a grant failed');
            });
        } catch (\RuntimeException $e) {
        }

        $again = Cache::lock("level-reward:{$user->id}:{$intervalId}", 5);
        $this->assertTrue($again->get(), 'a failed run must not leave the interval locked for ten minutes');
        $again->release();
    }
}
