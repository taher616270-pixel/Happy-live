<?php

namespace Modules\Levels\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Badge\Entities\Badge;
use Modules\Levels\Entities\RewardLevelInterval;
use Tests\TestCase;

/** The base's level reward no longer names Badge: the Badge feature gives it back the `badge` relation, resolving exactly as before (id = target). */
class LevelRewardBadgeRelationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! \Nwidart\Modules\Facades\Module::has('Badge') || ! \Nwidart\Modules\Facades\Module::isEnabled('Badge')) {
            $this->markTestSkipped('needs the badges feature installed');
        }
        if (! \Illuminate\Support\Facades\Schema::hasTable('reward_level_intervals')) {
            $this->markTestSkipped('needs the levels feature installed (table reward_level_intervals)');
        }
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
    }

    private function reward(): array
    {
        $badge = Badge::create(['name' => 'qa-' . Str::random(10), 'type' => 'regular', 'priority' => 0]);
        $reward = new RewardLevelInterval();
        $reward->forceFill(['level_interval_id' => null, 'type' => 'badge', 'target' => $badge->id, 'expire' => 0])->save();

        return [$reward, $badge];
    }

    public function test_the_badge_feature_registers_the_relation(): void
    {
        $this->assertTrue(RewardLevelInterval::hasTargetRelation('badge'));
        $this->assertTrue(RewardLevelInterval::hasTargetRelation('badge.images'));
    }

    public function test_the_relation_returns_the_badge_the_target_points_at(): void
    {
        [$reward, $badge] = $this->reward();

        $this->assertSame($badge->id, RewardLevelInterval::find($reward->id)->badge?->id);
    }

    public function test_eager_loading_it_with_images_works_as_the_admin_grid_does(): void
    {
        [$reward, $badge] = $this->reward();

        $loaded = RewardLevelInterval::with(['badge', 'badge.images'])->find($reward->id);

        $this->assertTrue($loaded->relationLoaded('badge'));
        $this->assertSame($badge->id, $loaded->badge->id);
        $this->assertTrue($loaded->badge->relationLoaded('images'));
    }

    public function test_a_target_whose_badge_is_gone_gives_null_not_an_error(): void
    {
        [$reward, $badge] = $this->reward();
        DB::table('badges')->where('id', $badge->id)->delete();

        $this->assertNull(RewardLevelInterval::find($reward->id)->badge);
    }
}
