<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use Modules\Profile\Social\Events\UserBlocked;
use App\Models\User;
use App\Support\AccessGates;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Social\Support\UserFollowHelper;
use Tests\TestCase;

/**
 * The social block is the social feature's own (social_blocks, relations/block). Saving it fires UserBlocked INSIDE the block's
 * transaction; the feature deletes both follow rows of the pair and counts both people again.
 */
final class BlockClearsFollowsTest extends TestCase
{
    use DatabaseTransactions;

    private function follow(User $from, User $to): void
    {
        DB::table('follows')->insert(['user_id' => $from->id, 'followed_user_id' => $to->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function befriend(User $a, User $b): void
    {
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($a->id, $b->id), 'user_b_id' => max($a->id, $b->id), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function numbers(User $u): array
    {
        $r = DB::table('users')->where('id', $u->id)->first(['number_of_fans', 'number_of_followings', 'number_of_friends']);

        return [(int) $r->number_of_fans, (int) $r->number_of_followings, (int) $r->number_of_friends];
    }

    public function test_blocking_a_friend_ends_both_follows_and_recounts_both_people(): void
    {
        [$me, $friend, $bystander] = User::factory()->count(3)->create()->all();
        $this->follow($me, $friend);
        $this->follow($friend, $me);
        $this->befriend($me, $friend);
        $this->follow($bystander, $me);
        UserFollowHelper::recalcIds([$me->id, $friend->id, $bystander->id]);
        $this->assertSame([2, 1, 1], $this->numbers($me));
        Sanctum::actingAs($me);

        $this->postJson('/api/relations/block', ['user_id' => $friend->id])->assertOk();

        $this->assertSame(1, DB::table('social_blocks')->where('user_id', $me->id)->where('from_uid', $friend->id)->count());
        $this->assertSame(0, DB::table('follows')->where(fn ($q) => $q->where('user_id', $me->id)->where('followed_user_id', $friend->id))->orWhere(fn ($q) => $q->where('user_id', $friend->id)->where('followed_user_id', $me->id))->count());
        $this->assertSame(0, DB::table('f_profile__friendships')->whereIn('user_a_id', [$me->id, $friend->id])->count(), 'the friendship went with the block');
        $this->assertSame(1, DB::table('follows')->where('user_id', $bystander->id)->count(), 'somebody else\'s follow stays');
        $this->assertSame([1, 0, 0], $this->numbers($me));
        $this->assertSame([0, 0, 0], $this->numbers($friend));
    }

    public function test_the_base_keeps_no_block_between_users_and_the_social_gate_hides_the_profile(): void
    {
        $this->assertFileDoesNotExist(base_path('app/Models/BlackList.php'));
        $this->assertFileDoesNotExist(base_path('app/Http/Controllers/Api/V1/BlackListController.php'));

        [$me, $other] = User::factory()->count(2)->create()->all();
        $this->assertFalse(AccessGates::denies('profile.view', $me->id, $other->id));
        Sanctum::actingAs($me);
        $this->postJson('/api/relations/block', ['user_id' => $other->id])->assertOk();

        $this->assertTrue(AccessGates::denies('profile.view', $me->id, $other->id), 'the one who blocked');
        $this->assertTrue(AccessGates::denies('profile.view', $other->id, $me->id), 'and the one who was blocked');
        $this->getJson('/api/relations/blocked/check/' . $other->id)->assertOk()->assertJsonPath('data.is_blocked', true);

        $this->postJson('/api/relations/unblock', ['user_id' => $other->id])->assertOk();
        $this->assertFalse(AccessGates::denies('profile.view', $me->id, $other->id));
    }

    public function test_the_social_block_shuts_the_dm_door_both_ways_and_the_unblock_opens_it(): void
    {
        [$me, $other, $third] = User::factory()->count(3)->create()->all();
        $this->assertFalse(AccessGates::denies('dm.open', $me->id, $other->id));
        Sanctum::actingAs($me);
        $this->postJson('/api/relations/block', ['user_id' => $other->id])->assertOk();

        $this->assertTrue(AccessGates::denies('dm.open', $me->id, $other->id), 'the one who blocked');
        $this->assertTrue(AccessGates::denies('dm.open', $other->id, $me->id), 'and the one who was blocked');
        $this->assertFalse(AccessGates::denies('dm.open', $other->id, $third->id), 'a third person is not touched');

        $this->postJson('/api/relations/unblock', ['user_id' => $other->id])->assertOk();
        $this->assertFalse(AccessGates::denies('dm.open', $me->id, $other->id));
        $this->assertFalse(AccessGates::denies('dm.open', $other->id, $me->id));
    }

    public function test_the_event_is_fired_before_the_commit_so_the_cleanup_goes_with_the_block(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $seen = [];
        Event::listen(UserBlocked::class, function (UserBlocked $e) use (&$seen) {
            $seen = [$e->blockerId, $e->blockedId, DB::transactionLevel()];
        });
        Sanctum::actingAs($me);

        $this->postJson('/api/relations/block', ['user_id' => $other->id])->assertOk();

        // the test itself runs inside a transaction, so "inside the block's" is one level deeper than that
        $this->assertSame([$me->id, $other->id], array_slice($seen, 0, 2));
        $this->assertGreaterThanOrEqual(2, $seen[2], 'fired while the block\'s own transaction is still open');
    }

    public function test_a_listener_failure_rolls_the_block_back(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $this->follow($me, $other);
        Event::listen(UserBlocked::class, function () {
            throw new \RuntimeException('cleanup failed');
        });
        Sanctum::actingAs($me);

        $this->postJson('/api/relations/block', ['user_id' => $other->id])->assertStatus(400);

        $this->assertSame(0, DB::table('social_blocks')->where('user_id', $me->id)->where('from_uid', $other->id)->count(), 'no block without its cleanup');
        $this->assertSame(1, DB::table('follows')->where('user_id', $me->id)->count());
    }
}
