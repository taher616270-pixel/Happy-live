<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Social\Jobs\FollowJob;
use Tests\TestCase;

/**
 * The follow endpoints, now served by the social module on the same paths: follow, unfollow, the lists, the friends flag, and the numbers
 * on both profiles after each step.
 */
final class FollowEndpointsTest extends TestCase
{
    use DatabaseTransactions;

    private function numbers(User $u): array
    {
        $r = DB::table('users')->where('id', $u->id)->first(['number_of_fans', 'number_of_followings', 'number_of_friends']);

        return [(int) $r->number_of_fans, (int) $r->number_of_followings, (int) $r->number_of_friends];
    }

    public function test_follow_then_unfollow_moves_the_rows_and_the_numbers_of_both_people(): void
    {
        Bus::fake([FollowJob::class]);
        [$me, $star] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);

        $this->postJson('/api/relations/follow', ['user_id' => $star->id])->assertOk()->assertJsonPath('success', true);
        Bus::assertDispatched(FollowJob::class);

        $this->assertSame(1, DB::table('follows')->where('user_id', $me->id)->where('followed_user_id', $star->id)->where('status', 1)->count());
        $this->assertSame([0, 1, 0], $this->numbers($me));
        $this->assertSame([1, 0, 0], $this->numbers($star));

        $this->postJson('/api/relations/follow', ['user_id' => $star->id])->assertOk();
        $this->assertSame(1, DB::table('follows')->where('user_id', $me->id)->count(), 'a second tap is the same follow');
        Bus::assertDispatchedTimes(FollowJob::class, 1);

        $this->postJson('/api/relations/un-follow', ['user_id' => $star->id])->assertOk();
        $this->assertSame(0, DB::table('follows')->where('user_id', $me->id)->count());
        $this->assertSame([0, 0, 0], $this->numbers($me));
        $this->assertSame([0, 0, 0], $this->numbers($star));
    }

    public function test_the_refusals_keep_their_codes(): void
    {
        $me = User::factory()->create();
        Sanctum::actingAs($me);

        $this->postJson('/api/relations/follow', ['user_id' => $me->id])->assertStatus(403);
        $this->postJson('/api/relations/follow', ['user_id' => 987654321])->assertStatus(404);
        // a missing user is a findOrFail: the app's exception handler answers it with 422, as it always did
        $this->postJson('/api/relations/un-follow', ['user_id' => 987654321])->assertStatus(422);
        $this->assertSame(0, DB::table('follows')->where('user_id', $me->id)->count(), 'a refused follow writes nothing');
    }

    public function test_the_lists_and_the_friend_flag(): void
    {
        Bus::fake([FollowJob::class]);
        [$me, $friend, $fan, $followed] = User::factory()->count(4)->create()->all();
        Sanctum::actingAs($friend);
        $this->postJson('/api/relations/follow', ['user_id' => $me->id])->assertOk();
        Sanctum::actingAs($me);
        $this->postJson('/api/relations/follow', ['user_id' => $friend->id])->assertOk();
        $this->postJson('/api/relations/follow', ['user_id' => $followed->id])->assertOk();
        Sanctum::actingAs($fan);
        $this->postJson('/api/relations/follow', ['user_id' => $me->id])->assertOk();
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($me->id, $friend->id), 'user_b_id' => max($me->id, $friend->id), 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($me);

        $ids = fn (string $type) => collect($this->getJson('/api/relations?type=' . $type)->assertOk()->json('data'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$friend->id, $followed->id], $ids('1'));
        $this->assertEqualsCanonicalizing([$friend->id, $fan->id], $ids('2'));
        $this->assertSame([$friend->id], $ids('3'));
        $this->getJson('/api/relations?type=6')->assertStatus(422);
        $this->getJson('/api/relations?type=9')->assertStatus(422);
    }

    public function test_the_visitors_list_hides_the_people_who_blocked_me_or_i_blocked(): void
    {
        [$me, $seen, $blockedByMe, $blockedMe] = User::factory()->count(4)->create()->all();
        foreach ([$seen, $blockedByMe, $blockedMe] as $v) {
            DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $v->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('social_blocks')->insert(['user_id' => $me->id, 'from_uid' => $blockedByMe->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('social_blocks')->insert(['user_id' => $blockedMe->id, 'from_uid' => $me->id, 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($me);

        $ids = collect($this->getJson('/api/profile/visitors')->assertOk()->json('data.data') ?? $this->getJson('/api/profile/visitors')->json('data'))->pluck('id')->all();

        $this->assertSame([$seen->id], $ids);
    }
}
