<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Ending a friendship removes the friendship only: the follows stay, both people are recounted, a new request works, and nothing is ended between people who are not friends. */
final class UnfriendTest extends TestCase
{
    use DatabaseTransactions;

    private function befriendByRequest(User $a, User $b): void
    {
        Sanctum::actingAs($a);
        $this->postJson('/api/friend-requests', ['user_id' => $b->id])->assertOk();
        $id = (int) DB::table('f_profile__friend_requests')->where('sender_id', $a->id)->where('receiver_id', $b->id)->value('id');
        Sanctum::actingAs($b);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertOk();
    }

    private function numbers(User $u): array
    {
        $row = DB::table('users')->where('id', $u->id)->first();

        return [(int) $row->number_of_fans, (int) $row->number_of_followings, (int) $row->number_of_friends];
    }

    private function friendshipRows(User $a, User $b): int
    {
        return DB::table('f_profile__friendships')->where('user_a_id', min($a->id, $b->id))->where('user_b_id', max($a->id, $b->id))->count();
    }

    public function test_unfriend_removes_the_friendship_only_and_the_follows_stay(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->befriendByRequest($a, $b);
        DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        \Modules\Profile\Social\Support\UserFollowHelper::recalcIds([$a->id, $b->id]);
        $this->assertSame([0, 1, 1], $this->numbers($a));
        $events = [];
        \Illuminate\Support\Facades\Event::listen('social.unfriended', function (int $x, int $y) use (&$events): void {
            $events[] = [$x, $y];
        });

        Sanctum::actingAs($a);
        $this->postJson("/api/friend-requests/unfriend/{$b->id}")->assertOk()->assertJsonPath('data.state', 'none');

        $this->assertSame(0, $this->friendshipRows($a, $b));
        $this->assertSame(1, DB::table('follows')->where('user_id', $a->id)->where('followed_user_id', $b->id)->where('status', 1)->count(), 'the follow stays');
        $this->assertSame([0, 1, 0], $this->numbers($a));
        $this->assertSame([1, 0, 0], $this->numbers($b));
        $this->assertSame([[$a->id, $b->id]], $events);
        $this->getJson("/api/friend-requests/status/{$b->id}")->assertJsonPath('data.state', 'none');
        $this->postJson("/api/friend-requests/unfriend/{$b->id}")->assertStatus(409);
    }

    public function test_after_unfriending_a_new_request_makes_them_friends_again_either_way_round(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->befriendByRequest($a, $b);
        Sanctum::actingAs($b);
        $this->postJson("/api/friend-requests/unfriend/{$a->id}")->assertOk();

        $this->befriendByRequest($b, $a);
        $this->assertSame(1, $this->friendshipRows($a, $b));
        $this->assertSame([0, 0, 1], $this->numbers($a));

        Sanctum::actingAs($b);
        $this->postJson("/api/friend-requests/unfriend/{$a->id}")->assertOk();
        $this->befriendByRequest($a, $b);
        $this->assertSame(1, DB::table('f_profile__friend_requests')->where('sender_id', $a->id)->where('receiver_id', $b->id)->count(), 'the old row is reused');
        $this->assertSame(1, $this->friendshipRows($a, $b));
        $this->assertSame([0, 0, 1], $this->numbers($b));
    }

    public function test_unfriend_between_people_who_are_not_friends_is_refused(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
            DB::table('follows')->insert(['user_id' => $x->id, 'followed_user_id' => $y->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        Sanctum::actingAs($a);
        $this->postJson("/api/friend-requests/unfriend/{$b->id}")->assertStatus(409);
        $this->assertSame(2, DB::table('follows')->whereIn('user_id', [$a->id, $b->id])->count(), 'follows are not touched');
        $this->postJson("/api/friend-requests/unfriend/{$a->id}")->assertStatus(409);
    }

    public function test_unfriend_is_throttled(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($a);
        for ($i = 0; $i < 10; $i++) {
            $this->postJson("/api/friend-requests/unfriend/{$b->id}")->assertStatus(409);
        }
        $this->postJson("/api/friend-requests/unfriend/{$b->id}")->assertStatus(429);
    }
}
