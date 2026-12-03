<?php

namespace Modules\Levels\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A user who took an interval's rewards before they went through the reward engine has winner rows and no ledger rows. After the deploy the jobs
 * must still find the winner rows (LevelRewardOnce::taken) and give nothing again: the ledger is a second guard, not the first.
 */
class LevelRewardsTakenBeforeTheEngineAreNotGivenAgainTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Wallet');
    }

    public function test_old_winner_rows_without_ledger_rows_block_a_second_grant(): void
    {
        $user = User::factory()->create(['coin_balance' => 1000]);
        $now = now();
        $id = DB::table('level_intervals')->insertGetId(['name' => 'legacy', 'min' => 1, 'max' => 100, 'type' => 9801, 'created_at' => $now, 'updated_at' => $now]);
        $reward = DB::table('reward_level_intervals')->insertGetId(['level_interval_id' => $id, 'type' => 'coins', 'target' => 10, 'expire' => 0, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('winner_level_intervals')->insert([
            'user_id' => $user->id, 'reward_level_interval_id' => $reward, 'user_level' => 5, 'min' => 1, 'max' => 100, 'type' => 'coins',
            'level_interval_id' => $id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        app()->instance(\Modules\Levels\Services\LevelNotifier::class, \Mockery::mock(\Modules\Levels\Services\LevelNotifier::class)->shouldIgnoreMissing());

        (new \Modules\Levels\Jobs\RewardWinnerLevel($user->id, 5, 9801))->handle();
        (new \Modules\Levels\Jobs\RewardWinnerLevelInterval($user->id, 5, 9801))->handle();

        $this->assertSame(1000.0, (float) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the 10 coins were given a second time');
        $this->assertSame(0, DB::table('reward_grants')->where('user_id', $user->id)->count());
    }
}
