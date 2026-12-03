<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Social\Api\SocialGraph;
use Modules\Profile\Social\Services\EloquentSocialGraph;
use Tests\TestCase;

/**
 * The owner's decision (2026-10-10): friends = a friend request and its acceptance, NOT following each other. Friendship and following are
 * two relations that never read or write each other: a follower is not a friend, a friend is not a follower.
 */
final class FriendshipIsNotFollowingTest extends TestCase
{
    use DatabaseTransactions;

    private function follow(User $a, User $b): void
    {
        DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function befriend(User $a, User $b): void
    {
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($a->id, $b->id), 'user_b_id' => max($a->id, $b->id), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_graph_never_names_the_follows_table_when_it_answers_who_is_a_friend(): void
    {
        $source = file_get_contents((new \ReflectionClass(EloquentSocialGraph::class))->getFileName());
        foreach (['isFriend', 'friendsOf', 'friendIds'] as $method) {
            $start = strpos($source, "function {$method}(");
            $body = substr($source, $start, strpos($source, "\n    }\n", $start) - $start);
            $this->assertStringNotContainsString('follows', $body, "{$method} must not read the follows");
            $this->assertStringNotContainsString('Follow::', $body, "{$method} must not read the follows");
        }
        $helper = file_get_contents((new \ReflectionClass(\Modules\Profile\Social\Support\UserFollowHelper::class))->getFileName());
        $sql = substr($helper, strpos($helper, 'function friendsSql'), 900);
        $this->assertStringContainsString('f_profile__friendships', $sql);
        $this->assertStringNotContainsString('FROM follows', $sql);
    }

    public function test_every_reader_of_a_friend_answers_the_same_for_follows_and_for_a_friendship(): void
    {
        // three numbers that differ (3 fans, 4 followings, 2 friends), so a reader that mixes two of them cannot pass by luck
        [$me, $follower, $followed, $friend, $both, $secondFollower, $secondFollowed, $thirdFollowed] = User::factory()->count(8)->create()->all();
        $this->follow($follower, $me);
        $this->follow($secondFollower, $me);
        $this->follow($me, $followed);
        $this->follow($me, $secondFollowed);
        $this->follow($me, $thirdFollowed);
        $this->befriend($me, $friend);
        $this->follow($me, $both);
        $this->follow($both, $me);
        $this->befriend($me, $both);
        \Modules\Profile\Social\Support\UserFollowHelper::recalcIds([$me->id]);
        $graph = app(SocialGraph::class);

        $this->assertEqualsCanonicalizing([$friend->id, $both->id], $graph->friendIds($me->id));
        $this->assertEqualsCanonicalizing([$friend->id, $both->id], $graph->friendsOf($me->id)->pluck('users.id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame(['fans' => 3, 'followings' => 4, 'friends' => 2], $graph->counts($me->id));
        $this->assertSame(2, (int) DB::table('users')->where('id', $me->id)->value('number_of_friends'));
        foreach ([$follower, $followed] as $notFriend) {
            $this->assertFalse($graph->isFriend($me->id, $notFriend->id));
            $this->assertFalse($graph->isFriend($notFriend->id, $me->id));
        }
        $this->assertTrue($graph->isFriend($me->id, $friend->id), 'a friend with no follow either way');
        $this->assertFalse($graph->isFollowing($me->id, $friend->id));

        \Laravel\Sanctum\Sanctum::actingAs($me);
        $people = fn (string $type) => collect($this->getJson('/api/relations?type=' . $type)->assertOk()->json('data'))->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertEqualsCanonicalizing([$friend->id, $both->id], $people('3'));
        $this->assertEqualsCanonicalizing([$followed->id, $secondFollowed->id, $thirdFollowed->id, $both->id], $people('1'));

        $myData = $this->getJson('/api/my-data')->assertOk()->json('data');
        $this->assertSame(2, (int) ($myData['number_of_friends'] ?? -1), 'my data (where the app reads my numbers) reads the friendships');
        $this->assertSame(3, (int) ($myData['number_of_fans'] ?? -1), 'and the follows that point at me');
        $this->assertSame(4, (int) ($myData['number_of_followings'] ?? -1), 'and the follows I made');

        $search = $this->getJson('/api/search/user-friends')->assertOk();
        $this->assertSame(2, $search->json('data.number_of_friends'));
    }

    public function test_the_friends_flag_of_a_user_payload_reads_the_friendship(): void
    {
        [$me, $friend, $mutualFollower] = User::factory()->count(3)->create()->all();
        $this->befriend($me, $friend);
        $this->follow($me, $mutualFollower);
        $this->follow($mutualFollower, $me);
        \Laravel\Sanctum\Sanctum::actingAs($me);

        $payload = fn (User $u) => \App\Support\UserPayload::value($u, 'social_relation', $u, ['is_friend' => false]);

        $this->assertTrue($payload($friend)['is_friend']);
        $this->assertFalse($payload($mutualFollower)['is_friend']);
    }

    public function test_the_migration_turns_accepted_requests_into_friendships_and_leaves_mutual_follows_alone(): void
    {
        [$a, $b, $c, $d, $e] = User::factory()->count(5)->create()->all();
        $ids = [$a->id, $b->id, $c->id, $d->id, $e->id];
        $req = fn (User $s, User $r, int $status) => DB::table('f_profile__friend_requests')->insert(['sender_id' => $s->id, 'receiver_id' => $r->id, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        $req($b, $a, 1);          // accepted: becomes a friendship
        $req($c, $a, 0);          // waiting: no
        $req($d, $a, 2);          // declined: no
        $this->follow($a, $e);    // a mutual follow with no request: no
        $this->follow($e, $a);
        DB::table('users')->whereIn('id', $ids)->update(['number_of_friends' => 5]);
        DB::table('f_profile__friend_counts_backup')->whereIn('user_id', $ids)->delete();
        DB::table('f_profile__friendships')->whereIn('user_a_id', $ids)->orWhereIn('user_b_id', $ids)->delete();

        $migration = require base_path('Modules/Profile/Database/Migrations/2026_11_03_120000_create_friendships_table.php');
        $migration->up();
        $migration->up(); // twice: nothing doubles

        $rows = DB::table('f_profile__friendships')->whereIn('user_a_id', $ids)->orWhereIn('user_b_id', $ids)->get();
        $this->assertCount(1, $rows);
        $this->assertSame([min($a->id, $b->id), max($a->id, $b->id)], [(int) $rows[0]->user_a_id, (int) $rows[0]->user_b_id]);
        $this->assertSame([1, 1, 0, 0, 0], array_map(fn ($id) => (int) DB::table('users')->where('id', $id)->value('number_of_friends'), $ids), 'counted again from the friendships');
        $this->assertSame(5, (int) DB::table('f_profile__friend_counts_backup')->where('user_id', $c->id)->value('number_of_friends'), 'the old numbers are kept');
        $this->assertSame(2, DB::table('follows')->whereIn('user_id', $ids)->count(), 'the follows are not touched');
    }
}
