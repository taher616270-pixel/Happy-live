<?php

namespace Modules\Moment\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Social\Api\SocialGraph;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The moments: one feed paged by a cursor (its order is MomentFeedRankingTest's), the search over the text, the first comment and the author's name,
 * and the fields of the card.
 */
class MomentFeedAndSearchTest extends TestCase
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

    private function api(string $uri)
    {
        return $this->withHeaders(['Accept' => 'application/json'])->getJson($uri);
    }

    private function moment(int $userId, string $text, ?\DateTimeInterface $at = null): int
    {
        $at ??= now();

        $id = (int) DB::table('moment')->insertGetId(['user_id' => $userId, 'description' => $text, 'created_at' => $at, 'updated_at' => $at]);
        app(\Modules\Moment\Services\MomentScores::class)->recount($id);

        return $id;
    }

    private function follows(array $ids): void
    {
        $graph = $this->createMock(SocialGraph::class);
        $graph->method('followedIds')->willReturn($ids);
        $graph->method('followedAmong')->willReturnCallback(fn (int $user, array $of) => array_values(array_intersect($ids, $of)));
        $graph->method('isFollowing')->willReturnCallback(fn (int $user, int $other) => in_array($other, $ids, true));
        $this->app->instance(SocialGraph::class, $graph);
    }

    public function test_the_card_carries_its_fields(): void
    {
        $me = $this->appUser();
        $author = $this->appUser();
        $friend = $this->appUser();
        $this->follows([$author->id]);
        $id = $this->moment($author->id, 'with a picture');
        DB::table('moment_galleries')->insert(['moment_id' => $id, 'image' => 'moments/a.jpg', 'width' => 800, 'height' => 600, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('moment_user_comments')->insert([
            ['moment_id' => $id, 'user_id' => $friend->id, 'comment' => 'first!', 'created_at' => now()->subMinute(), 'updated_at' => now()],
            ['moment_id' => $id, 'user_id' => $me->id, 'comment' => 'second', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('moment_user_likes')->insert(['moment_id' => $id, 'user_id' => $me->id]);
        DB::table('moment')->where('id', $id)->update(['views_count' => 7]);
        Sanctum::actingAs($me);

        $row = collect($this->api('/api/moments/feed')->assertOk()->json('data'))->firstWhere('id', $id);

        $this->assertSame(800, $row['width']);
        $this->assertSame(600, $row['height']);
        $this->assertSame(7, $row['views_count']);
        $this->assertSame(2, $row['comment_num']);
        $this->assertSame(1, $row['like_num']);
        $this->assertTrue($row['liked_by_me']);
        $this->assertTrue($row['is_following_author']);
        $this->assertSame(['user_name' => $friend->name, 'text' => 'first!'], $row['first_comment']);
    }

    public function test_the_search_reads_the_text_the_first_comment_and_the_author_name_and_counts_the_results(): void
    {
        $me = $this->appUser();
        $author = $this->appUser();
        $named = $this->appUser();
        $byText = $this->moment($author->id, 'a purple sunset');
        $byComment = $this->moment($author->id, 'plain');
        $notFirst = $this->moment($author->id, 'plain too');
        $byName = $this->moment($named->id, 'nothing here');
        DB::table('users')->where('id', $named->id)->update(['name' => 'Zebulon Quux']);
        DB::table('moment_user_comments')->insert([
            ['moment_id' => $byComment, 'user_id' => $me->id, 'comment' => 'what a purple thing', 'created_at' => now(), 'updated_at' => now()],
            ['moment_id' => $notFirst, 'user_id' => $me->id, 'comment' => 'boring', 'created_at' => now()->subMinute(), 'updated_at' => now()],
            ['moment_id' => $notFirst, 'user_id' => $me->id, 'comment' => 'purple but second', 'created_at' => now(), 'updated_at' => now()],
        ]);
        Sanctum::actingAs($me);

        $res = $this->api('/api/moments/search?q=purple')->assertOk();
        $this->assertEqualsCanonicalizing([$byText, $byComment], array_column($res->json('data'), 'id'), 'the text and the first comment, not the second comment');
        $this->assertSame(2, $res->json('paginates.meta.total'));

        $this->assertSame([$byName], array_column($this->api('/api/moments/search?q=Zebulon')->assertOk()->json('data'), 'id'));
        $this->assertSame([], $this->api('/api/moments/search?q=' . urlencode('%'))->assertOk()->json('data'), 'a percent sign is a character, not a wildcard');
        $this->assertSame([], $this->api('/api/moments/search?q=')->assertOk()->json('data'));
        $this->assertSame(0, $this->api('/api/moments/search?q=nomatchatall')->assertOk()->json('paginates.meta.total'));
    }

    public function test_the_moments_of_a_person_in_a_block_with_me_are_not_in_the_feed_either_way(): void
    {
        $me = $this->appUser();
        $blockedByMe = $this->appUser();
        $blockedMe = $this->appUser();
        $fine = $this->appUser();
        $a = $this->moment($blockedByMe->id, 'i blocked him');
        $b = $this->moment($blockedMe->id, 'he blocked me');
        $c = $this->moment($fine->id, 'nobody blocked');
        \App\Support\SearchFilters::flush();
        \App\Support\SearchFilters::register('test', fn (int $user) => $user === $me->id ? [$blockedByMe->id, $blockedMe->id] : []);
        Sanctum::actingAs($me);

        try {
            $ids = array_column($this->api('/api/moments/feed')->assertOk()->json('data'), 'id');
            $this->assertNotContains($a, $ids, 'a person I blocked');
            $this->assertNotContains($b, $ids, 'a person who blocked me');
            $this->assertContains($c, $ids);
        } finally {
            \App\Support\SearchFilters::flush();
        }
    }

    public function test_the_old_feed_types_answer_an_empty_page_not_an_error(): void
    {
        $me = $this->appUser();
        $this->moment($this->appUser()->id, 'there');
        Sanctum::actingAs($me);

        foreach ([3, 4, 5, 6] as $type) {
            $res = $this->api("/api/moment?type={$type}&page=1")->assertOk()->assertJsonPath('success', true);
            $this->assertSame([], $res->json('data'), "type {$type}");
            $this->assertNotNull($res->json('paginates'), "type {$type} keeps the page shape the old apps read");
        }
    }
}
