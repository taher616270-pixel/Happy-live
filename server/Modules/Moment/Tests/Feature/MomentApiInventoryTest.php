<?php

namespace Modules\Moment\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Every route the moments serve to the app, asked for with a real request on an install of the moments alone (no profile table, no gifts):
 * the answer's status and keys, the refusals, and what is written. Modules/Moment/API.md lists the same routes; the first test fails when a
 * route is added or removed without the list.
 */
class MomentApiInventoryTest extends TestCase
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

    private function moment(int $userId, string $text = 'a moment'): int
    {
        $id = (int) DB::table('moment')->insertGetId(['user_id' => $userId, 'description' => $text, 'created_at' => now(), 'updated_at' => now()]);
        app(\Modules\Moment\Services\MomentScores::class)->recount($id);

        return $id;
    }

    public function test_the_list_in_api_md_is_the_list_of_routes(): void
    {
        $served = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/moment')) {
                foreach ($route->methods() as $method) {
                    if ($method !== 'HEAD') {
                        $served[] = $method . ' ' . $route->uri();
                    }
                }
            }
        }
        sort($served);

        preg_match_all('/^\| `(GET|POST|DELETE) (api\/[^`]+)` \|/m', (string) file_get_contents(base_path('Modules/Moment/API.md')), $found, PREG_SET_ORDER);
        $listed = array_map(fn ($m) => $m[1] . ' ' . $m[2], $found);
        sort($listed);

        $this->assertSame($served, $listed, 'Modules/Moment/API.md and the routes differ');
        $this->assertCount(15, $served);
    }

    public function test_post_a_moment_and_the_five_feeds(): void
    {
        $me = $this->appUser();
        $other = $this->appUser();
        Sanctum::actingAs($me);

        $this->api('POST', '/api/moment', ['contacts' => 'hello'])->assertOk()->assertJsonPath('success', true);
        $this->assertSame(1, DB::table('moment')->where('user_id', $me->id)->where('description', 'hello')->count());

        $this->api('POST', '/api/moment', ['contacts' => ''])->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(1, DB::table('moment')->where('user_id', $me->id)->count(), 'an empty post writes nothing');

        $theirs = $this->moment($other->id, 'theirs');
        $this->assertNotEmpty($this->api('GET', '/api/moment?type=1&page=1')->assertOk()->json('data'));
        $this->assertNotEmpty($this->api('GET', '/api/moments/feed')->assertOk()->json('data'), 'the one feed');
        $mine = $this->api('GET', "/api/moment?type=1&user_id={$me->id}")->assertOk()->json('data');
        $this->assertSame([$me->id], array_values(array_unique(array_column($mine, 'user_id'))));
        $others = $this->api('GET', "/api/moment?type=1&user_id={$other->id}")->assertOk()->json('data');
        $this->assertSame([$theirs], array_column($others, 'id'));

        // the old tabs (followed 3 and 6, popular 4, latest 5): an installed app that still asks gets an empty page, not an error
        foreach ([3, 4, 5, 6] as $old) {
            $res = $this->api('GET', "/api/moment?type={$old}&page=1")->assertOk()->assertJsonPath('success', true);
            $this->assertSame([], $res->json('data'), "type {$old}");
        }

        // liked (2): the moments I liked
        $this->api('POST', "/api/moment/{$theirs}/like")->assertOk();
        $liked = $this->api('GET', '/api/moment?type=2&page=1')->assertOk()->json('data');
        $this->assertNotEmpty($liked);

        // a type nobody knows answers a message and an empty body, not a failure
        $this->api('GET', '/api/moment?type=99')->assertOk()->assertJsonPath('message', 'Please select a valid type');
    }

    public function test_a_view_counts_once_for_each_user_and_never_for_the_author(): void
    {
        $me = $this->appUser();
        $author = $this->appUser();
        $id = $this->moment($author->id);
        Sanctum::actingAs($me);

        $this->api('POST', "/api/moment/{$id}/view")->assertOk()->assertJsonPath('success', true);
        $this->api('POST', "/api/moment/{$id}/view")->assertOk();
        $this->assertSame(1, (int) DB::table('moment')->where('id', $id)->value('views_count'), 'the same viewer twice is one view');

        Sanctum::actingAs($this->appUser());
        $this->api('POST', "/api/moment/{$id}/view")->assertOk();
        $this->assertSame(2, (int) DB::table('moment')->where('id', $id)->value('views_count'));

        Sanctum::actingAs($author);
        $this->api('POST', "/api/moment/{$id}/view")->assertOk();
        $this->assertSame(2, (int) DB::table('moment')->where('id', $id)->value('views_count'), 'the author does not count');
    }

    public function test_like_toggles_and_the_list_names_the_liker(): void
    {
        $me = $this->appUser();
        $id = $this->moment($this->appUser()->id);
        Sanctum::actingAs($me);

        $this->api('POST', "/api/moment/{$id}/like")->assertOk();
        $this->assertSame(1, DB::table('moment_user_likes')->where('moment_id', $id)->where('user_id', $me->id)->count());
        $likes = $this->api('GET', "/api/moment/{$id}/like")->assertOk()->json('data');
        $this->assertSame([$me->id], array_column(array_column($likes, 'user'), 'id'));

        $this->api('POST', "/api/moment/{$id}/like")->assertOk();
        $this->assertSame(0, DB::table('moment_user_likes')->where('moment_id', $id)->count(), 'a second press takes the like back');

        $this->api('POST', '/api/moment/99999999/like')->assertStatus(402);
        $this->api('GET', '/api/moment/99999999/like')->assertStatus(402);
    }

    public function test_comment_add_list_and_who_may_remove_it(): void
    {
        $author = $this->appUser();
        $commenter = $this->appUser();
        $stranger = $this->appUser();
        $id = $this->moment($author->id);

        Sanctum::actingAs($commenter);
        $this->api('POST', "/api/moment/{$id}/comment", ['comment' => 'first'])->assertOk()->assertJsonPath('success', true);
        $this->api('POST', "/api/moment/{$id}/comment", ['comment' => 'second'])->assertOk();
        $rows = $this->api('GET', "/api/moment/{$id}/comment")->assertOk()->json('data');
        $this->assertSame(['second', 'first'], array_column($rows, 'comment'));
        $first = (int) DB::table('moment_user_comments')->where('moment_id', $id)->where('comment', 'first')->value('id');
        $second = (int) DB::table('moment_user_comments')->where('moment_id', $id)->where('comment', 'second')->value('id');

        Sanctum::actingAs($stranger);
        $this->api('DELETE', "/api/moment/{$id}/comment/{$first}")->assertStatus(403);
        $this->assertSame(2, DB::table('moment_user_comments')->where('moment_id', $id)->count());

        Sanctum::actingAs($commenter);
        $this->api('DELETE', "/api/moment/{$id}/comment/{$first}")->assertOk();
        Sanctum::actingAs($author);
        $this->api('DELETE', "/api/moment/{$id}/comment/{$second}")->assertOk();
        $this->assertSame(0, DB::table('moment_user_comments')->where('moment_id', $id)->count());

        $this->api('DELETE', "/api/moment/{$id}/comment/{$first}")->assertStatus(404);
        $this->api('POST', '/api/moment/99999999/comment', ['comment' => 'x'])->assertStatus(402);
        $this->api('GET', '/api/moment/99999999/comment')->assertStatus(402);
    }

    public function test_only_the_author_deletes_a_moment_and_its_rows_go_with_it(): void
    {
        $author = $this->appUser();
        $other = $this->appUser();
        $id = $this->moment($author->id);
        DB::table('moment_user_likes')->insert(['moment_id' => $id, 'user_id' => $other->id, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($other);
        $this->api('DELETE', "/api/moment/{$id}")->assertStatus(403);
        $this->assertSame(1, DB::table('moment')->where('id', $id)->count());

        Sanctum::actingAs($author);
        $this->api('DELETE', "/api/moment/{$id}")->assertOk();
        $this->assertSame(0, DB::table('moment')->where('id', $id)->count());
        $this->assertSame(0, DB::table('moment_user_likes')->where('moment_id', $id)->count());
        $this->api('DELETE', "/api/moment/{$id}")->assertStatus(404);
    }

    public function test_report_is_written_once_and_refused_for_the_author_the_empty_and_the_long(): void
    {
        $author = $this->appUser();
        $reporter = $this->appUser();
        $id = $this->moment($author->id);

        Sanctum::actingAs($reporter);
        $this->api('POST', "/api/moment/{$id}/report", ['description' => 'rude', 'type' => 'spam'])->assertOk()->assertJsonPath('success', true);
        $row = DB::table('report_moments')->where('moment_id', $id)->first();
        $this->assertSame([$reporter->id, $author->id, 'rude', 'spam'], [(int) $row->Reporter_id, (int) $row->Reported_id, $row->description, $row->type]);

        $this->api('POST', "/api/moment/{$id}/report", ['description' => 'again', 'type' => 'spam'])->assertStatus(402);
        $this->assertSame(1, DB::table('report_moments')->where('moment_id', $id)->count());

        $this->api('POST', "/api/moment/{$id}/report", ['type' => 'spam'])->assertStatus(422)->assertJsonPath('success', false);
        $this->api('POST', "/api/moment/{$id}/report", ['description' => 'x'])->assertStatus(422)->assertJsonPath('success', false);
        $this->api('POST', "/api/moment/{$id}/report", ['description' => str_repeat('a', 256), 'type' => 'spam'])->assertStatus(422);
        $this->api('POST', '/api/moment/99999999/report', ['description' => 'x', 'type' => 'y'])->assertStatus(402);

        Sanctum::actingAs($author);
        $this->api('POST', "/api/moment/{$id}/report", ['description' => 'mine', 'type' => 'spam'])->assertStatus(422);
        $this->assertSame(1, DB::table('report_moments')->where('moment_id', $id)->count());
    }

    public function test_a_gift_on_a_moment_is_refused_without_the_gifts_and_writes_nothing(): void
    {
        $sender = $this->appUser();
        $id = $this->moment($this->appUser()->id);
        Sanctum::actingAs($sender);

        $this->api('POST', "/api/moment/{$id}/gift", ['gift_id' => 1, 'num' => 1])->assertStatus(404);
        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $id)->count());
        $this->api('POST', "/api/moment/{$id}/gift", ['num' => 1])->assertStatus(422)->assertJsonPath('success', false);
        $this->api('POST', "/api/moment/{$id}/gift", ['gift_id' => 1, 'num' => 0])->assertStatus(422)->assertJsonPath('success', false);
        $this->api('POST', '/api/moment/99999999/gift', ['gift_id' => 1, 'num' => 1])->assertStatus(404);
    }

    public function test_the_gift_list_of_a_moment_sums_each_sender(): void
    {
        $a = $this->appUser();
        $b = $this->appUser();
        $id = $this->moment($this->appUser()->id);
        foreach ([[$a, 2], [$a, 3], [$b, 1]] as [$user, $num]) {
            DB::table('moment_user_gifts')->insert(['moment_id' => $id, 'user_id' => $user->id, 'gift_id' => 1, 'num' => $num, 'created_at' => now(), 'updated_at' => now()]);
        }
        Sanctum::actingAs($b);
        // the list is only read when the gifts are there: they say so by this call
        // the gifts feature may be installed and own this name: the test answers for it from a clean table of calls
        \App\Support\FeatureCalls::flush();
        \App\Support\FeatureCalls::register('feed_gifts.find', 'moments', fn () => null);

        $rows = $this->api('GET', "/api/moments/users/{$id}/gifts")->assertOk()->json('data');
        $byUser = array_column($rows, 'total_num_gift', 'id');
        $this->assertSame([$a->id => 5, $b->id => 1], $byUser);
        \App\Support\FeatureCalls::flush();
    }

    public function test_without_a_login_every_route_refuses(): void
    {
        $id = $this->moment($this->appUser()->id);
        foreach ([['GET', '/api/moment'], ['POST', '/api/moment'], ['POST', "/api/moment/{$id}/like"], ['POST', "/api/moment/{$id}/comment"], ['POST', "/api/moment/{$id}/view"], ['GET', "/api/moments/users/{$id}/gifts"]] as [$method, $uri]) {
            $this->api($method, $uri)->assertUnauthorized();
        }
    }
}
