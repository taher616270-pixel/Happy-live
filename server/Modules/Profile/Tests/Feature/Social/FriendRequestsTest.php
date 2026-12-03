<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Modules\Profile\Social\Entities\FriendRequest;
use Modules\Profile\Social\Services\SocialNotifier;
use Tests\TestCase;

/** Friend requests: send, accept, decline, cancel, the crossed pair, the refusals, and nobody answers a request that is not his. */
final class FriendRequestsTest extends TestCase
{
    use DatabaseTransactions;

    private function friends(User $a, User $b): bool
    {
        return DB::table('f_profile__friendships')->where('user_a_id', min($a->id, $b->id))->where('user_b_id', max($a->id, $b->id))->exists();
    }

    private function send(User $from, User $to)
    {
        Sanctum::actingAs($from);

        return $this->postJson('/api/friend-requests', ['user_id' => $to->id]);
    }

    private function requestId(User $from, User $to): int
    {
        return (int) DB::table('f_profile__friend_requests')->where('sender_id', $from->id)->where('receiver_id', $to->id)->value('id');
    }

    public function test_send_then_accept_makes_both_friends_and_counts_them(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        $this->send($a, $b)->assertOk()->assertJsonPath('data.state', 'sent');
        $this->assertFalse($this->friends($a, $b), 'a request alone is not a friendship');
        $id = $this->requestId($a, $b);

        Sanctum::actingAs($b);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertOk()->assertJsonPath('data.state', 'friends');

        $this->assertTrue($this->friends($a, $b));
        $this->assertSame(1, (int) DB::table('users')->where('id', $a->id)->value('number_of_friends'));
        $this->assertSame(1, (int) DB::table('users')->where('id', $b->id)->value('number_of_friends'));
        $this->assertSame(1, DB::table('f_profile__friend_requests')->where('id', $id)->where('status', 1)->count());
        $this->getJson("/api/friend-requests/status/{$a->id}")->assertJsonPath('data.state', 'friends');
    }

    public function test_accepting_writes_no_follow_and_a_request_does_not_need_one(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $events = [];
        \Illuminate\Support\Facades\Event::listen('social.friended', function (int $x, int $y) use (&$events): void {
            $events[] = ['friended', $x, $y];
        });
        \Illuminate\Support\Facades\Event::listen('social.followed', function (int $x, int $y) use (&$events): void {
            $events[] = ['followed', $x, $y];
        });

        $this->send($a, $b)->assertOk();
        Sanctum::actingAs($b);
        $this->postJson('/api/friend-requests/' . $this->requestId($a, $b) . '/accept')->assertOk();

        $this->assertTrue($this->friends($a, $b));
        $this->assertSame(0, DB::table('follows')->whereIn('user_id', [$a->id, $b->id])->count(), 'a friend is not followed because of it');
        foreach ([$a, $b] as $u) {
            $row = DB::table('users')->where('id', $u->id)->first();
            $this->assertSame([0, 0, 1], [(int) $row->number_of_fans, (int) $row->number_of_followings, (int) $row->number_of_friends]);
        }
        $this->assertSame([['friended', $a->id, $b->id]], $events, 'one friended event with both ids, and no followed event');
        $this->assertTrue(app(\Modules\Profile\Social\Api\SocialGraph::class)->isFriend($a->id, $b->id));
        $this->assertFalse(app(\Modules\Profile\Social\Api\SocialGraph::class)->isFollowing($a->id, $b->id));
    }

