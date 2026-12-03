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
 * Who may send a gift on a moment and who may share it. The moment's own gift route and the general send both ask MomentGiftRecord::receiver, so neither
 * is a way round the other (the author on his own moment, a block between the two), and neither lifts the ranking points of a gift that was refused.
 * The gifts' paid send is stood in for by a call that runs the moment's own record closure, as the real send does inside its transaction.
 */
class MomentGiftAndShareGuardsTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private int $sends = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('f_moments__scores')) {
            $this->markTestSkipped('needs the MySQL schema with the ranking tables');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();
        \App\Support\SearchFilters::flush();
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
        \App\Support\SearchFilters::flush();
        \App\Support\FeatureCalls::flush();
        parent::tearDown();
    }

    private function moment(int $userId): int
    {
        $id = (int) DB::table('moment')->insertGetId(['user_id' => $userId, 'description' => 'm', 'created_at' => now(), 'updated_at' => now()]);
        app(MomentScores::class)->recount($id);

        return $id;
    }

    /** the gifts are there: a gift of 500 coins, and a send that runs the moment's record with the source the test names */
    private function giftsAre(string $source = 'coins'): void
    {
        \App\Support\FeatureCalls::register('feed_gifts.find', 'moments', fn () => (object) ['id' => 987654, 'type' => 1, 'price' => 500, 'name' => 'g']);
        \App\Support\FeatureCalls::register('feed_gifts.send', 'moments', function ($user, $gift, $number, $type, $receiver, $place, $placeId, $record) use ($source) {
            $this->sends++;
            Schema::disableForeignKeyConstraints();
            try {
                $record($source);
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });
    }

    private function gift(int $momentId, int $num = 2)
    {
        return $this->withHeaders(['Accept' => 'application/json'])->postJson("/api/moment/{$momentId}/gift", ['gift_id' => 987654, 'num' => $num]);
    }

    private function points(int $id): float
    {
        return (float) DB::table('f_moments__scores')->where('moment_id', $id)->value('points');
    }

    public function test_the_author_cannot_send_a_gift_on_his_own_moment_and_no_points_are_lifted(): void
    {
        $author = $this->appUser();
        $id = $this->moment($author->id);
        $this->giftsAre();
        Sanctum::actingAs($author);

        $this->gift($id)->assertStatus(422);

        $this->assertSame(0, $this->sends, 'the paid send was never reached');
        $this->assertSame(0, DB::table('f_moments__gift_values')->where('moment_id', $id)->count());
        $this->assertEqualsWithDelta(0.0, $this->points($id), 1e-9);
    }

    public function test_a_count_that_is_not_a_whole_number_of_one_or_more_is_refused_before_any_send(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $id = $this->moment($author->id);
        $this->giftsAre();
        Sanctum::actingAs($sender);

        foreach ([[1], ['1'], [[1, 2]], 1.5, 'abc', -3, '-3', '2x'] as $bad) {
            $this->withHeaders(['Accept' => 'application/json'])->postJson("/api/moment/{$id}/gift", ['gift_id' => 987654, 'num' => $bad])
                ->assertStatus(422);
        }

        $this->assertSame(0, $this->sends, 'the paid send was never reached');
        $this->assertSame(0, DB::table('f_moments__gift_values')->where('moment_id', $id)->count());
        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $id)->count());

        // the same route with a good count (a number or its text) still sends
        $this->gift($id, 2)->assertOk();
        $this->withHeaders(['Accept' => 'application/json'])->postJson("/api/moment/{$id}/gift", ['gift_id' => 987654, 'num' => '3'])->assertOk();
        $this->assertSame(2, $this->sends);
    }

    public function test_a_block_between_the_sender_and_the_author_refuses_the_gift_either_way(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $id = $this->moment($author->id);
        $this->giftsAre();
        \App\Support\SearchFilters::register('test', fn (int $user) => $user === $sender->id ? [$author->id] : []);
        Sanctum::actingAs($sender);

        $this->gift($id)->assertStatus(404);

        $this->assertSame(0, $this->sends);
        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $id)->count());
        $this->assertEqualsWithDelta(0.0, $this->points($id), 1e-9);
    }

    public function test_the_general_sends_check_and_the_private_routes_are_the_same_check(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $id = $this->moment($author->id);

        $this->assertNull(MomentGiftRecord::receiver($author, $id, $author->id), 'his own moment');
        $this->assertNull(MomentGiftRecord::receiver($sender, $id, $sender->id), 'not the author');
        $this->assertNull(MomentGiftRecord::receiver($sender, $id + 999999, $author->id), 'gone');
        $this->assertSame($author->id, MomentGiftRecord::receiver($sender, $id, $author->id)?->id);
        $this->assertSame($author->id, MomentGiftRecord::receiver($sender, $id)?->id, 'the private route has no toUid: the author');
        \App\Support\SearchFilters::register('test', fn (int $user) => [$author->id]);
        $this->assertNull(MomentGiftRecord::receiver($sender, $id, $author->id), 'blocked');
    }

    public function test_a_gift_paid_in_coins_counts_its_price_and_a_gift_from_the_bag_counts_no_coins(): void
    {
        $author = $this->appUser();
        $sender = $this->appUser();
        $paid = $this->moment($author->id);
        $bag = $this->moment($author->id);
        Sanctum::actingAs($sender);

        $this->giftsAre('coins');
        $this->gift($paid, 2)->assertOk();
        $this->assertSame(1000, (int) DB::table('f_moments__gift_values')->where('moment_id', $paid)->sum('coins'), '500 x 2');
        $this->assertEqualsWithDelta(\Modules\Moment\Services\MomentFeedRanking::giftPoints(1000), $this->points($paid), 1e-9);

        \App\Support\FeatureCalls::flush();
        $this->giftsAre('gift');
        $this->gift($bag, 2)->assertOk();
        $this->assertSame(1, DB::table('moment_user_gifts')->where('moment_id', $bag)->count(), 'the row under the post is there');
        $this->assertSame(0, (int) DB::table('f_moments__gift_values')->where('moment_id', $bag)->sum('coins'));
        $this->assertEqualsWithDelta(0.0, $this->points($bag), 1e-9, 'a bag gift spent no coins: no points');
    }

    private function share(int|string $id)
    {
        return $this->withHeaders(['Accept' => 'application/json'])->postJson("/api/moment/{$id}/share");
    }

    public function test_a_share_of_a_moment_that_is_gone_is_404_not_200(): void
    {
        Sanctum::actingAs($this->appUser());

        $this->share(999999999)->assertStatus(404);
    }

    public function test_a_share_by_a_person_in_a_block_with_the_author_is_refused_and_counts_nothing(): void
    {
        $author = $this->appUser();
        $sharer = $this->appUser();
        $id = $this->moment($author->id);
        \App\Support\SearchFilters::register('test', fn (int $user) => $user === $sharer->id ? [$author->id] : []);
        Sanctum::actingAs($sharer);

        $this->share($id)->assertStatus(404);

        $this->assertSame(0, DB::table('f_moments__shares')->where('moment_id', $id)->count());
        $this->assertEqualsWithDelta(0.0, $this->points($id), 1e-9);
    }

    public function test_a_share_has_a_throttle_of_its_own(): void
    {
        $route = collect(app('router')->getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'api/moment/{id}/share');

        $this->assertNotNull($route);
        $this->assertContains('throttle:30,1', $route->gatherMiddleware());
    }

    public function test_a_normal_share_still_counts_once_and_the_authors_own_is_not_an_error(): void
    {
        $author = $this->appUser();
        $other = $this->appUser();
        $id = $this->moment($author->id);

        Sanctum::actingAs($other);
        $this->share($id)->assertOk();
        $this->share($id)->assertOk();
        Sanctum::actingAs($author);
        $this->share($id)->assertOk();

        $this->assertSame(1, DB::table('f_moments__shares')->where('moment_id', $id)->count());
    }
}
