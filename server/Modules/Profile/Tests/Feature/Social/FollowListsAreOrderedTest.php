<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Social\Repositories\FollowRepository;
use Tests\TestCase;

/** The following, followers and friends pages split the list in pages: without a fixed order a person can repeat or vanish between page 1 and page 2. */
final class FollowListsAreOrderedTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_three_lists_page_in_the_order_of_the_user_id(): void
    {
        $me = User::factory()->create();
        $others = User::factory()->count(3)->create();
        foreach ($others->reverse() as $o) {
            DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $o->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('follows')->insert(['user_id' => $o->id, 'followed_user_id' => $me->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($others as $o) {
            DB::table('f_profile__friendships')->insert(['user_a_id' => min($me->id, $o->id), 'user_b_id' => max($me->id, $o->id), 'created_at' => now(), 'updated_at' => now()]);
        }
        $repo = app(FollowRepository::class);
        $ids = $others->pluck('id')->sort()->values()->all();

        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = strtolower($q->sql);
        });
        foreach (['getFollowing', 'getFollowers', 'getFriends'] as $list) {
            $queries = [];
            $this->assertEqualsCanonicalizing($ids, $repo->$list($me, [], '')->pluck('id')->all(), $list);
            $paged = array_values(array_filter($queries, fn (string $sql) => str_contains($sql, ' limit ')));
            $this->assertCount(1, $paged, $list);
            $this->assertStringContainsString('`users`.`id` asc limit', $paged[0], "{$list} pages in a fixed order");
        }
    }
}