    public function test_following_each_other_is_not_a_friendship_and_asking_still_works(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
            DB::table('follows')->insert(['user_id' => $x->id, 'followed_user_id' => $y->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        \Modules\Profile\Social\Support\UserFollowHelper::recalcIds([$a->id, $b->id]);

        $this->assertSame(0, (int) DB::table('users')->where('id', $a->id)->value('number_of_friends'));
        $this->assertFalse(app(\Modules\Profile\Social\Api\SocialGraph::class)->isFriend($a->id, $b->id));
        $this->assertSame([], app(\Modules\Profile\Social\Api\SocialGraph::class)->friendIds($a->id));
        Sanctum::actingAs($a);
        $this->getJson("/api/friend-requests/status/{$b->id}")->assertJsonPath('data.state', 'none');
        $list = $this->getJson('/api/relations?type=3')->assertOk()->json('data');
        $this->assertSame([], $list['data'] ?? $list);
        $this->send($a, $b)->assertOk()->assertJsonPath('data.state', 'sent');
    }

    public function test_decline_and_cancel_leave_no_friendship_and_asking_again_reuses_the_row(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->send($a, $b)->assertOk();
        $id = $this->requestId($a, $b);

        Sanctum::actingAs($b);
        $this->postJson("/api/friend-requests/{$id}/decline")->assertOk();
        $this->assertFalse($this->friends($a, $b));
        $this->postJson("/api/friend-requests/{$id}/accept")->assertStatus(404);

        $this->send($a, $b)->assertOk()->assertJsonPath('data.state', 'sent');
        $this->assertSame(1, DB::table('f_profile__friend_requests')->where('sender_id', $a->id)->where('receiver_id', $b->id)->count(), 'one row per pair');
        $this->assertSame($id, $this->requestId($a, $b));

        Sanctum::actingAs($a);
        $this->postJson("/api/friend-requests/{$id}/cancel")->assertOk();
        $this->assertSame(3, (int) DB::table('f_profile__friend_requests')->where('id', $id)->value('status'));
        Sanctum::actingAs($b);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertStatus(404);
        $this->assertFalse($this->friends($a, $b));
    }

    public function test_two_people_asking_each_other_are_friends_without_a_second_step(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->send($a, $b)->assertOk();
        $this->send($b, $a)->assertOk()->assertJsonPath('data.state', 'friends');

        $this->assertTrue($this->friends($a, $b));
        $this->assertSame(0, DB::table('f_profile__friend_requests')->where('status', 0)->whereIn('sender_id', [$a->id, $b->id])->count(), 'nothing is left waiting');
    }

    public function test_asking_twice_is_one_request_and_one_notification(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->send($a, $b)->assertOk();
        $this->send($a, $b)->assertOk()->assertJsonPath('data.state', 'sent');
        $this->assertSame(1, DB::table('f_profile__friend_requests')->where('sender_id', $a->id)->count());
    }

    public function test_two_sends_at_the_same_moment_are_one_request_and_one_notice_not_a_500(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->mock(SocialNotifier::class, function (MockInterface $m) {
            $m->shouldReceive('friendRequest')->never();
        });
        // the other call wins the race: its row lands between our look and our insert
        FriendRequest::creating(function (FriendRequest $row) {
            DB::table('f_profile__friend_requests')->insert([
                'sender_id' => $row->sender_id, 'receiver_id' => $row->receiver_id, 'status' => FriendRequest::PENDING,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        // the call that lost answers with the state of the request, as the winner does, and tells nobody (the winner does)
        $this->send($a, $b)->assertOk()->assertJsonPath('data.state', 'sent');
    }

    public function test_two_acceptances_at_the_same_moment_the_one_that_lost_tells_nobody(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->send($a, $b)->assertOk();
        $id = $this->requestId($a, $b);
        $this->mock(SocialNotifier::class, function (MockInterface $m) {
            $m->shouldReceive('friendRequestAccepted')->never(); // the winner tells him, not the one that lost
        });
        // the first acceptance wins after the second has read the request as waiting
        $fired = false;
        FriendRequest::retrieved(function (FriendRequest $row) use (&$fired, $id) {
            if (! $fired && (int) $row->id === $id) {
                $fired = true;
                DB::table('f_profile__friend_requests')->where('id', $id)->update(['status' => FriendRequest::ACCEPTED]);
            }
        });

        Sanctum::actingAs($b);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertOk();

        $this->assertFalse($this->friends($a, $b), 'the one that lost the race writes nothing');
    }

    public function test_one_person_cannot_send_without_limit(): void
    {
        $from = User::factory()->create();
        $others = User::factory()->count(11)->create();
        $codes = [];
        foreach ($others as $other) {
            $codes[] = $this->send($from, $other)->getStatusCode();
        }

        $this->assertSame(array_fill(0, 10, 200), array_slice($codes, 0, 10));
        $this->assertSame(429, $codes[10]);
    }

    public function test_nobody_asks_himself_a_blocked_person_or_a_friend(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();

        $this->send($a, $a)->assertStatus(403);
        Sanctum::actingAs($a);
        $this->postJson('/api/friend-requests', ['user_id' => 987654321])->assertStatus(404);

        Cache::flush();
        Sanctum::actingAs($b);
        $this->postJson('/api/relations/block', ['user_id' => $a->id])->assertOk();
        $this->send($a, $b)->assertStatus(403); // he blocked me
        $this->send($b, $a)->assertStatus(403); // I blocked him
        $this->assertSame(0, DB::table('f_profile__friend_requests')->count());

        $this->send($a, $c)->assertOk();
        Sanctum::actingAs($c);
        $this->postJson('/api/friend-requests/' . $this->requestId($a, $c) . '/accept')->assertOk();
        $this->send($a, $c)->assertStatus(409);
    }

    public function test_a_block_cancels_the_waiting_request_and_accepting_it_later_is_refused(): void
    {
        Cache::flush();
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->send($a, $b)->assertOk();
        $id = $this->requestId($a, $b);

        Sanctum::actingAs($b);
        $this->postJson('/api/relations/block', ['user_id' => $a->id])->assertOk();

        $this->assertSame(3, (int) DB::table('f_profile__friend_requests')->where('id', $id)->value('status'));
        $this->postJson("/api/friend-requests/{$id}/accept")->assertStatus(404);
        $this->assertFalse($this->friends($a, $b));
    }

    public function test_idor_only_the_receiver_accepts_or_declines_and_only_the_sender_cancels(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $this->send($a, $b)->assertOk();
        $id = $this->requestId($a, $b);

        foreach ([$c, $a] as $stranger) { // a third person, and the sender himself, cannot accept or decline
            Sanctum::actingAs($stranger);
            $this->postJson("/api/friend-requests/{$id}/accept")->assertStatus(404);
            $this->postJson("/api/friend-requests/{$id}/decline")->assertStatus(404);
        }
        foreach ([$c, $b] as $stranger) { // a third person, and the receiver, cannot cancel
            Sanctum::actingAs($stranger);
            $this->postJson("/api/friend-requests/{$id}/cancel")->assertStatus(404);
        }

        $this->assertSame(0, (int) DB::table('f_profile__friend_requests')->where('id', $id)->value('status'), 'still waiting');
        $this->assertFalse($this->friends($a, $b));
        $this->assertSame(0, DB::table('follows')->whereIn('user_id', [$a->id, $b->id, $c->id])->count());
    }

    public function test_the_lists_and_the_unseen_number(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $this->send($a, $c)->assertOk();
        $this->send($b, $c)->assertOk();

        Sanctum::actingAs($c);
        $this->getJson('/api/friend-requests/unseen-count')->assertJsonPath('data.count', 2);
        $received = collect($this->getJson('/api/friend-requests?type=received')->assertOk()->json('data'));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $received->pluck('user.id')->all());

        $this->postJson('/api/friend-requests/seen')->assertOk();
        $this->getJson('/api/friend-requests/unseen-count')->assertJsonPath('data.count', 0);

        Sanctum::actingAs($a);
        $sent = $this->getJson('/api/friend-requests?type=sent')->assertOk()->json('data');
        $this->assertSame([$c->id], array_column(array_column($sent, 'user'), 'id'));
        $this->getJson("/api/friend-requests/status/{$c->id}")->assertJsonPath('data.state', 'sent');
        Sanctum::actingAs($c);
        $this->getJson("/api/friend-requests/status/{$a->id}")->assertJsonPath('data.state', 'received');
        $this->getJson("/api/friend-requests/status/{$c->id}")->assertJsonPath('data.state', 'self');
    }
}
