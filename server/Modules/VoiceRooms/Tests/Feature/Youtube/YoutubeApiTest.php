<?php

namespace Modules\VoiceRooms\Tests\Feature\Youtube;

use App\Models\User;
use Modules\RoomCinema\Services\Youtube\YoutubeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Server-side YouTube proxy (api/youtube/*): cache behaviour, quota fallback,
 * URL resolving, and — critically — that the API key never leaks to the app
 * through app-check or enter-room anymore. All Google HTTP is faked.
 */
class YoutubeApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the meow_qa_test MySQL database');
        }
        foreach (['users', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function actingUser(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        return $user;
    }

    private function setApiKey(string $value = 'TEST_YT_KEY'): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'youtube_api_key'], ['value' => $value]);
        Cache::forget('youtube_api_key');
    }

    private function fakeSearchOk(): void
    {
        Http::fake([
            'www.googleapis.com/youtube/v3/search*' => Http::response([
                'items' => [
                    [
                        'id' => ['videoId' => 'dQw4w9WgXcQ'],
                        'snippet' => [
                            'title' => 'Video One &amp; More',
                            'channelTitle' => 'Chan 1',
                            'publishedAt' => '2020-01-01T00:00:00Z',
                            'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/1.jpg']],
                        ],
                    ],
                    [
                        'id' => ['videoId' => 'abcdefghijk'],
                        'snippet' => [
                            'title' => 'Video Two',
                            'channelTitle' => 'Chan 2',
                            'publishedAt' => '2021-01-01T00:00:00Z',
                            'thumbnails' => ['medium' => ['url' => 'https://i.ytimg.com/2.jpg']],
                        ],
                    ],
                ],
            ]),
            'www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    ['id' => 'dQw4w9WgXcQ', 'contentDetails' => ['duration' => 'PT3M33S']],
                    ['id' => 'abcdefghijk', 'contentDetails' => ['duration' => 'PT1H2M3S']],
                ],
            ]),
        ]);
    }

    // ── search ──────────────────────────────────────────────────────────────

    public function test_search_returns_contract_shape_and_batched_durations(): void
    {
        $this->actingUser();
        $this->setApiKey();
        $this->fakeSearchOk();

        $res = $this->getJson('api/youtube/search?q=Test&region=EG');

        $res->assertStatus(200)
            ->assertJsonPath('status', 1)
            ->assertJsonPath('data.from_cache', false)
            ->assertJsonPath('data.results.0.video_id', 'dQw4w9WgXcQ')
            ->assertJsonPath('data.results.0.title', 'Video One & More')
            ->assertJsonPath('data.results.0.channel_title', 'Chan 1')
            ->assertJsonPath('data.results.0.thumbnail', 'https://i.ytimg.com/1.jpg')
            ->assertJsonPath('data.results.0.duration_seconds', 213)
            ->assertJsonPath('data.results.0.published_at', '2020-01-01T00:00:00Z')
            ->assertJsonPath('data.results.1.duration_seconds', 3723);

        // Exactly one search.list + ONE batched videos.list (durations).
        Http::assertSentCount(2);
    }

    public function test_search_second_call_hits_cache_and_no_google(): void
    {
        $this->actingUser();
        $this->setApiKey();
        $this->fakeSearchOk();

        $this->getJson('api/youtube/search?q=Test&region=EG')->assertJsonPath('status', 1);
        $second = $this->getJson('api/youtube/search?q=Test&region=EG');

        $second->assertJsonPath('status', 1)->assertJsonPath('data.from_cache', true);
        Http::assertSentCount(2); // no extra calls for the cached repeat
    }

    public function test_search_cache_key_is_normalized_case_and_whitespace(): void
    {
        $this->actingUser();
        $this->setApiKey();
        $this->fakeSearchOk();

        $this->getJson('api/youtube/search?q=Test&region=eg');
        $this->getJson('api/youtube/search?q=' . urlencode('  TEST ') . '&region=EG');

        Http::assertSentCount(2); // normalized to the same cache entry
    }

    public function test_search_quota_exhausted_returns_typed_response(): void
    {
        $this->actingUser();
        $this->setApiKey();
        Http::fake([
            'www.googleapis.com/youtube/v3/search*' => Http::response([
                'error' => ['errors' => [['reason' => 'quotaExceeded']]],
            ], 403),
        ]);

        $res = $this->getJson('api/youtube/search?q=NoQuota');

        $res->assertStatus(200)
            ->assertJsonPath('status', 0)
            ->assertJsonPath('quota_exhausted', true)
            ->assertJsonPath('data.results', []);
    }

    public function test_search_quota_exhausted_serves_stale_copy_when_available(): void
    {
        $this->actingUser();
        $this->setApiKey();
        // First search.list succeeds, the second hits the quota wall.
        // (One fake with a sequence: re-faking the same pattern later would NOT
        // override — Laravel keeps the first matching stub.)
        Http::fake([
            'www.googleapis.com/youtube/v3/search*' => Http::sequence()
                ->push([
                    'items' => [[
                        'id' => ['videoId' => 'dQw4w9WgXcQ'],
                        'snippet' => [
                            'title' => 'Stale Hit', 'channelTitle' => 'Chan',
                            'publishedAt' => '2020-01-01T00:00:00Z',
                            'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/1.jpg']],
                        ],
                    ]],
                ])
                ->push(['error' => ['errors' => [['reason' => 'quotaExceeded']]]], 403),
            'www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [['id' => 'dQw4w9WgXcQ', 'contentDetails' => ['duration' => 'PT1M']]],
            ]),
        ]);

        $this->getJson('api/youtube/search?q=Stale&region=EG')->assertJsonPath('status', 1);

        // Fresh cache expired, stale copy retained.
        Cache::forget('youtube:search:' . md5('stale|EG'));

        $res = $this->getJson('api/youtube/search?q=Stale&region=EG');

        $res->assertJsonPath('status', 0)
            ->assertJsonPath('quota_exhausted', true)
            ->assertJsonPath('data.from_cache', true)
            ->assertJsonPath('data.results.0.video_id', 'dQw4w9WgXcQ');
    }

    public function test_search_with_blank_admin_key_returns_clean_error_not_500(): void
    {
        $this->actingUser();
        $this->setApiKey('');

        $res = $this->getJson('api/youtube/search?q=Whatever');

        $res->assertStatus(200)
            ->assertJsonPath('status', 0)
            ->assertJsonPath('error', 'not_configured');
        Http::assertNothingSent();
    }

    public function test_search_without_query_is_rejected_cleanly(): void
    {
        $this->actingUser();
        $this->setApiKey();

        $this->getJson('api/youtube/search')
            ->assertStatus(200)
            ->assertJsonPath('status', 0)
            ->assertJsonPath('error', 'missing_query');
        Http::assertNothingSent();
    }

    public function test_search_requires_auth(): void
    {
        $this->getJson('api/youtube/search?q=x')->assertStatus(401);
    }

    public function test_real_search_calls_bump_daily_quota_counter_but_cache_hits_do_not(): void
    {
        $this->actingUser();
        $this->setApiKey();
        $this->fakeSearchOk();

        $key = YoutubeService::quotaCounterKey();
        $this->assertNull(Cache::get($key));

        $this->getJson('api/youtube/search?q=CounterTest');
        $this->assertEquals(1, Cache::get($key));

        $this->getJson('api/youtube/search?q=CounterTest'); // cache hit
        $this->assertEquals(1, Cache::get($key));
    }

    // ── resolve ─────────────────────────────────────────────────────────────

    public function test_extract_video_id_handles_all_link_shapes(): void
    {
        $id = 'dQw4w9WgXcQ';
        $cases = [
            "https://www.youtube.com/watch?v={$id}",
            "https://www.youtube.com/watch?feature=shared&v={$id}",
            "https://youtu.be/{$id}",
            "https://youtu.be/{$id}?t=42",
            "https://www.youtube.com/shorts/{$id}",
            "https://www.youtube.com/live/{$id}?feature=shared",
            "https://www.youtube.com/embed/{$id}",
            "https://m.youtube.com/watch?v={$id}#fragment",
            $id,
        ];
        foreach ($cases as $url) {
            $this->assertSame($id, YoutubeService::extractVideoId($url), "failed for: {$url}");
        }

        $this->assertNull(YoutubeService::extractVideoId('https://example.com/watch?v=short'));
        $this->assertNull(YoutubeService::extractVideoId('not a url'));
        $this->assertNull(YoutubeService::extractVideoId(''));
    }

    public function test_resolve_returns_metadata_for_embeddable_video(): void
    {
        $this->actingUser();
        $this->setApiKey();
        Http::fake([
            'www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [[
                    'id' => 'dQw4w9WgXcQ',
                    'snippet' => [
                        'title' => 'Resolved',
                        'channelTitle' => 'Chan',
                        'publishedAt' => '2020-05-05T00:00:00Z',
                        'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/r.jpg']],
                    ],
                    'contentDetails' => ['duration' => 'PT2M'],
                    'status' => ['embeddable' => true],
                ]],
            ]),
        ]);

        $res = $this->getJson('api/youtube/resolve?url=' . urlencode('https://youtu.be/dQw4w9WgXcQ'));

        $res->assertStatus(200)
            ->assertJsonPath('status', 1)
            ->assertJsonPath('data.video_id', 'dQw4w9WgXcQ')
            ->assertJsonPath('data.title', 'Resolved')
            ->assertJsonPath('data.duration_seconds', 120)
            ->assertJsonPath('data.embeddable', true);

        // Second resolve of the same id: cached, no new Google call.
        $this->getJson('api/youtube/resolve?url=' . urlencode('https://www.youtube.com/watch?v=dQw4w9WgXcQ'))
            ->assertJsonPath('status', 1);
        Http::assertSentCount(1);
    }

    public function test_resolve_non_embeddable_video_returns_typed_error(): void
    {
        $this->actingUser();
        $this->setApiKey();
        Http::fake([
            'www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [[
                    'id' => 'abcdefghijk',
                    'snippet' => ['title' => 'NoEmbed', 'channelTitle' => 'c', 'thumbnails' => []],
                    'contentDetails' => ['duration' => 'PT1M'],
                    'status' => ['embeddable' => false],
                ]],
            ]),
        ]);

        $this->getJson('api/youtube/resolve?url=' . urlencode('https://youtu.be/abcdefghijk'))
            ->assertStatus(200)
            ->assertJsonPath('status', 0)
            ->assertJsonPath('error', 'not_embeddable');
    }

    public function test_resolve_invalid_url_and_missing_video(): void
    {
        $this->actingUser();
        $this->setApiKey();
        Http::fake([
            'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => []]),
        ]);

        $this->getJson('api/youtube/resolve?url=' . urlencode('https://example.com/nope'))
            ->assertJsonPath('status', 0)
            ->assertJsonPath('error', 'invalid_url');

        $this->getJson('api/youtube/resolve?url=' . urlencode('https://youtu.be/zzzzzzzzzzz'))
            ->assertJsonPath('status', 0)
            ->assertJsonPath('error', 'not_found');
    }

    // ── trending ────────────────────────────────────────────────────────────

    public function test_trending_cached_per_region(): void
    {
        $this->actingUser();
        $this->setApiKey();
        Http::fake([
            'www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [[
                    'id' => 'trendvideo1',
                    'snippet' => [
                        'title' => 'Trend',
                        'channelTitle' => 'TChan',
                        'publishedAt' => '2026-01-01T00:00:00Z',
                        'thumbnails' => ['default' => ['url' => 'https://i.ytimg.com/t.jpg']],
                    ],
                    'contentDetails' => ['duration' => 'PT10M'],
                ]],
            ]),
        ]);

        $this->getJson('api/youtube/trending?region=EG')
            ->assertJsonPath('status', 1)
            ->assertJsonPath('data.results.0.video_id', 'trendvideo1')
            ->assertJsonPath('data.from_cache', false);

        $this->getJson('api/youtube/trending?region=EG')->assertJsonPath('data.from_cache', true);
        Http::assertSentCount(1);

        // Different region = its own cache entry = a second real call.
        $this->getJson('api/youtube/trending?region=SA')->assertJsonPath('data.from_cache', false);
        Http::assertSentCount(2);
    }

    // ── key leak guards ─────────────────────────────────────────────────────

    public function test_app_check_response_never_contains_the_api_key(): void
    {
        $this->setApiKey('SUPER_SECRET_YT_KEY');
        // app-check reads the all_settings aggregate — rebuild it after the write.
        Cache::forget('all_settings');

        $res = $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 1]);

        $res->assertStatus(200);
        $this->assertArrayNotHasKey('youtube_api_key', $res->json());
        $this->assertStringNotContainsString('SUPER_SECRET_YT_KEY', $res->getContent());
        // The feature flag the app actually needs is still there.
        $this->assertArrayHasKey('youtube_status', $res->json());
    }

    public function test_enter_room_collection_no_longer_ships_youtube_key(): void
    {
        if (!Schema::hasTable('rooms') || !Schema::hasTable('configs')) {
            $this->markTestSkipped('rooms/configs table missing');
        }

        DB::table('configs')->updateOrInsert(['name' => 'youtube_key'], ['value' => 'LEGACY_LEAKED_KEY']);
        Cache::forget('enter_youtube_key');

        $owner = User::factory()->create();
        $roomId = DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 1, 'type' => 'audio', 'muted_users' => '',
            'numid' => rand(1000000, 9000000), 'room_name' => 'QA Room', 'room_status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $room = \Modules\VoiceRooms\Entities\Room::withoutProfileAppends()->find($roomId);

        $payload = (new \Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection($room))->toArray(request());

        $this->assertArrayNotHasKey('youtube_key', $payload);
        $this->assertStringNotContainsString('LEGACY_LEAKED_KEY', json_encode($payload));
    }
}