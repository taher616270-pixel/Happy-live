<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use Modules\Profile\Social\Api\ProfileVisits;
use Modules\Profile\Social\Api\SocialGraph;
use App\Models\User;
use Modules\Profile\Social\Api\NullProfileVisits;
use Modules\Profile\Social\Api\NullSocialGraph;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A server without the social feature: the base binds the Null ports. Nobody follows anybody, every list is empty, every flag is false,
 * every count is 0 - and the user model, which asks the ports, keeps answering with the same keys.
 */
final class NullSocialPortsTest extends TestCase
{
    use DatabaseTransactions;

    private function withoutTheFeature(): void
    {
        $this->app->bind(SocialGraph::class, NullSocialGraph::class);
        $this->app->bind(ProfileVisits::class, NullProfileVisits::class);
    }

    public function test_the_graph_is_empty(): void
    {
        $this->withoutTheFeature();
        [$a, $b] = User::factory()->count(2)->create()->all();
        DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('follows')->insert(['user_id' => $b->id, 'followed_user_id' => $a->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $g = app(SocialGraph::class);

        $this->assertInstanceOf(NullSocialGraph::class, $g);
        $this->assertSame([[], [], []], [$g->followedIds($a->id), $g->followerIds($a->id), $g->friendIds($a->id)]);
        $this->assertSame([], $g->followedAmong($a->id, [$b->id]));
        $this->assertFalse($g->isFollowing($a->id, $b->id));
        $this->assertFalse($g->isFriend($a->id, $b->id));
        $this->assertSame(0, $g->friendsOf($a->id)->count());
        $this->assertSame(0, $g->followersOf($a->id)->count());
        $this->assertSame(['fans' => 0, 'followings' => 0, 'friends' => 0], $g->counts($a->id));
        $this->assertSame(['follows' => 0, 'friends' => 0], $g->countsBetween([$a->id], now()->startOfMonth(), now()->endOfMonth()));
        $this->assertSame(0, $g->followsMadeBetween($a->id, now()->startOfMonth(), now()->endOfMonth()));
    }

    public function test_the_followers_count_column_is_there_and_is_zero(): void
    {
        $this->withoutTheFeature();
        [$a, $b] = User::factory()->count(2)->create()->all();

        $rows = app(SocialGraph::class)->withFollowerCount(User::query()->whereIn('id', [$a->id, $b->id]))->with('profile')->orderByDesc('followers_count')->orderBy('users.id')->get();

        $this->assertSame([$a->id, $b->id], $rows->pluck('id')->all());
        $this->assertSame([0, 0], $rows->pluck('followers_count')->map(fn ($n) => (int) $n)->all());
        $this->assertNotNull($rows->first()->name, 'the users columns survive');
    }

    public function test_visits_are_not_remembered(): void
    {
        $this->withoutTheFeature();
        [$visitor, $owner] = User::factory()->count(2)->create()->all();
        $v = app(ProfileVisits::class);

        $v->queueVisit($visitor->id, $owner->id);
        $v->recordVisit($visitor, $owner);
        $v->logVisit($owner, $visitor->id);

        $this->assertInstanceOf(NullProfileVisits::class, $v);
        $this->assertSame(0, DB::table('profile_visitors')->where('user_id', $owner->id)->count());
        $this->assertSame(0, $v->count($owner->id));
        $this->assertSame(0, $v->countBetween([$owner->id], now()->startOfMonth(), now()->endOfMonth()));
    }

    public function test_the_user_model_keeps_answering_with_the_same_keys(): void
    {
        $this->withoutTheFeature();
        [$me, $other] = User::factory()->count(2)->create()->all();
        DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $other->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($me);

        $this->assertSame([], \Modules\Profile\Social\Api\Social::graph()->friendIds((int) $me->id));
        $this->assertSame([], \Modules\Profile\Social\Api\Social::graph()->followedIds((int) $me->id));
        $this->assertFalse(\Modules\Profile\Social\Api\Social::graph()->isFriend((int) $other->id, (int) auth()->id()));
        $this->assertFalse(\Modules\Profile\Social\Api\Social::graph()->isFollowing((int) auth()->id(), (int) $other->id));
        $this->assertFalse(\Modules\Profile\Social\Api\Social::graph()->isFollowing((int) $other->id, (int) auth()->id()));
        $this->assertFalse(\Modules\Profile\Social\Api\Social::graph()->isFollowing((int) $me->id, (int) $other->id));
        $this->assertSame(0, \Modules\Profile\Social\Api\Social::graph()->counts((int) $me->id)['fans']);
        $this->assertSame(0, \Modules\Profile\Social\Api\Social::graph()->counts((int) $me->id)['followings']);
        $this->assertSame(0, \Modules\Profile\Social\Api\Social::graph()->counts((int) $me->id)['friends']);
    }
}
