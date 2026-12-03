<?php

namespace Modules\Moment\Tests\Feature;

use App\Models\Ban;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Moment\Services\MomentFeed;
use Modules\Moment\Services\MomentFeedRanking;
use Modules\Moment\Services\MomentScores;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The order of the moments feed (MomentFeedRanking's numbers): the score, the draw among the best, a refresh that brings others, a scroll that never
 * repeats, the place kept for the new and for the classics, and the spread of the authors. Each case builds the shape it is about.
 */
class MomentFeedRankingTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private array $likers = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('f_moments__scores')) {
            $this->markTestSkipped('needs the MySQL schema with the ranking tables');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();
        \App\Support\SearchFilters::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    protected function tearDown(): void
    {
        \App\Support\SearchFilters::flush();
        parent::tearDown();
    }

    private function moment(int $userId, ?\DateTimeInterface $at = null, int $likes = 0): int
    {
        $at ??= now();
        $id = (int) DB::table('moment')->insertGetId(['user_id' => $userId, 'description' => 'm', 'created_at' => $at, 'updated_at' => $at]);
        for ($i = 0; $i < $likes; $i++) {
            DB::table('moment_user_likes')->insert(['moment_id' => $id, 'user_id' => $this->liker($i)]);
        }
        app(MomentScores::class)->recount($id);

        return $id;
    }

    private function liker(int $i): int
    {
        return $this->likers[$i] ??= $this->appUser()->id;
    }

    private function feed(?string $cursor = null): array
    {
        $res = $this->withHeaders(['Accept' => 'application/json'])->getJson('/api/moments/feed' . ($cursor ? '?cursor=' . $cursor : ''))->assertOk();

        return [array_column($res->json('data'), 'id'), $res->json('paginates.next_cursor')];
    }

    /** every page of one scroll */
    private function scroll(): array
    {
        $all = [];
        $cursor = null;
        do {
            [$ids, $cursor] = $this->feed($cursor);
            $all[] = $ids;
        } while ($cursor !== null && count($all) < 30);

        return $all;
    }

    /** the draw always takes the first of the open ones: the best by score, the places kept for the new and the classics as they come */
    private function bestFirst(): void
    {
        $feed = new MomentFeed();
        $feed->random = fn () => 0.0;
        $this->app->instance(MomentFeed::class, $feed);
    }

    public function test_the_score_is_the_points_over_the_age_in_hours_plus_two_to_the_one_and_a_half(): void
    {
        $this->assertEqualsWithDelta(1 * 1 + 2 * 2 + 3 * 3 + 10 * 0.1, MomentFeedRanking::points(1, 2, 3, 10, 0), 1e-9);
        $this->assertEqualsWithDelta(16.0 / 8.0, MomentFeedRanking::score(16.0, 2.0), 1e-9, '16 / (2 + 2)^1.5 = 16 / 8');
        $this->assertGreaterThan(MomentFeedRanking::score(5.0, 30.0), MomentFeedRanking::score(5.0, 3.0), 'the same points are worth more while the moment is young');
    }

    public function test_the_stored_score_follows_the_points_and_the_age_and_the_rescore_renews_it(): void
    {
        $id = $this->moment($this->appUser()->id, now()->subHours(6), 4);
        DB::table('f_moments__shares')->insert(['moment_id' => $id, 'user_id' => $this->appUser()->id, 'created_at' => now()]);
        DB::table('moment')->where('id', $id)->update(['views_count' => 20]);
        app(MomentScores::class)->recount($id);

        $row = DB::table('f_moments__scores')->where('moment_id', $id)->first();
        $this->assertEqualsWithDelta(4 * 1 + 3 + 20 * 0.1, $row->points, 1e-9);
        $this->assertEqualsWithDelta($row->points / (6 + 2) ** 1.5, $row->score, 1e-3);

        DB::table('moment')->where('id', $id)->update(['created_at' => now()->subHours(30)]);
        app(MomentScores::class)->rescore();
        $later = DB::table('f_moments__scores')->where('moment_id', $id)->first();
        $this->assertEqualsWithDelta($row->points, $later->points, 1e-9);
        $this->assertEqualsWithDelta($later->points / (30 + 2) ** 1.5, $later->score, 1e-3, 'the score fell with the age');
    }

