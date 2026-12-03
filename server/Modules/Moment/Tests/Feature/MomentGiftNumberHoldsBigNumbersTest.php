<?php

namespace Modules\Moment\Tests\Feature;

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
 * Owner's rule (11-16): an amount holds 9e15. A buyer who sets $1 = 50,000,000 coins sends more than an int's 2,147,483,647 gifts of one coin, so the
 * number of gifts of a send (moment_user_gifts.num) is BIGINT, the route takes up to 9e15 of them and refuses one more before anything is charged, and
 * the card, the counters and the coins of the moment carry the number back whole. The gifts' paid send is stood in for by a call that runs the
 * moment's own record closure, as the real send does inside its transaction.
 */
class MomentGiftNumberHoldsBigNumbersTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private const HUNDRED_BILLION = 100_000_000_000;

    private const LIMIT = 9_000_000_000_000_000;

    private int $sends = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasColumn('f_moments__scores', 'gifts_n')) {
            $this->markTestSkipped('needs the MySQL schema with the ranking tables');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();
        \App\Support\FeatureCalls::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    protected function tearDown(): void
    {
        \App\Support\FeatureCalls::flush();
        parent::tearDown();
    }

    private function moment(int $userId): int
    {
        $id = (int) DB::table('moment')->insertGetId(['user_id' => $userId, 'description' => 'm', 'created_at' => now(), 'updated_at' => now()]);
        app(MomentScores::class)->recount($id);

        return $id;
    }

    /** a gift of one coin, so the coins of a send equal its number; the send records what the moment records */
    private function giftsAre(): void
    {
        \App\Support\FeatureCalls::register('feed_gifts.find', 'moments', fn () => (object) ['id' => 987654, 'type' => 1, 'price' => 1, 'name' => 'g']);
        \App\Support\FeatureCalls::register('feed_gifts.send', 'moments', function ($user, $gift, $number, $type, $receiver, $place, $placeId, $record) {
            $this->sends++;
            Schema::disableForeignKeyConstraints();
            try {
                $record('coins');
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });
    }

    private function send(int $momentId, int|string $num)
    {
        return $this->withHeaders(['Accept' => 'application/json'])->postJson("/api/moment/{$momentId}/gift", ['gift_id' => 987654, 'num' => $num]);
    }

    /** the cards of the feed, as the feed answers them */
    private function cards(): \Illuminate\Support\Collection
    {
        $res = $this->getJson('/api/moments/feed')->assertOk();

        return collect($res->json('data.items') ?? $res->json('data'));
    }

    public function test_the_number_of_gifts_is_a_signed_bigint_without_a_default(): void
    {
        $column = DB::selectOne("SELECT DATA_TYPE t, COLUMN_TYPE ct, IS_NULLABLE n, COLUMN_DEFAULT d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'moment_user_gifts' AND COLUMN_NAME = 'num'");

        $this->assertSame('bigint', strtolower($column->t));
        $this->assertStringNotContainsString('unsigned', strtolower($column->ct));
        $this->assertSame('NO', $column->n);
        $this->assertNull($column->d);
    }

    public function test_a_hundred_billion_gifts_are_saved_counted_and_read_back_by_the_route_and_the_feed(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $id = $this->moment($author->id);
        $this->giftsAre();
        Sanctum::actingAs($sender);

        $this->send($id, self::HUNDRED_BILLION)->assertOk();

        $this->assertSame(1, $this->sends);
        $this->assertSame(self::HUNDRED_BILLION, (int) DB::table('moment_user_gifts')->where('moment_id', $id)->value('num'));
        $score = DB::table('f_moments__scores')->where('moment_id', $id)->first(['gifts_n', 'gift_coins']);
        $this->assertSame(self::HUNDRED_BILLION, (int) $score->gifts_n);
        $this->assertSame(self::HUNDRED_BILLION, (int) $score->gift_coins);
        $this->assertSame(self::HUNDRED_BILLION, (int) DB::table('f_moments__gift_values')->where('moment_id', $id)->value('coins'));

        $cards = $this->cards()->pluck('gifts_count', 'id');
        $this->assertSame(self::HUNDRED_BILLION, $cards[$id]);
    }

    public function test_nine_e15_gifts_go_through_and_one_more_is_refused_before_anything_is_charged(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $id = $this->moment($author->id);
        $this->giftsAre();
        Sanctum::actingAs($sender);

        $this->send($id, self::LIMIT)->assertOk();
        $this->assertSame(1, $this->sends);
        $this->assertSame(self::LIMIT, (int) DB::table('moment_user_gifts')->where('moment_id', $id)->value('num'));
        $this->assertSame(self::LIMIT, (int) DB::table('f_moments__scores')->where('moment_id', $id)->value('gifts_n'));
        $cards = $this->cards()->pluck('gifts_count', 'id');
        $this->assertSame(self::LIMIT, $cards[$id], 'the card carries 9e15 exactly');

        foreach ([self::LIMIT + 1, '9000000000000001', '99999999999999999999999'] as $tooMany) {
            $this->send($id, $tooMany)->assertStatus(422);
        }
        $this->assertSame(1, $this->sends, 'a refused number reaches no send');
        $this->assertSame(1, DB::table('moment_user_gifts')->where('moment_id', $id)->count(), 'and no row');
        $this->assertSame(self::LIMIT, (int) DB::table('f_moments__scores')->where('moment_id', $id)->value('gifts_n'));
    }

    public function test_the_limit_is_the_one_the_record_declares(): void
    {
        $this->assertSame(self::LIMIT, MomentGiftRecord::MAX_NUMBER);
    }
}
