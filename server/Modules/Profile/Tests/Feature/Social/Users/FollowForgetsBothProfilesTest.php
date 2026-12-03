<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social\Users;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * following or unfollowing changes the counters of BOTH people, so both cached profiles
 * (data_user_<id>, a base key) are dropped. Only the other side's was, so the caller kept seeing his old
 * number_of_followings until the cache expired.
 */
final class FollowForgetsBothProfilesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function user(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
    }

    public function test_follow_drops_the_cached_profile_of_both_people(): void
    {
        [$me, $other] = [$this->user(), $this->user()];
        Cache::forever("data_user_{$me->id}", 'stale');
        Cache::forever("data_user_{$other->id}", 'stale');
        \Illuminate\Support\Facades\Queue::fake();
        Sanctum::actingAs($me);

        $this->postJson('api/relations/follow', ['user_id' => $other->id])->assertOk();

        $this->assertNull(Cache::get("data_user_{$me->id}"), 'the follower\'s own profile');
        $this->assertNull(Cache::get("data_user_{$other->id}"));
    }

    /** a re-follow (the row exists, its status turns back to 1) changes the counters too */
    public function test_a_re_follow_drops_both_cached_profiles_too(): void
    {
        [$me, $other] = [$this->user(), $this->user()];
        DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $other->id, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forever("data_user_{$me->id}", 'stale');
        Cache::forever("data_user_{$other->id}", 'stale');
        Sanctum::actingAs($me);

        $this->postJson('api/relations/follow', ['user_id' => $other->id])->assertOk();

        $this->assertNull(Cache::get("data_user_{$me->id}"));
        $this->assertNull(Cache::get("data_user_{$other->id}"));
    }

    /** the forget comes after the recount: whatever the recount caches on the way is dropped again */
    public function test_the_cache_is_dropped_after_the_recount_not_before(): void
    {
        [$me, $other] = [$this->user(), $this->user()];
        \Illuminate\Support\Facades\Queue::fake();
        Sanctum::actingAs($me);
        // the recount runs a query on users; a reader re-caching in that window is simulated by planting the key then
        \Illuminate\Support\Facades\DB::listen(function ($q) use ($me) {
            if (str_starts_with($q->sql, 'UPDATE users u SET')) {
                Cache::forever("data_user_{$me->id}", 'stale-during-recount');
            }
        });

        $this->postJson('api/relations/follow', ['user_id' => $other->id])->assertOk();

        $this->assertNull(Cache::get("data_user_{$me->id}"));
    }

    public function test_unfollow_drops_the_cached_profile_of_both_people(): void
    {
        [$me, $other] = [$this->user(), $this->user()];
        DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $other->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forever("data_user_{$me->id}", 'stale');
        Cache::forever("data_user_{$other->id}", 'stale');
        Sanctum::actingAs($me);

        $this->postJson('api/relations/un-follow', ['user_id' => $other->id])->assertOk();

        $this->assertNull(Cache::get("data_user_{$me->id}"), 'the caller\'s own profile');
        $this->assertNull(Cache::get("data_user_{$other->id}"));
    }
}
