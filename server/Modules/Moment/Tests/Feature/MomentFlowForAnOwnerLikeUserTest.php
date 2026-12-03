<?php

namespace Modules\Moment\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Support\FeatureCalls;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The whole flow over HTTP with the switch open and a install of the moments alone (no profile table, no gifts, no levels): post, read the feed back (the keys the app parses), like, comment, read both
 * lists back, report, delete. The app's shape is the one the walk tests of the app answer with.
 */
class MomentFlowForAnOwnerLikeUserTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function api(string $method, string $uri, array $data = [])
    {
        return $this->withHeaders(['Accept' => 'application/json'])->json($method, $uri, $data);
    }

    public function test_post_feed_like_comment_report_delete_for_a_user_with_no_profile_row(): void
    {
        $me = $this->appUser();
        $friend = $this->appUser();
        // the point is a user with no profile row: with the profile feature installed the rows its factory made are taken away
        if (\Illuminate\Support\Facades\Schema::hasTable('profiles')) {
            DB::table('profiles')->whereIn('user_id', [$me->id, $friend->id])->delete();
        }
        Sanctum::actingAs($me);

        $this->api('POST', '/api/moment', ['contacts' => 'my first moment'])->assertOk()->assertJsonPath('success', true);

        $feed = $this->api('GET', "/api/moment?type=1&page=1&user_id={$me->id}")->assertOk();
        $row = collect($feed->json('data'))->firstWhere('description', 'my first moment');
        $this->assertNotNull($row, 'the post is not in the feed it was written to');
        // the keys the app's MomentModel / the author card read
        foreach (['id', 'user_id', 'description', 'comment_num', 'like_num', 'gifts_count', 'created_at', 'img', 'is_like', 'images', 'user'] as $key) {
            $this->assertArrayHasKey($key, $row, "moment.$key");
        }
        foreach (['id', 'uid', 'name', 'image', 'gender', 'age', 'is_follow', 'is_friend', 'frame', 'color_name'] as $key) {
            $this->assertArrayHasKey($key, $row['user'], "moment.user.$key");
        }
        $this->assertSame($me->id, $row['user']['id']);
        $this->assertFalse($row['is_like']);
        $id = $row['id'];

        $this->api('GET', "/api/moment?type=1&user_id={$me->id}")->assertOk();

        Sanctum::actingAs($friend);
        $this->api('POST', "/api/moment/{$id}/like")->assertOk();
        $this->api('POST', "/api/moment/{$id}/comment", ['comment' => 'nice'])->assertOk();

        $likes = $this->api('GET', "/api/moment/{$id}/like?page=1")->assertOk()->json('data');
        $this->assertSame([$friend->id], array_column(array_column($likes, 'user'), 'id'));
        $comments = $this->api('GET', "/api/moment/{$id}/comment?page=1")->assertOk()->json('data');
        $this->assertSame(['nice'], array_column($comments, 'comment'));

        $after = collect($this->api('GET', "/api/moment?type=1&page=1&user_id={$me->id}")->json('data'))->firstWhere('id', $id);
        $this->assertSame(1, $after['like_num']);
        $this->assertSame(1, $after['comment_num']);
        $this->assertTrue($after['is_like'], 'the liker sees his own like');

        // an install of the moments alone has no gifts: what the gifts feature answered is taken away (the next test boots its own)
        FeatureCalls::flush();
        // the gift list the moment screen opens with: empty, and still empty with one row of a gift left on it (a install of the moments alone has no gifts)
        $this->assertSame([], $this->api('GET', "/api/moments/users/{$id}/gifts")->assertOk()->json('data'));
        DB::table('moment_user_gifts')->insert(['moment_id' => $id, 'user_id' => $friend->id, 'gift_id' => 1, 'num' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([], $this->api('GET', "/api/moments/users/{$id}/gifts")->assertOk()->json('data'), 'no gifts feature: no gift list, even with a row left in the table');

        $report = $this->api('POST', "/api/moment/{$id}/report?" . http_build_query(['description' => 'rude & ugly #1', 'type' => 'spam']))->assertOk();
        $this->assertSame('rude & ugly #1', DB::table('report_moments')->where('moment_id', $id)->value('description'));

        Sanctum::actingAs($me);
        $this->api('DELETE', "/api/moment/{$id}")->assertOk();
        $this->assertSame(0, DB::table('moment')->where('id', $id)->count());
    }
}
