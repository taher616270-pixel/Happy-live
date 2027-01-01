<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Helpers\UserCommon;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Milestones\Helpers\MilestoneHelper;

/**
 * #1301: a VIP given as a milestone reward arrived already "used" (is_used / using / num_used = 1) with no end date and no items staged,
 * so it could never be switched on and never ran. A VIP reward from every other source arrives UNOPENED (days set, expire null, the clock
 * starts at the first wear). The milestone's grant must leave the same row as any other grant.
 */
class MilestoneVipRewardArrivesUnopenedTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\NeedsTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needsTables('milestones');
    }

    private function vip(): int
    {
        return (int) DB::table('o_vips')->insertGetId(['name' => 'MS-' . Str::random(5), 'level' => 97, 'price' => 0, 'expire' => 30, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function state(int $userId): array
    {
        $row = DB::table('users_vips')->where('user_id', $userId)->first();
        $this->assertNotNull($row, 'the VIP was not given at all');

        return [(int) $row->is_used, (int) $row->using, (int) $row->num_used, $row->expire, (int) $row->days];
    }

    public function test_a_milestone_vip_reward_arrives_unopened_exactly_like_any_other_grant(): void
    {
        $vipId = $this->vip();
        $slug = 'ms-1301-' . Str::random(6);
        $milestoneId = (int) DB::table('milestones')->insertGetId(['name' => 'M1301', 'slug' => $slug, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('milestone_rewards')->insert([
            'milestone_id' => $milestoneId, 'rewardable_id' => $vipId, 'rewardable_type' => \Modules\Vip\Entities\OVip::class,
            'type' => 'vip', 'expire' => 30, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $viaMilestone = User::factory()->create();
        MilestoneHelper::grantMilestoneToUser($viaMilestone, $slug);

        $plain = User::factory()->create();
        app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($plain, \Modules\Vip\Entities\OVip::findOrFail($vipId), 30, null, 'plain-grant', null, 0);

        $this->assertSame([0, 0, 0, null, 30], $this->state($plain->id), 'the reference grant');
        $this->assertSame($this->state($plain->id), $this->state($viaMilestone->id), 'the milestone grant must leave the same row');
    }
}
