<?php

namespace Modules\Moment\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The gifts are the moments' optional feature: with no gifts feature the moment's detail has no gift list and no gift count, whatever gift rows an earlier install left
 * behind, and the moment reads nothing from its gift table; with the gifts feature the list and the count are there as always.
 */
class MomentDetailWithoutGiftsTest extends TestCase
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

    protected function tearDown(): void
    {
        FeatureCalls::flush(); // the gifts call a test registers is gone with it: the next test boots its own
        parent::tearDown();
    }

    /** @return array{0: int, 1: int} the moment and the id of the user who sent gifts on it (rows left in the gift table) */
    private function scene(): array
    {
        $me = $this->appUser();
        $friend = $this->appUser();
        $id = (int) DB::table('moment')->insertGetId(['user_id' => $me->id, 'description' => 'QA-NO-GIFTS', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('moment_user_gifts')->insert(['moment_id' => $id, 'user_id' => $friend->id, 'gift_id' => 1, 'num' => 3, 'created_at' => now(), 'updated_at' => now()]);
        app(\Modules\Moment\Services\MomentScores::class)->recount($id); // rows written by hand: the stored counters are counted from them
        Sanctum::actingAs($me);

        return [$id, $friend->id];
    }

    public function test_without_the_gifts_the_detail_has_no_gift_list_no_count_and_reads_no_gift_row(): void
    {
        FeatureCalls::flush();
        [$id] = $this->scene();

        $this->getJson("/api/moments/users/{$id}/gifts")->assertOk()->assertJsonPath('data', []);

        DB::enableQueryLog();
        $res = $this->getJson('/api/moments/feed')->assertOk();
        $card = collect($res->json('data.items') ?? $res->json('data'))->firstWhere('id', $id);
        $this->assertNotNull($card);
        $this->assertSame(0, $card['gifts_count']);
        $this->assertSame([], array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'moment_user_gifts'))), 'the moment reads no gift row without the gifts');
    }

    public function test_with_the_gifts_the_list_and_the_count_are_there(): void
    {
        FeatureCalls::flush();
        FeatureCalls::register('feed_gifts.find', 'moment', fn () => null);
        [$id, $friend] = $this->scene();

        $gifts = $this->getJson("/api/moments/users/{$id}/gifts")->assertOk()->json('data');
        $this->assertSame([$friend], array_column($gifts, 'id'));
        $feed = $this->getJson('/api/moments/feed')->assertOk();
        $this->assertSame(3, collect($feed->json('data.items') ?? $feed->json('data'))->firstWhere('id', $id)['gifts_count']);
    }

    public function test_the_profile_lists_of_the_repository_load_the_gift_sums_only_with_the_gifts(): void
    {
        $repo = app(\Modules\Moment\Http\Repositories\MomentRepository::class);
        foreach ([false, true] as $withGifts) {
            FeatureCalls::flush();
            if ($withGifts) {
                FeatureCalls::register('feed_gifts.find', 'moment', fn () => null);
            }
            [$id] = $this->scene();
            $me = (int) DB::table('moment')->where('id', $id)->value('user_id');
            DB::table('moment_user_likes')->insert(['moment_id' => $id, 'user_id' => $me, 'created_at' => now(), 'updated_at' => now()]);

            $own = $repo->getUserMoments($me, 1)->getCollection()->firstWhere('id', $id);
            $liked = $repo->getLikedMoments($me, 2)->getCollection()->first()?->moment;
            $this->assertNotNull($own);
            $this->assertNotNull($liked);
            $this->assertSame($withGifts, array_key_exists('gifts_n', $own->getAttributes()), 'getUserMoments, gifts ' . ($withGifts ? 'with' : 'without'));
            $this->assertSame($withGifts, array_key_exists('gifts_n', $liked->getAttributes()), 'getLikedMoments, gifts ' . ($withGifts ? 'with' : 'without'));
        }
    }
}
