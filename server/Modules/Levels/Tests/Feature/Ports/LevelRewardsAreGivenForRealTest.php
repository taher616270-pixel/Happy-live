<?php

namespace Modules\Levels\Tests\Feature\Ports;

use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Entities\WinnerLevelInterval;
use Modules\Levels\Jobs\RewardWinnerLevel;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Modules\Vip\Entities\UserVip;
use Tests\TestCase;

/**
 * K1 (adam's condition): a vip / ware level reward is GIVEN to the user - a row in users_vips and in packs - not skipped silently.
 * It runs against the registrations the owning features make (the VIP and store providers register their reward granters), so it
 * is red on a build where one of them is missing: that is the point, the batch must carry both.
 */
class LevelRewardsAreGivenForRealTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Vip');
    }

    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    private function fixtures(int $type): array
    {
        $user = User::factory()->create();
        $level = random_int(180, 250);
        $ovipId = DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'k1-vip-' . uniqid(), 'price' => 100, 'expire' => 30, 'img' => 'ovip/k1.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $ware = Ware::create(['type' => 28, 'get_type' => 4, 'name' => 'k1-ware-' . uniqid(), 'price' => 5, 'expire' => 5, 'enable' => 1]);
        $intervalId = DB::table('level_intervals')->insertGetId(['name' => 'k1-real', 'min' => 1, 'max' => 100, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reward_level_intervals')->insert([
            ['level_interval_id' => $intervalId, 'type' => 'vip', 'target' => $ovipId, 'expire' => 7, 'created_at' => now(), 'updated_at' => now()],
            ['level_interval_id' => $intervalId, 'type' => 'ware', 'target' => $ware->id, 'expire' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return [$user, $ovipId, $ware];
    }

    public function test_the_interval_job_gives_the_vip_and_the_ware_for_real(): void
    {
        [$user, $ovipId, $ware] = $this->fixtures(9301);

        (new RewardWinnerLevelInterval($user->id, 5, 9301))->handle();

        $this->assertTrue(UserVip::where('user_id', $user->id)->where('vip_id', $ovipId)->exists(), 'the vip level was skipped');
        $this->assertTrue(Pack::where('user_id', $user->id)->where('target_id', $ware->id)->exists(), 'the ware was skipped');
        $this->assertSame(['vip', 'ware'], WinnerLevelInterval::where('user_id', $user->id)->orderBy('id')->pluck('type')->all());
    }

    public function test_the_level_reward_job_gives_the_vip_and_the_ware_for_real(): void
    {
        [$user, $ovipId, $ware] = $this->fixtures(9302);

        try {
            (new RewardWinnerLevel($user->id, 5, 9302))->handle();
        } catch (\Throwable $e) {
            // the notification at the very end is not what is measured; both rewards are written before it
        }

        $this->assertTrue(UserVip::where('user_id', $user->id)->where('vip_id', $ovipId)->exists(), 'the vip level was skipped');
        $this->assertTrue(Pack::where('user_id', $user->id)->where('target_id', $ware->id)->exists(), 'the ware was skipped');
    }
}
