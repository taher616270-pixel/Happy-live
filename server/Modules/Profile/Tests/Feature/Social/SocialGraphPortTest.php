<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use Modules\Profile\Social\Api\SocialGraph;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Social\Services\EloquentSocialGraph;
use Modules\Profile\Social\Support\UserFollowHelper;
use Tests\TestCase;

/**
 * The real SocialGraph (the social feature's answer to "who follows whom") on real rows: who is listed, in which order, who is a friend,
 * and what the live counts and the agency numbers are. The rows below are the broken shapes the old queries had to survive: a one-way
 * follow, a follow with another status, a deleted account.
 */
final class SocialGraphPortTest extends TestCase
{
    use DatabaseTransactions;

    private function graph(): SocialGraph
    {
        return app(SocialGraph::class);
    }

    private function follow(User $from, User $to, int $status = 1, ?string $at = null): void
    {
        DB::table('follows')->insert([
            'user_id' => $from->id, 'followed_user_id' => $to->id, 'status' => $status,
            'created_at' => $at ?? now(), 'updated_at' => $at ?? now(),
        ]);
    }


    private function befriend(User $a, User $b, ?string $at = null): void
    {
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($a->id, $b->id), 'user_b_id' => max($a->id, $b->id), 'created_at' => $at ?? now(), 'updated_at' => $at ?? now()]);
    }

    public function test_the_feature_binds_the_real_graph(): void
    {
        $this->assertInstanceOf(EloquentSocialGraph::class, $this->graph());
    }

    public function test_followed_and_followers_are_newest_first_and_skip_deleted_accounts(): void
    {
        [$me, $older, $newer, $gone] = User::factory()->count(4)->create()->all();
        $this->follow($me, $older, 1, '2026-01-01 10:00:00');
        $this->follow($me, $newer, 1, '2026-02-01 10:00:00');
        $this->follow($me, $gone, 1, '2026-03-01 10:00:00');
        $this->follow($older, $me, 1, '2026-01-05 10:00:00');
        $this->follow($gone, $me, 1, '2026-01-06 10:00:00');
        $gone->delete();

        $this->assertSame([$newer->id, $older->id], $this->graph()->followedIds($me->id));
        $this->assertSame([$older->id], $this->graph()->followerIds($me->id));
    }

    public function test_a_friend_is_an_accepted_request_not_a_pair_of_follows(): void
    {
        [$me, $friend, $oneWay, $parked, $deleted] = User::factory()->count(5)->create()->all();
        $this->befriend($me, $friend);
        $this->follow($me, $oneWay);
        $this->follow($me, $parked);
        $this->follow($parked, $me);
        $this->befriend($deleted, $me);
        $deleted->delete();

        $this->assertSame([$friend->id], $this->graph()->friendIds($me->id));
        $this->assertTrue($this->graph()->isFriend($me->id, $friend->id));
        $this->assertTrue($this->graph()->isFriend($friend->id, $me->id));
        $this->assertFalse($this->graph()->isFriend($me->id, $oneWay->id));
        $this->assertFalse($this->graph()->isFriend($me->id, $parked->id), 'two follows are not a friendship');
        $this->assertFalse($this->graph()->isFriend($me->id, 0));
    }

    public function test_is_following_wants_an_active_follow_and_nobody_follows_himself(): void
    {
        [$me, $a, $b] = User::factory()->count(3)->create()->all();
        $this->follow($me, $a);
        $this->follow($me, $b, 0);

        $this->assertTrue($this->graph()->isFollowing($me->id, $a->id));
        $this->assertFalse($this->graph()->isFollowing($a->id, $me->id), 'the other direction');
        $this->assertFalse($this->graph()->isFollowing($me->id, $b->id), 'a follow that is not active');
        $this->assertFalse($this->graph()->isFollowing($me->id, $me->id));
        $this->assertFalse($this->graph()->isFollowing(0, $a->id));
    }

    public function test_followed_among_answers_one_page_in_one_query(): void
    {
        [$me, $a, $b, $c] = User::factory()->count(4)->create()->all();
        $this->follow($me, $a);
        $this->follow($me, $c, 0);

        DB::enableQueryLog();
        $among = $this->graph()->followedAmong($me->id, [$a->id, $b->id, $c->id]);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame([$a->id], $among);
        $this->assertSame(1, $queries);
        $this->assertSame([], $this->graph()->followedAmong($me->id, []));
    }

    public function test_the_friends_query_takes_a_search_and_a_page_like_any_users_query(): void
    {
        [$me, $x, $y] = User::factory()->count(3)->create()->all();
        foreach ([$x, $y] as $f) {
            $this->befriend($me, $f, $f->is($x) ? '2026-01-01 00:00:00' : '2026-02-01 00:00:00');
            $this->follow($f, $me);
        }

        $page = $this->graph()->friendsOf($me->id)->where(fn ($q) => $q->where('name', 'like', '%%')->orWhere('id', 'like', '%%'))->paginate(10);

        $this->assertSame([$y->id, $x->id], $page->pluck('id')->all(), 'the newest friend first');
        $this->assertSame(1, $this->graph()->friendsOf($me->id)->where('users.id', $x->id)->count());
        $this->assertSame([$x->id, $y->id], $this->graph()->followersOf($me->id)->reorder('users.id')->pluck('users.id')->all());
    }

    public function test_the_live_counts_do_not_count_deleted_accounts_and_match_the_stored_numbers(): void
    {
        [$me, $friend, $fan, $gone] = User::factory()->count(4)->create()->all();
        $this->follow($me, $friend);
        $this->follow($friend, $me);
        $this->befriend($me, $friend);
        $this->follow($fan, $me);
        $this->follow($gone, $me);
        $this->follow($me, $gone);
        $this->befriend($me, $gone);
        $gone->delete();
        UserFollowHelper::updateCounts($me);

        $counts = $this->graph()->counts($me->id);

        $this->assertSame(['fans' => 2, 'followings' => 1, 'friends' => 1], $counts);
        $stored = DB::table('users')->where('id', $me->id)->first(['number_of_fans', 'number_of_followings', 'number_of_friends']);
        $this->assertSame([2, 1, 1], [(int) $stored->number_of_fans, (int) $stored->number_of_followings, (int) $stored->number_of_friends]);
        $this->assertSame($counts['fans'], \Modules\Profile\Social\Api\Social::graph()->counts((int) $me->id)['fans']);
    }

    public function test_the_agency_numbers_are_the_ones_the_dashboards_always_counted(): void
    {
        [$host, $fan, $other] = User::factory()->count(3)->create()->all();
        $from = now()->startOfMonth();
        $to = now()->endOfMonth();
        $this->follow($fan, $host);                       // a follower gained
        $this->follow($host, $other);                      // the host follows somebody
        $this->follow($other, $host, 0);                   // a follow that is not active
        $this->follow($fan, $other, 1, now()->subMonths(2)->toDateTimeString()); // outside the period, not the host's

        // the formulas as the three AgencyApp cards and the agency report had them written
        $oldFollows = DB::table('follows')->where(fn ($q) => $q->where('followed_user_id', $host->id)->orWhere(fn ($q2) => $q2->where('user_id', $host->id)->where('status', 1)))
            ->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count();
        $this->befriend($host, $other);
        $this->befriend($fan, $other);                      // not the host's
        $this->befriend($host, $fan, now()->subMonths(2)->toDateTimeString()); // outside the period
        $oldFriends = 1;
        $oldOwn = DB::table('follows')->where('user_id', $host->id)->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count();

        $new = $this->graph()->countsBetween([$host->id], $from, $to);

        $this->assertSame(['follows' => $oldFollows, 'friends' => $oldFriends], $new);
        $this->assertSame(3, $oldFollows, 'the shape is not trivial');
        $this->assertSame($oldOwn, $this->graph()->followsMadeBetween($host->id, $from, $to));
        $this->assertSame(['follows' => 0, 'friends' => 0], $this->graph()->countsBetween([$host->id], now()->subYear()->startOfMonth(), now()->subYear()->endOfMonth()));
    }

    public function test_the_most_followed_query_gets_a_followers_count(): void
    {
        [$star, $less, $none] = User::factory()->count(3)->create()->all();
        foreach (User::factory()->count(3)->create() as $fan) {
            $this->follow($fan, $star);
        }
        $this->follow($star, $less);

        $rows = $this->graph()->withFollowerCount(User::query()->whereIn('id', [$star->id, $less->id, $none->id]))
            ->orderByDesc('followers_count')->orderBy('users.id')->get();

        $this->assertSame([$star->id, $less->id, $none->id], $rows->pluck('id')->all());
        $this->assertSame([3, 1, 0], $rows->pluck('followers_count')->map(fn ($n) => (int) $n)->all());
        $this->assertNotNull($rows->first()->name, 'the users columns are still there');
    }

    public function test_the_user_model_answers_through_the_port(): void
    {
        [$me, $friend, $fan] = User::factory()->count(3)->create()->all();
        $this->follow($me, $friend);
        $this->befriend($me, $friend);
        $this->follow($fan, $me);
        $this->actingAs($me);

        $this->assertSame([$friend->id], \Modules\Profile\Social\Api\Social::graph()->friendIds((int) $me->id));
        $this->assertSame([$friend->id], \Modules\Profile\Social\Api\Social::graph()->followedIds((int) $me->id));
        $this->assertTrue(\Modules\Profile\Social\Api\Social::graph()->isFriend((int) $friend->id, (int) auth()->id()));
        $this->assertFalse(\Modules\Profile\Social\Api\Social::graph()->isFriend((int) $fan->id, (int) auth()->id()));
        $this->assertTrue(\Modules\Profile\Social\Api\Social::graph()->isFollowing((int) auth()->id(), (int) $friend->id));
        $this->assertTrue(\Modules\Profile\Social\Api\Social::graph()->isFollowing((int) $fan->id, (int) auth()->id()), 'the fan follows me');
        $this->assertFalse(\Modules\Profile\Social\Api\Social::graph()->isFollowing((int) auth()->id(), (int) $fan->id));
        $this->assertTrue(\Modules\Profile\Social\Api\Social::graph()->isFollowing((int) $fan->id, (int) $me->id));
        $this->assertEqualsCanonicalizing([$friend->id, $fan->id], array_map('intval', [$friend->id, $fan->id]));
    }
}