    public function test_a_moment_with_more_points_comes_before_one_with_fewer_when_the_draw_takes_the_best(): void
    {
        $me = $this->appUser();
        $low = $this->moment($this->appUser()->id, now()->subHour(), 1);
        $high = $this->moment($this->appUser()->id, now()->subHour(), 6);
        $mid = $this->moment($this->appUser()->id, now()->subHour(), 3);
        Sanctum::actingAs($me);
        $this->bestFirst();

        [$ids] = $this->feed();

        $this->assertSame([$high, $mid, $low], $ids);
    }

    public function test_a_refresh_brings_other_moments_and_a_scroll_never_repeats(): void
    {
        $me = $this->appUser();
        $authors = [];
        for ($i = 0; $i < 12; $i++) {
            $authors[] = $this->appUser()->id;
        }
        for ($i = 0; $i < 36; $i++) {
            $this->moment($authors[$i % 12], now()->subHours(1 + $i % 5), $i % 4);
        }
        Sanctum::actingAs($me);

        [$firstPage] = $this->feed();
        Cache::flush();
        [$again] = $this->feed();
        $this->assertSame([], array_intersect($again, $firstPage), 'a refresh brings moments the first page did not');

        Cache::flush();
        DB::table('f_moments__shown')->delete();
        $flat = array_merge(...$this->scroll());
        $this->assertSame(count($flat), count(array_unique($flat)), 'no moment twice in one scroll');
        $this->assertCount(36, $flat, 'the scroll reaches all of them');
    }

    public function test_when_the_unseen_run_out_the_seen_come_back_the_oldest_shown_first(): void
    {
        $me = $this->appUser();
        $a = $this->moment($this->appUser()->id);
        $b = $this->moment($this->appUser()->id);
        $c = $this->moment($this->appUser()->id);
        DB::table('f_moments__shown')->insert([
            ['user_id' => $me->id, 'moment_id' => $a, 'shown_at' => now()->subHours(3)],
            ['user_id' => $me->id, 'moment_id' => $b, 'shown_at' => now()->subHours(20)],
            ['user_id' => $me->id, 'moment_id' => $c, 'shown_at' => now()->subHours(10)],
        ]);
        Sanctum::actingAs($me);

        [$ids] = $this->feed();

        $this->assertSame([$b, $c, $a], $ids);
    }

    public function test_a_moment_shown_a_day_ago_is_a_candidate_again(): void
    {
        $me = $this->appUser();
        $old = $this->moment($this->appUser()->id, now()->subHours(2), 5);
        $other = $this->moment($this->appUser()->id, now()->subHours(2), 1);
        DB::table('f_moments__shown')->insert(['user_id' => $me->id, 'moment_id' => $old, 'shown_at' => now()->subHours(25)]);
        Sanctum::actingAs($me);
        $this->bestFirst();

        [$ids] = $this->feed();

        $this->assertSame([$old, $other], $ids, 'unseen again, so it leads on its score');
    }

    public function test_a_new_moment_with_no_interaction_gets_the_place_kept_for_it(): void
    {
        $me = $this->appUser();
        for ($i = 0; $i < 30; $i++) {
            $this->moment($this->appUser()->id, now()->subHours(8 + $i), 10);
        }
        $new = $this->moment($this->appUser()->id, now()->subMinutes(30));
        Sanctum::actingAs($me);
        $this->bestFirst();

        [$ids] = $this->feed();

        $this->assertSame($new, $ids[MomentFeedRanking::FRESH_SLOT], 'the place kept for the new, one in five');
    }

    public function test_a_classic_of_forty_days_with_many_points_shows_in_the_first_two_pages(): void
    {
        $me = $this->appUser();
        $classic = $this->moment($this->appUser()->id, now()->subDays(40), 40);
        DB::table('moment')->where('id', $classic)->update(['views_count' => 200]);
        app(MomentScores::class)->recount($classic);
        for ($i = 0; $i < 40; $i++) {
            $this->moment($this->appUser()->id, now()->subHours(2 + $i % 6), 2);
        }
        Sanctum::actingAs($me);

        [$one, $cursor] = $this->feed();
        [$two] = $this->feed($cursor);

        $this->assertContains($classic, array_merge($one, $two), 'old, loved and not shown this week: it comes');
    }

    public function test_a_classic_the_person_saw_this_week_is_not_the_place_kept_for_classics(): void
    {
        $me = $this->appUser();
        $classic = $this->moment($this->appUser()->id, now()->subDays(40), 40);
        DB::table('f_moments__shown')->insert(['user_id' => $me->id, 'moment_id' => $classic, 'shown_at' => now()->subDays(3)]);
        for ($i = 0; $i < 15; $i++) {
            $this->moment($this->appUser()->id, now()->subHours(2), 2);
        }
        Sanctum::actingAs($me);
        $this->bestFirst();

        [$ids] = $this->feed();

        $this->assertNotSame($classic, $ids[MomentFeedRanking::CLASSIC_SLOT]);
    }

