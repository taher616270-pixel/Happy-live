<?php

namespace Modules\Profile\Tests\Feature\Social\Users;

use Modules\Profile\Social\Entities\Follow;
use App\Models\User;
use Modules\Profile\Social\Support\UserFollowHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * R1 (wave 6): the listener that recounts the neighbours of a deleted account is registered by the social feature's provider
 * (SocialServiceProvider), no longer by the base's EventServiceProvider. Deleting an account through the model (the way the
 * panel and the app do) has to keep recounting - soft and hard - or Followers / Following / Friends keep counting a person
 * nobody can see.
 */
class FollowCountersOnAccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:User} two accounts that follow each other, with their stored counters already correct */
    private function friends(): array
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        Follow::query()->create(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => 1]);
        Follow::query()->create(['user_id' => $b->id, 'followed_user_id' => $a->id, 'status' => 1]);
        \Modules\Profile\Social\Entities\Friendship::query()->create(['user_a_id' => min($a->id, $b->id), 'user_b_id' => max($a->id, $b->id)]);
        UserFollowHelper::updateCounts($a);
        UserFollowHelper::updateCounts($b);

        return [$a, $b];
    }

    private function counters(int $id): array
    {
        $r = DB::table('users')->where('id', $id)->first(['number_of_fans', 'number_of_followings', 'number_of_friends']);

        return [(int) $r->number_of_fans, (int) $r->number_of_followings, (int) $r->number_of_friends];
    }

    public function test_a_soft_deleted_account_stops_being_counted_by_the_people_who_followed_it(): void
    {
        [$a, $b] = $this->friends();
        $this->assertSame([1, 1, 1], $this->counters($a->id));

        $b->delete();

        $this->assertSame([0, 0, 0], $this->counters($a->id), 'the recount after the soft delete did not run');
    }

    public function test_a_hard_deleted_account_loses_its_follow_rows_and_its_neighbours_are_recounted(): void
    {
        [$a, $b] = $this->friends();

        $b->forceDelete();

        $this->assertSame(0, DB::table('follows')->where('user_id', $b->id)->orWhere('followed_user_id', $b->id)->count());
        $this->assertSame(0, DB::table('f_profile__friendships')->where('user_a_id', $b->id)->orWhere('user_b_id', $b->id)->count());
        $this->assertSame([0, 0, 0], $this->counters($a->id), 'the neighbours were not recounted after the hard delete');
    }

    public function test_the_social_provider_is_the_one_that_listens(): void
    {
        $this->assertTrue(app('events')->hasListeners(\App\Events\Users\UserDeleting::class));
        $this->assertTrue(app('events')->hasListeners(\App\Events\Users\UserDeleted::class));
    }
}
