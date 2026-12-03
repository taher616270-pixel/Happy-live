<?php

namespace Modules\Levels\Tests\Feature\Ports;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Entities\WinnerLevelInterval;
use Modules\Levels\Jobs\RewardWinnerLevel;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Tests\TestCase;

/**
 * P3 of the rewards engine: the two level reward jobs pay through Rewards::give on the `level_interval` surface, so each reward is a ledger row
 * named by the user, the interval and the stored reward. The numbers are the ones the jobs always paid: the coins land under the reason
 * `level_interval`, and a second run of the same payment gives nothing even when the winner rows are gone.
 */
class LevelRewardsGoThroughTheEngineTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Wallet');
    }

    private function intervalWithCoins(int $type, int ...$amounts): array
    {
        $id = DB::table('level_intervals')->insertGetId(['name' => 'p3', 'min' => 1, 'max' => 100, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        $rows = [];
        foreach ($amounts as $amount) {
            $rows[] = DB::table('reward_level_intervals')->insertGetId(['level_interval_id' => $id, 'type' => 'coins', 'target' => $amount, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$id, $rows];
    }

    private function balance(User $user): float
    {
        return (float) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    public function test_the_level_job_writes_one_ledger_row_per_reward_named_by_user_interval_and_row(): void
    {
        $user = User::factory()->create(['coin_balance' => 1000]);
        [$id, $rows] = $this->intervalWithCoins(9601, 10, 15);
        app()->instance(\Modules\Levels\Services\LevelNotifier::class, \Mockery::mock(\Modules\Levels\Services\LevelNotifier::class)->shouldIgnoreMissing());

        (new RewardWinnerLevel($user->id, 5, 9601))->handle();

        $this->assertSame(1025.0, $this->balance($user));
        $keys = DB::table('reward_grants')->where('user_id', $user->id)->where('surface', 'level_interval')->orderBy('id')->pluck('ledger_key')->all();
        $this->assertSame(["level_interval:{$user->id}:{$id}|{$rows[0]}", "level_interval:{$user->id}:{$id}|{$rows[1]}"], $keys);
        $this->assertSame('level_interval', DB::table('user_coin_logs')->where('user_id', $user->id)->latest('id')->value('type'));
        $this->assertSame(2, WinnerLevelInterval::where('user_id', $user->id)->count());
    }

    public function test_the_interval_job_writes_the_same_rows_and_a_replay_without_the_winner_rows_pays_nothing_more(): void
    {
        $user = User::factory()->create(['coin_balance' => 1000]);
        $this->intervalWithCoins(9602, 25);

        (new RewardWinnerLevelInterval($user->id, 5, 9602))->handle();
        $this->assertSame(1025.0, $this->balance($user));
        $this->assertSame(1, DB::table('reward_grants')->where('user_id', $user->id)->where('surface', 'level_interval')->count());

        WinnerLevelInterval::where('user_id', $user->id)->delete();
        (new RewardWinnerLevelInterval($user->id, 5, 9602))->handle();

        $this->assertSame(1025.0, $this->balance($user), 'the same payment was made twice');
        $this->assertSame(1, WinnerLevelInterval::where('user_id', $user->id)->count(), 'the winner row of the payment already made is written back');
    }
}