    public function test_no_author_twice_in_a_row_and_at_most_two_in_a_page(): void
    {
        $me = $this->appUser();
        $busy = $this->appUser()->id;
        for ($i = 0; $i < 8; $i++) {
            $this->moment($busy, now()->subHours(1), 9);
        }
        for ($i = 0; $i < 40; $i++) {
            $this->moment($this->appUser()->id, now()->subHours(2), 1);
        }
        Sanctum::actingAs($me);
        $this->bestFirst();

        $pages = $this->scroll();
        $owner = DB::table('moment')->pluck('user_id', 'id')->all();

        $most = 0;
        foreach (array_slice($pages, 0, 3) as $ids) {
            $mine = count(array_filter($ids, fn ($id) => $owner[$id] === $busy));
            $this->assertLessThanOrEqual(2, $mine, 'two of one author in a page, no more (the number itself: 2)');
            $most = max($most, $mine);
        }
        $this->assertSame(2, $most, 'and a page does carry two of the busy author while there are others to fill it');
        $flat = array_merge(...$pages);
        for ($i = 1; $i < count($flat); $i++) {
            $this->assertNotSame($owner[$flat[$i - 1]], $owner[$flat[$i]], "places {$i} and " . ($i - 1));
        }
    }

    public function test_the_blocked_the_banned_and_the_deleted_are_left_out_and_the_rest_stay(): void
    {
        $me = $this->appUser();
        $blocked = $this->appUser();
        $banned = $this->appUser();
        $gone = $this->appUser();
        $fine = $this->appUser();
        $this->moment($blocked->id, null, 5);
        $this->moment($banned->id, null, 5);
        $this->moment($gone->id, null, 5);
        $d = $this->moment($fine->id);
        DB::table('users')->where('id', $gone->id)->update(['deleted_at' => now()]);
        Ban::create(['uid' => $banned->uid, 'user_id' => $banned->id, 'type' => 'account', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        \App\Support\SearchFilters::register('test', fn (int $user) => [$blocked->id]);
        Sanctum::actingAs($me);

        [$ids] = $this->feed();

        $this->assertSame([$d], $ids);
    }

    public function test_the_feed_reads_the_stored_score_it_never_scores_the_table_in_a_request(): void
    {
        $me = $this->appUser();
        for ($i = 0; $i < 6; $i++) {
            $this->moment($this->appUser()->id, null, 1);
        }
        Sanctum::actingAs($me);
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql;
        });

        $this->feed();

        $this->assertNotEmpty($sql);
        foreach ($sql as $statement) {
            $this->assertStringNotContainsStringIgnoringCase('pow(', $statement);
            $this->assertStringNotContainsStringIgnoringCase(' not in (', $statement, 'what was shown is a NOT EXISTS on the shown table, never a list of ids');
            if (stripos($statement, 'order by') !== false) {
                $this->assertStringNotContainsStringIgnoringCase('count(', $statement, 'what the feed orders by is the stored score, not a count');
            }
        }
    }

    public function test_a_share_counts_once_for_each_person_and_never_for_the_author(): void
    {
        $author = $this->appUser();
        $me = $this->appUser();
        $id = $this->moment($author->id);
        Sanctum::actingAs($me);
        $this->withHeaders(['Accept' => 'application/json'])->postJson("/api/moment/{$id}/share")->assertOk();
        $this->withHeaders(['Accept' => 'application/json'])->postJson("/api/moment/{$id}/share")->assertOk();
        $this->assertEqualsWithDelta(MomentFeedRanking::SHARE, (float) DB::table('f_moments__scores')->where('moment_id', $id)->value('points'), 1e-9);

        Sanctum::actingAs($author);
        $this->withHeaders(['Accept' => 'application/json'])->postJson("/api/moment/{$id}/share")->assertOk();
        $this->assertSame(1, DB::table('f_moments__shares')->where('moment_id', $id)->count());
    }

    private function giftFrom(int $momentId, int $userId, int $coins): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            // the moment's own record of the gift, as its gift route writes it; the gift id is nobody's
            \Modules\Moment\Services\MomentGiftRecord::write($momentId, 987654, $userId, 1, $coins);
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function points(int $id): float
    {
        return (float) DB::table('f_moments__scores')->where('moment_id', $id)->value('points');
    }

