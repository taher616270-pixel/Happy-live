<?php

namespace Modules\Profile\Tests\Feature\Social\Ports;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Profile\Social\Jobs\FollowJob;
use Tests\TestCase;

/**
 * Other features (the chat) reach the social feature by names, not by its classes: the friends query, "does a follow b", and the text
 * event a new follow fires. Without these names the chat's friends list is empty.
 */
class SocialFeatureCallsTest extends TestCase
{
    use DatabaseTransactions;

    private function follow(User $a, User $b): void
    {
        DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }


    private function befriend(User $a, User $b, ?string $at = null): void
    {
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($a->id, $b->id), 'user_b_id' => max($a->id, $b->id), 'created_at' => $at ?? now(), 'updated_at' => $at ?? now()]);
    }

    public function test_the_friends_query_and_the_following_question_are_answered_by_name(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $this->befriend($a, $b);
        $this->follow($a, $c);

        $friends = FeatureCalls::call('social.friends_of', null, $a->id);
        $this->assertNotNull($friends, 'the name is registered by the social feature');
        $this->assertSame([$b->id], $friends->pluck('users.id')->map(fn ($id) => (int) $id)->all());
        $this->assertTrue(FeatureCalls::call('social.is_following', false, $a->id, $c->id));
        $this->assertFalse(FeatureCalls::call('social.is_following', false, $c->id, $a->id));
    }

    public function test_followed_of_is_the_newest_followed_ids_in_one_query_capped_and_empty_for_one_who_follows_nobody(): void
    {
        [$me, $old, $new, $nobody] = User::factory()->count(4)->create()->all();
        DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $old->id, 'status' => 1, 'created_at' => now()->subDay(), 'updated_at' => now()]);
        DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $new->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->befriend($me, $nobody);

        FeatureCalls::call('social.followed_of', null, $nobody->id); // the feature-state lookup of FeatureCalls itself is cached per request
        DB::flushQueryLog();
        DB::enableQueryLog();
        $ids = FeatureCalls::call('social.followed_of', null, $me->id);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNotNull($ids, 'the name is registered by the social feature');
        $this->assertSame([$new->id, $old->id], $ids, 'newest follow first');
        $this->assertCount(1, $queries, 'one query: '.json_encode(array_column($queries, 'query')));
        $this->assertSame([], FeatureCalls::call('social.followed_of', null, $nobody->id), 'a friend is not a followed one; nobody followed gives an empty list');

        $this->assertSame(500, \Modules\Profile\Social\Providers\SocialServiceProvider::FOLLOWED_OF_MAX);
        $this->assertSame([$new->id], app(\Modules\Profile\Social\Api\SocialGraph::class)->followedIds($me->id, 1), 'the cap is cut in the query, newest kept');
    }

    public function test_is_friend_is_true_only_for_an_accepted_request_and_never_for_follows(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $this->befriend($a, $b);
        $this->follow($a, $c);
        $this->follow($c, $a);

        $this->assertTrue(FeatureCalls::call('social.is_friend', false, $a->id, $b->id));
        $this->assertTrue(FeatureCalls::call('social.is_friend', false, $b->id, $a->id));
        $this->assertFalse(FeatureCalls::call('social.is_friend', false, $a->id, $c->id), 'following each other is not a friendship');
        $this->assertFalse(FeatureCalls::call('social.is_friend', false, $c->id, $a->id));
    }

    public function test_blocked_ids_are_every_person_around_a_block_in_both_directions_in_one_query(): void
    {
        [$me, $iBlocked, $blockedMe, $lifted, $stranger] = User::factory()->count(5)->create()->all();
        $row = fn (int $by, int $whom, int $status) => DB::table('social_blocks')->insert(['user_id' => $by, 'from_uid' => $whom, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        $row($me->id, $iBlocked->id, 1);
        $row($blockedMe->id, $me->id, 1);
        $row($me->id, $lifted->id, 0);

        FeatureCalls::call('profile.blocked_ids', null, $stranger->id); // the feature-state lookup of FeatureCalls itself is cached per request
        DB::flushQueryLog();
        DB::enableQueryLog();
        $ids = FeatureCalls::call('profile.blocked_ids', null, $me->id);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNotNull($ids, 'the name is registered by the profile feature');
        $got = array_map('intval', $ids);
        sort($got);
        $expected = [$iBlocked->id, $blockedMe->id];
        sort($expected);
        $this->assertSame($expected, $got, 'both directions, and a row with status 0 is not counted');
        $this->assertNotContains($stranger->id, $got);
        $this->assertCount(1, $queries, 'one query, however many people are blocked: '.json_encode(array_column($queries, 'query')));
        $this->assertSame([], FeatureCalls::call('profile.blocked_ids', null, $stranger->id));
    }

    public function test_a_new_follow_fires_the_text_event_with_both_ids(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->follow($a, $b);
        $got = [];
        Event::listen('social.followed', function (int $userId, int $receiverId) use (&$got): void {
            $got = [$userId, $receiverId];
        });

        (new FollowJob($a, $b))->handle();

        $this->assertSame([$a->id, $b->id], $got);
    }
}
