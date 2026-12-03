<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * The slices of the live list the home reads: the streams of the people the reader follows, the most watched, and a country's. A page is 15 unless
 * the caller asks for more (never above 30), and what a page costs does not grow with its rows.
 */
final class LiveSlicesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        AppFeature::query()->updateOrCreate(['slug' => 'live'], ['status' => 1, 'name' => 'live']);
        Cache::forget('app_feature_status_live');
    }

    private function stream(User $owner, array $extra = []): LiveStream
    {
        return LiveStream::query()->create(array_merge([
            'owner_id' => $owner->id, 'title' => 'QA ' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => true,
        ], $extra));
    }

    private function ids(string $uri): array
    {
        return array_column($this->getJson($uri)->assertOk()->json('data'), 'stream_id');
    }

    public function test_trend_orders_by_viewers_while_the_default_keeps_the_pin_first(): void
    {
        $pinned = $this->stream(User::factory()->create(), ['pin' => true, 'live_viewers_total' => 1]);
        $watched = $this->stream(User::factory()->create(), ['live_viewers_total' => 50]);
        $quiet = $this->stream(User::factory()->create(), ['live_viewers_total' => 3]);
        Sanctum::actingAs(User::factory()->create());

        $trend = array_values(array_intersect($this->ids('/api/live/streams?sort=trend'), [$pinned->id, $watched->id, $quiet->id]));
        $this->assertSame([$watched->id, $quiet->id, $pinned->id], $trend);
        $home = array_values(array_intersect($this->ids('/api/live/streams'), [$pinned->id, $watched->id, $quiet->id]));
        $this->assertSame($pinned->id, $home[0], 'without sort the pinned stream stays first');
    }

    public function test_the_country_slice_holds_only_the_streams_of_hosts_of_that_country(): void
    {
        $inside = $this->stream(User::factory()->create(['country_id' => 818]));
        $outside = $this->stream(User::factory()->create(['country_id' => 682]));
        Sanctum::actingAs(User::factory()->create());

        $r = $this->getJson('/api/live/streams?country_id=818')->assertOk();
        $ids = array_column($r->json('data'), 'stream_id');
        $this->assertContains($inside->id, $ids);
        $this->assertNotContains($outside->id, $ids);
        $this->assertSame(818, collect($r->json('data'))->firstWhere('stream_id', $inside->id)['owner_country_id']);
    }

    private function follow(User $reader, User ...$hosts): void
    {
        foreach ($hosts as $h) {
            DB::table('follows')->insert(['user_id' => $reader->id, 'followed_user_id' => $h->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_followed_lists_the_streams_of_the_hosts_the_reader_follows_through_the_real_profile_graph(): void
    {
        $followed = User::factory()->create();
        $stranger = User::factory()->create();
        $a = $this->stream($followed);
        $b = $this->stream($stranger);
        $reader = User::factory()->create();
        $this->follow($reader, $followed);
        Sanctum::actingAs($reader);

        $ids = $this->ids('/api/live/streams/followed');
        $this->assertContains($a->id, $ids);
        $this->assertNotContains($b->id, $ids);
    }

    public function test_a_reader_who_follows_nobody_gets_nothing_and_a_missing_answer_is_empty_never_the_friends(): void
    {
        $this->stream(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());
        $this->assertSame([], $this->ids('/api/live/streams/followed'));

        FeatureCalls::register('social.followed_of', 'profile', fn (int $id): array => []);
        $this->assertSame([], $this->ids('/api/live/streams/followed'));
    }

    public function test_per_page_is_15_by_default_30_at_most(): void
    {
        $owners = User::factory()->count(32)->create();
        foreach ($owners as $o) {
            $this->stream($o, ['live_viewers_total' => 1]);
        }
        Sanctum::actingAs(User::factory()->create());

        $total = LiveStream::query()->where('is_live', true)->where('is_broadcasting', true)->where('status', 1)->count();
        $this->assertCount(min(15, $total), $this->ids('/api/live/streams'));
        $this->assertCount(30, $this->ids('/api/live/streams?per_page=30'));
        $this->assertCount(30, $this->ids('/api/live/streams?per_page=500'), 'above 30 is cut to 30');
    }

    public function test_a_page_of_30_costs_the_same_queries_as_a_page_of_3_on_every_slice(): void
    {
        $country = User::factory()->count(30)->create(['country_id' => 818]);
        foreach ($country as $o) {
            $this->stream($o, ['live_viewers_total' => 2]);
        }
        $reader = User::factory()->create();
        $this->follow($reader, ...$country->all());
        Sanctum::actingAs($reader);

        foreach (['/api/live/streams?country_id=818', '/api/live/streams?sort=trend', '/api/live/streams/followed'] as $uri) {
            $count = function (int $per) use ($uri): array {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $n = count($this->getJson($uri . (str_contains($uri, '?') ? '&' : '?') . 'per_page=' . $per)->assertOk()->json('data'));
                $log = array_filter(DB::getQueryLog(), fn ($q) => ! preg_match('/(translation_versions|settings)/i', $q['query']));
                DB::disableQueryLog();

                return [count($log), $n];
            };
            $count(3); // the first request of a run pays the middleware's one-time reads (the ip row, the schema): it is not counted
            [$small, $nSmall] = $count(3);
            [$big, $nBig] = $count(30);
            $this->assertSame(3, $nSmall);
            $this->assertSame(30, $nBig);
            $this->assertSame($small, $big, "$uri: 30 rows cost what 3 rows cost");
        }
    }
}
