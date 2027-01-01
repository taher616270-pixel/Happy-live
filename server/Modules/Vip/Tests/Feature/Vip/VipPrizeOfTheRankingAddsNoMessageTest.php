<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Models\User;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\RewardDuration;
use App\Services\Rewards\RewardSpec;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Services\VipRewardGrant;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner decision (2026-11-04, Adam's review of the rewards): a VIP prize of the ranking adds no message of its own beside the ranking's notice.
 * The payout used to give it with sendNotification 0; the reward port gave it with the default, 1, so the winner got a second official message
 * and a second push from the VIP. The other surfaces that give a VIP through the port (the level rewards) keep the VIP's own message: nobody else
 * tells their winner. Counted on the real official_messages rows and the real HTTP calls, not on which helper ran.
 */
final class VipPrizeOfTheRankingAddsNoMessageTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['o_vips', 'users_vips', 'official_messages'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        // the push needs a project id to reach Http::post at all (VipGrantSendsExactlyOneMessageTest says why)
        config(['app.projectName' => 'qa-vip-ranking-prize']);
        Http::fake();
    }

    private function winner(): User
    {
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $user->forceFill(['uid' => $user->id])->save();

        return $user->fresh();
    }

    private function level(): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'level' => random_int(300, 400), 'name' => 'QA ranking prize VIP', 'img' => 'qa/vip.png', 'price' => 100, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function origin(string $value): GrantOrigin
    {
        return new class ($value) implements GrantOrigin {
            public function __construct(private readonly string $value)
            {
            }

            public function value(): string
            {
                return $this->value;
            }
        };
    }

    private function messages(User $user): int
    {
        return (int) DB::table('official_messages')->where('user_id', $user->id)->count();
    }

    private function pushes(): int
    {
        return collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains((string) $pair[0]->url(), 'fcm.googleapis.com'))
            ->count();
    }

    public function test_a_vip_prize_of_the_ranking_is_given_and_adds_no_message_and_no_push_of_its_own(): void
    {
        $user = $this->winner();
        $level = $this->level();

        $outcome = (new VipRewardGrant())->grant($user->id, new RewardSpec('vip', $level, RewardDuration::days(7)), $this->origin('gift-ranking'));

        $this->assertTrue($outcome->isGranted());
        $this->assertTrue(UserVip::where('user_id', $user->id)->where('vip_id', $level)->exists(), 'the prize is still given');
        $this->assertSame(0, $this->messages($user), 'the ranking tells its winner: the VIP adds no official message');
        $this->assertSame(0, $this->pushes(), 'and no push');
    }

    public function test_a_vip_prize_of_a_level_reward_still_tells_its_winner_once(): void
    {
        $user = $this->winner();
        $level = $this->level();

        $outcome = (new VipRewardGrant())->grant($user->id, new RewardSpec('vip', $level, RewardDuration::days(7)), $this->origin('level-reward'));

        $this->assertTrue($outcome->isGranted());
        $this->assertSame(1, $this->messages($user), 'nobody else tells the winner of a level reward: the VIP does, once');
        $this->assertSame(1, $this->pushes());
    }
}
