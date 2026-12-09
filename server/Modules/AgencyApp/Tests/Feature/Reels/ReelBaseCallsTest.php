<?php

namespace Modules\AgencyApp\Tests\Feature\Reels;

use App\Helpers\UserCommon;
use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\KnownRelations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * What the base asks the reels through feature calls: the host card numbers (reels.user_statistic) and the views behind
 * total_views (reels.user_views); and the relations the user grids count through KnownRelations.
 */
class ReelBaseCallsTest extends TestCase
{
    use DatabaseTransactions;

    private function reel(int $userId, int $views, $at): int
    {
        return (int) DB::table('reals')->insertGetId(['user_id' => $userId, 'url' => 'r.mp4', 'views_count' => $views, 'created_at' => $at, 'updated_at' => $at]);
    }

    public function test_the_statistic_counts_the_users_own_uploads_likes_and_comments_in_the_window(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->reel($me->id, 0, now());
        $old = $this->reel($me->id, 0, now()->subMonths(3));
        $theirs = $this->reel($other->id, 0, now());
        foreach ([[$mine, $me->id, now()], [$old, $me->id, now()->subMonths(3)], [$theirs, $me->id, now()], [$mine, $other->id, now()]] as [$real, $user, $at]) {
            DB::table('real_user_likes')->insert(['real_id' => $real, 'user_id' => $user, 'created_at' => $at, 'updated_at' => $at]);
        }
        DB::table('real_user_comments')->insert(['real_id' => $mine, 'user_id' => $me->id, 'comment' => 'c', 'created_at' => now(), 'updated_at' => now()]);

        $start = now()->startOfMonth();
        $end = now()->endOfMonth();

        $this->assertSame(['upload' => 1, 'likes' => 2, 'comments' => 1], FeatureCalls::call('reels.user_statistic', null, $me->id, 1, $start, $end), 'the period: this month only');
        $this->assertSame(['upload' => 2, 'likes' => 3, 'comments' => 1], FeatureCalls::call('reels.user_statistic', null, $me->id, 2, $start, $end), 'any other type: all time');
        $this->assertSame(['upload' => 1, 'likes' => 2, 'comments' => 1], FeatureCalls::call('reels.user_statistic', null, $me->id, 0, $start, $end), 'type 0: today');
        $this->assertSame(['upload' => 1, 'likes' => 1, 'comments' => 0], FeatureCalls::call('reels.user_statistic', null, $other->id, 1, $start, $end));
    }

    public function test_the_host_card_statistic_keeps_its_two_shapes_and_takes_the_reel_numbers_from_the_feature(): void
    {
        $me = User::factory()->create();
        $mine = $this->reel($me->id, 0, now());
        DB::table('real_user_likes')->insert(['real_id' => $mine, 'user_id' => $me->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('real_user_comments')->insert(['real_id' => $mine, 'user_id' => $me->id, 'comment' => 'c', 'created_at' => now(), 'updated_at' => now()]);

        $second = $this->reel($me->id, 0, now());
        DB::table('real_user_likes')->insert(['real_id' => $second, 'user_id' => $me->id, 'created_at' => now(), 'updated_at' => now()]);

        $agency = \Modules\AgencyApp\Support\HostCardStatistics::forUser($me->id, 1, true);
        $app = \Modules\AgencyApp\Support\HostCardStatistics::forUser($me->id, 1, false);

        $this->assertSame(['upload' => 2, 'like' => 2, 'comment' => 1], $agency['reals'], 'the agency card: reals / like / comment');
        $this->assertSame(['upload' => 2, 'likes' => 2, 'comments' => 1], $app['reel'], 'the app card: reel / likes / comments');
        $this->assertSame(['upload', 'like', 'comment'], array_keys($agency['moments']));
        $this->assertSame(['upload', 'likes', 'comments'], array_keys($app['moment']));
    }

    public function test_the_views_are_the_sum_of_the_users_reels_only(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->reel($me->id, 10, now());
        $this->reel($me->id, 5, now()->subYear());
        $this->reel($other->id, 100, now());

        $this->assertSame(15, \App\Support\UserPayload::shares('total_views', $me->id), 'this user has no moments, so the total is the reels share');
        $this->assertSame(0, \App\Support\UserPayload::shares('total_views', User::factory()->create()->id));
    }

    public function test_the_grids_count_the_reels_relation_while_the_feature_is_installed(): void
    {
        $kept = KnownRelations::of(User::class, ['reals', 'reals as reals_count' => fn ($q) => $q, 'no_such_relation']);

        $this->assertSame(['reals', 'reals as reals_count'], array_map(fn ($k, $v) => is_int($k) ? $v : $k, array_keys($kept), $kept));
    }
}
