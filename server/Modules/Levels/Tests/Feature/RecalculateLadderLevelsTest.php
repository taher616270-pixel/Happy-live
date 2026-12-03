<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Jobs\RecalculateLadderLevels;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Modules\Levels\Services\LevelCurveService;
use Tests\TestCase;

/** Owner 2026-11-02: when the admin edits a ladder every user's level is set again from his exp, up or down, in chunks, safely repeated. */
final class RecalculateLadderLevelsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('level_tiers')->where('type', 2)->delete();
        foreach ([1 => 100, 2 => 300, 3 => 900] as $level => $exp) {
            DB::table('level_tiers')->insert(['type' => 2, 'level' => $level, 'exp' => $exp, 'img' => "{$level}.png"]);
        }
        LevelTier::flushLevelCaches();
    }

    private function level(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('sender_level');
    }

    public function test_a_harder_level_lowers_the_users_and_an_easier_one_raises_them(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 350, 'sender_level' => 2]);

        DB::table('level_tiers')->where(['type' => 2, 'level' => 2])->update(['exp' => 500]);
        LevelTier::flushLevelCaches();
        (new RecalculateLadderLevels('wealth'))->handle(app(\Modules\Levels\Services\LevelUp::class));
        $this->assertSame(1, $this->level($user), 'level 2 now needs 500: 350 is level 1');

        DB::table('level_tiers')->where(['type' => 2, 'level' => 2])->update(['exp' => 200]);
        LevelTier::flushLevelCaches();
        (new RecalculateLadderLevels('wealth'))->handle(app(\Modules\Levels\Services\LevelUp::class));
        $this->assertSame(2, $this->level($user), 'level 2 now needs 200: 350 is level 2 again');
    }

    public function test_running_it_again_changes_nothing_and_a_rise_pays_its_reward_job_only_when_not_paid(): void
    {
        Queue::fake();
        $user = User::factory()->create(['total_diamond_send' => 350, 'sender_level' => 0]);
        $job = new RecalculateLadderLevels('wealth');

        $job->handle(app(\Modules\Levels\Services\LevelUp::class));
        $job->handle(app(\Modules\Levels\Services\LevelUp::class));

        $this->assertSame(2, $this->level($user));
        Queue::assertPushed(RewardWinnerLevelInterval::class, 1);
    }

    public function test_the_status_tells_the_admin_how_far_it_is(): void
    {
        User::factory()->count(3)->create();

        (new RecalculateLadderLevels('wealth'))->handle(app(\Modules\Levels\Services\LevelUp::class));

        $status = RecalculateLadderLevels::status('wealth');
        $this->assertSame('done', $status['state']);
        $this->assertSame($status['total'], $status['done']);
    }

    public function test_applying_a_curve_and_editing_a_tier_both_ask_for_the_recalculation(): void
    {
        Queue::fake();

        app(LevelCurveService::class)->apply(2, [1 => 100, 2 => 300, 3 => 800]);
        Queue::assertPushed(RecalculateLadderLevels::class, fn ($j) => $j->ladder === 'wealth');

        Queue::fake();
        LevelTier::where(['type' => 2, 'level' => 3])->first()->update(['exp' => 850]);
        Queue::assertPushed(RecalculateLadderLevels::class, fn ($j) => $j->ladder === 'wealth');
    }
}
