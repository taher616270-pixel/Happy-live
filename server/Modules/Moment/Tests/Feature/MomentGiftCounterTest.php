<?php

namespace Modules\Moment\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Moment\Services\MomentGiftRecord;
use Modules\Moment\Services\MomentScores;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The number of gifts a moment has collected (f_moments__scores.gifts_n): moved by one relative statement when a gift is recorded (so two gifts at the
 * same moment both count), mended by the recount, backfilled by the migration, and read by the feed in the statement that reads the moments (no
 * statement per card).
 */
class MomentGiftCounterTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasColumn('f_moments__scores', 'gifts_n')) {
            $this->markTestSkipped('needs the MySQL schema with f_moments__scores.gifts_n');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();
        FeatureCalls::flush();
        FeatureCalls::register('feed_gifts.find', 'moment', fn () => null);
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        parent::tearDown();
    }

    private function moment(int $userId): int
    {
        $id = (int) DB::table('moment')->insertGetId(['user_id' => $userId, 'description' => 'm', 'created_at' => now(), 'updated_at' => now()]);
        app(MomentScores::class)->recount($id);

        return $id;
    }

    /** a gift recorded the way both routes of a gift end (MomentGiftRecord::write), with no gift row of the other feature behind it */
    private function gift(int $momentId, int $senderId, int $number, int $coins = 0): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            MomentGiftRecord::write($momentId, 987654, $senderId, $number, $coins);
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function stored(int $momentId): int
    {
        return (int) DB::table('f_moments__scores')->where('moment_id', $momentId)->value('gifts_n');
    }

    public function test_each_gift_adds_its_number_to_the_count_of_the_moment(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $id = $this->moment($author->id);
        $this->assertSame(0, $this->stored($id));

        $this->gift($id, $sender->id, 2, 100);
        $this->gift($id, $sender->id, 3, 0); // a gift from the bag earns no coins and still counts
        $this->assertSame(5, $this->stored($id));
        $this->assertSame(5, (int) DB::table('moment_user_gifts')->where('moment_id', $id)->sum('num'), 'the stored number is the sum of the rows');
    }

    public function test_two_gifts_at_the_same_moment_both_count(): void
    {
        $author = $this->appUser();
        $a = $this->appUser();
        $b = $this->appUser();
        $id = $this->moment($author->id);

        $this->gift($id, $a->id, 2);
        // what a second request does between the first one's statement and its own: the stored number moved under it. The statement is relative to the
        // number that is stored then, never to the one a request read earlier, so nothing is lost
        DB::table('f_moments__scores')->where('moment_id', $id)->update(['gifts_n' => 10]);
        $this->gift($id, $b->id, 4);

        $this->assertSame(14, $this->stored($id));
    }

    public function test_the_recount_mends_a_counter_that_drifted(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $id = $this->moment($author->id);
        $this->gift($id, $sender->id, 2);
        $this->gift($id, $sender->id, 1);
        DB::table('f_moments__scores')->where('moment_id', $id)->update(['gifts_n' => 99]);

        app(MomentScores::class)->recount($id);

        $this->assertSame(3, $this->stored($id));
    }

    public function test_the_migration_backfills_what_was_sent_before_it(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $id = $this->moment($author->id);
        $other = $this->moment($author->id);
        foreach ([[$id, 4], [$id, 1], [$other, 7]] as [$moment, $num]) {
            DB::table('moment_user_gifts')->insert(['moment_id' => $moment, 'user_id' => $sender->id, 'gift_id' => 987654, 'num' => $num, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('f_moments__scores')->whereIn('moment_id', [$id, $other])->update(['gifts_n' => 0]);

        (require base_path('Modules/Moment/Database/Migrations/2026_11_13_100000_f_moments_scores_gifts_n.php'))->up();

        $this->assertSame(5, $this->stored($id));
        $this->assertSame(7, $this->stored($other));
    }

    /** the cards of one page of the feed (id => gift count) and the statements that were run to read them */
    private function readFeed(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $res = $this->getJson('/api/moments/feed')->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $cards = collect($res->json('data.items') ?? $res->json('data'));

        return [$cards->pluck('gifts_count', 'id')->all(), $queries];
    }

    public function test_the_feed_reads_the_count_with_the_moments_and_costs_no_query_per_card(): void
    {
        $viewer = $this->appUser();
        $author = $this->appUser();
        $sender = $this->appUser();
        Sanctum::actingAs($viewer);

        $first = $this->moment($author->id);
        $this->gift($first, $sender->id, 2);
        [$counts, $few] = $this->readFeed();
        $this->assertSame(2, $counts[$first]);

        $ids = [$first];
        for ($i = 1; $i <= 8; $i++) {
            $ids[] = $id = $this->moment($this->appUser()->id);
            $this->gift($id, $sender->id, $i);
        }
        [$counts, $many] = $this->readFeed();

        foreach ($ids as $i => $id) {
            $this->assertSame($i === 0 ? 2 : $i, $counts[$id], "the card of moment {$id}");
        }
        // the author's look and follow flags (UserResource) cost statements per card whatever the gift count is: what is counted here is what the gift count costs
        $ofGifts = fn (array $queries) => array_values(array_filter($queries, fn ($q) => str_contains($q, 'gifts_n')));
        $this->assertCount(1, $ofGifts($few), 'one card: the count rides in the statement that reads the moments');
        $this->assertCount(1, $ofGifts($many), "nine cards cost the gift count no statement more than one card: \n" . implode("\n", $ofGifts($many)));
        $this->assertSame([], array_values(array_filter($many, fn ($q) => str_contains($q, 'moment_user_gifts'))), 'the gift rows are not added up for the cards');
    }

    public function test_without_the_gifts_feature_the_card_says_zero_and_reads_no_count(): void
    {
        $viewer = $this->appUser();
        $author = $this->appUser();
        $id = $this->moment($author->id);
        $this->gift($id, $this->appUser()->id, 3);
        Sanctum::actingAs($viewer);
        FeatureCalls::flush();

        [$counts, $queries] = $this->readFeed();

        $this->assertSame(0, $counts[$id]);
        $this->assertSame([], array_values(array_filter($queries, fn ($q) => str_contains($q, 'gifts_n'))));
    }
}