    public function test_a_moment_with_a_million_coins_of_gifts_has_about_twelve_points_less_than_fifteen_likes(): void
    {
        $gifted = $this->moment($this->appUser()->id);
        $this->giftFrom($gifted, $this->appUser()->id, 1000000);
        $liked = $this->moment($this->appUser()->id, null, 15);

        $this->assertEqualsWithDelta(12.0, $this->points($gifted), 0.001);
        $this->assertLessThan($this->points($liked), $this->points($gifted));
        $this->assertEqualsWithDelta(2.0, MomentFeedRanking::giftPoints(9), 1e-9, '10 coins of 1 + 9: 2 x log10(10)');
        $this->assertEqualsWithDelta(6.0, MomentFeedRanking::giftPoints(999), 1e-9);
    }

    public function test_a_bigger_gift_always_earns_more_points_than_a_smaller_one_there_is_no_cap(): void
    {
        $last = -1.0;
        foreach ([0, 1, 10, 1000, 1000000, 1000000000, 100000000000] as $coins) {
            $id = $this->moment($this->appUser()->id);
            if ($coins > 0) {
                $this->giftFrom($id, $this->appUser()->id, $coins);
            }
            $this->assertGreaterThan($last, $this->points($id), "{$coins} coins");
            $last = $this->points($id);
        }
    }

    public function test_the_gifts_of_many_people_add_their_coins_before_the_logarithm(): void
    {
        $id = $this->moment($this->appUser()->id);
        $this->giftFrom($id, $this->appUser()->id, 400);
        $this->giftFrom($id, $this->appUser()->id, 599);

        $this->assertEqualsWithDelta(MomentFeedRanking::giftPoints(999), $this->points($id), 1e-9);
    }

    public function test_a_gift_sent_through_the_general_send_counts_like_one_sent_on_the_moments_own_route(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $id = $this->moment($author->id);
        $place = \Modules\Moment\Services\MomentGiftRecord::declaration();

        $this->assertSame($author->id, $place['send_check']($sender, $id, $author->id)?->id, 'the author is who a gift on the moment goes to');
        $this->assertNull($place['send_check']($sender, $id, $sender->id), 'nobody else');
        $this->assertNull($place['send_check']($sender, $id + 999999, $author->id), 'a moment that is gone');
        \App\Support\SearchFilters::register('test', fn (int $user) => [$author->id]);
        $this->assertNull($place['send_check']($sender, $id, $author->id), 'a block stands between them');

        Schema::disableForeignKeyConstraints();
        try {
            $place['send_record']($sender, $author, $id, (object) ['id' => 987654, 'price' => 500], 2, 'coins');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        $this->assertSame(1000, (int) DB::table('f_moments__gift_values')->where('moment_id', $id)->value('coins'), 'price x number');
        $this->assertEqualsWithDelta(MomentFeedRanking::giftPoints(1000), $this->points($id), 1e-9);
        $this->assertSame(1, DB::table('moment_user_gifts')->where('moment_id', $id)->count(), 'the row under the post is there too');
    }

    public function test_a_like_or_a_comment_moves_a_counter_it_does_not_count_the_rows_and_unliking_takes_it_back(): void
    {
        $author = $this->appUser();
        $id = $this->moment($author->id);
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql;
        });

        $like = \Modules\Moment\Entities\MomentLikes::create(['moment_id' => $id, 'user_id' => $this->appUser()->id]);
        \Modules\Moment\Entities\MomentCommint::create(['moment_id' => $id, 'user_id' => $this->appUser()->id, 'comment' => 'c']);

        $row = DB::table('f_moments__scores')->where('moment_id', $id)->first();
        $this->assertSame([1, 1], [(int) $row->likes_n, (int) $row->comments_n]);
        $this->assertEqualsWithDelta(1 * 1 + 1 * 2, (float) $row->points, 1e-9);
        foreach ($sql as $statement) {
            $this->assertStringNotContainsStringIgnoringCase('count(', $statement, 'an event does not count from zero');
        }

