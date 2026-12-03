<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social\Users;

use Modules\Profile\Social\Support\UserFollowHelper;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * UD-1 wired to the follow feature: when an account is deleted, the counters of everyone it followed or was
 * followed by are recounted by the feature's listener on UserDeleting/UserDeleted (EventServiceProvider), and on a hard
 * delete no follows row is left pointing at an account that no longer exists. The base observer no longer touches
 * follows itself.
 */
final class FollowRecountOnDeleteTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
    }

    /** @return array{0:User,1:User} fan follows star, counters already right */
    private function fanAndStar(): array
    {
        [$fan, $star] = [$this->user(), $this->user()];
        DB::table('follows')->insert(['user_id' => $fan->id, 'followed_user_id' => $star->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        UserFollowHelper::recalcIds([$fan->id, $star->id]);
        $this->assertSame(1, (int) DB::table('users')->where('id', $fan->id)->value('number_of_followings'));

        return [$fan, $star];
    }

    public function test_a_soft_deleted_account_stops_counting_in_its_followers_numbers(): void
    {
        [$fan, $star] = $this->fanAndStar();

        $star->delete();

        $this->assertSame(0, (int) DB::table('users')->where('id', $fan->id)->value('number_of_followings'));
    }

    public function test_a_hard_deleted_account_is_recounted_away_and_leaves_no_follows_rows(): void
    {
        [$fan, $star] = $this->fanAndStar();

        $star->forceDelete();

        $this->assertSame(0, (int) DB::table('users')->where('id', $fan->id)->value('number_of_followings'));
        $this->assertSame(0, DB::table('follows')->where('user_id', $star->id)->orWhere('followed_user_id', $star->id)->count());
    }

    public function test_the_follow_feature_is_the_listener_of_both_events(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Event::hasListeners(\App\Events\Users\UserDeleting::class));
        $this->assertTrue(\Illuminate\Support\Facades\Event::hasListeners(\App\Events\Users\UserDeleted::class));
    }
}