        $like->delete();
        $this->assertSame(0, (int) DB::table('f_moments__scores')->where('moment_id', $id)->value('likes_n'));
        DB::table('f_moments__scores')->where('moment_id', $id)->update(['likes_n' => 40, 'comments_n' => 40]);
        app(MomentScores::class)->rescore(0);
        $this->assertSame([0, 1], [(int) DB::table('f_moments__scores')->where('moment_id', $id)->value('likes_n'), (int) DB::table('f_moments__scores')->where('moment_id', $id)->value('comments_n')], 'the rescore mends a drift');
    }

    public function test_the_rescore_renews_the_recent_moments_and_leaves_the_old_ones_alone(): void
    {
        $old = $this->moment($this->appUser()->id, now()->subDays(MomentFeedRanking::RESCORE_DAYS + 20), 3);
        $recent = $this->moment($this->appUser()->id, now()->subDays(2), 3);
        $stale = now()->subDay()->startOfSecond();
        DB::table('f_moments__scores')->whereIn('moment_id', [$old, $recent])->update(['scored_at' => $stale, 'score' => 0]);

        $since = app(MomentScores::class)->windowStart();
        $this->assertNotNull($since);
        $this->assertGreaterThan($old, $since);
        app(MomentScores::class)->rescore($since);

        $this->assertGreaterThan(0.0, (float) DB::table('f_moments__scores')->where('moment_id', $recent)->value('score'), 'the recent one is renewed');
        $this->assertSame(0.0, (float) DB::table('f_moments__scores')->where('moment_id', $old)->value('score'), 'the old one is not walked');
    }

    public function test_the_points_and_the_score_are_the_same_number_in_php_and_in_sql(): void
    {
        $id = $this->moment($this->appUser()->id, now()->subMinutes(330), 7);
        for ($i = 0; $i < 3; $i++) {
            DB::table('moment_user_comments')->insert(['moment_id' => $id, 'user_id' => $this->appUser()->id, 'comment' => 'c', 'created_at' => now(), 'updated_at' => now()]);
        }
        for ($i = 0; $i < 2; $i++) {
            DB::table('f_moments__shares')->insert(['moment_id' => $id, 'user_id' => $this->appUser()->id, 'created_at' => now()]);
        }
        DB::table('f_moments__gift_values')->insert(['moment_id' => $id, 'user_id' => $this->appUser()->id, 'coins' => 12345, 'created_at' => now()]);
        DB::table('moment')->where('id', $id)->update(['views_count' => 55]);

        app(MomentScores::class)->rescore(0);
        $row = DB::table('f_moments__scores')->where('moment_id', $id)->first();

        $php = MomentFeedRanking::points(7, 3, 2, 55, 12345);
        $this->assertEqualsWithDelta($php, (float) $row->points, 1e-9, 'points: SQL = PHP');
        $age = (now()->timestamp - \Illuminate\Support\Carbon::parse(DB::table('moment')->where('id', $id)->value('created_at'))->timestamp) / 3600;
        $this->assertEqualsWithDelta(MomentFeedRanking::score($php, $age), (float) $row->score, 1e-4, 'score: SQL = PHP');
    }

    public function test_the_migration_undoes_what_can_be_worked_out_and_keeps_what_people_did(): void
    {
        $text = (string) file_get_contents(dirname(__DIR__, 2) . '/Database/Migrations/2026_11_08_100000_f_moments_rank_tables.php');
        $down = substr($text, strpos($text, 'function down'));

        $this->assertStringContainsString('f_moments__scores', $down);
        $this->assertStringContainsString('f_moments__shown', $down);
        $this->assertStringNotContainsString('f_moments__shares', $down);
        $this->assertStringNotContainsString('f_moments__gift_values', $down);
    }

    public function test_the_views_alone_lift_a_moment_of_forty_days_into_the_place_for_classics(): void
    {
        $me = $this->appUser();
        $old = $this->moment($this->appUser()->id, now()->subDays(40));
        for ($i = 0; $i < 25; $i++) {
            $this->moment($this->appUser()->id, now()->subHours(2 + $i % 5), 2);
        }
        $this->assertEqualsWithDelta(0.0, $this->points($old), 1e-9);

        $feed = app(\Modules\Moment\Services\MomentFeed::class);
        for ($i = 0; $i < 30; $i++) {
            $feed->recordView($old, $this->appUser()->id);
        }

        $this->assertEqualsWithDelta(30 * 0.1, $this->points($old), 1e-9, 'the views are points, whatever the age of the moment');
        $this->assertGreaterThan(0.0, (float) DB::table('f_moments__scores')->where('moment_id', $old)->value('score'));
        Sanctum::actingAs($me);
        [$ids] = $this->feed();
        $this->assertSame($old, $ids[MomentFeedRanking::CLASSIC_SLOT], 'the highest points (3 against 2), so the classic place is its');
    }
}
