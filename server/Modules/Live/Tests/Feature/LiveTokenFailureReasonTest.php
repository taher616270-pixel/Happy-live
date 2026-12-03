<?php

namespace Modules\Live\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Models\LiveStream;
use Modules\Live\Services\LiveStreamSettings;
use Tests\TestCase;

/**
 * When the engine will not give a token, the log says what it answered (status and code): a refusal such as room_type_disabled
 * must not read like an outage.
 */
final class LiveTokenFailureReasonTest extends TestCase
{
    use DatabaseTransactions;

    private const LIVE_URL = 'https://engine.live-reason.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        AppFeature::query()->updateOrCreate(['slug' => 'live'], ['status' => 1, 'name' => 'live']);
        Cache::forget('app_feature_status_live');
        LiveStreamSettings::set('base_url', self::LIVE_URL);
        LiveStreamSettings::set('app_id', 'live-app');
        LiveStreamSettings::set('server_secret', 'live-secret');
        Http::preventStrayRequests();
    }

    private function mint()
    {
        $stream = LiveStream::query()->create(['owner_id' => User::factory()->create()->id, 'title' => 'QA', 'status' => 1, 'is_live' => true, 'is_broadcasting' => true]);
        Sanctum::actingAs(User::factory()->create());

        return $this->postJson("/api/live/streams/{$stream->id}/token", [], ['X-Device-Token' => 'device-' . str_repeat('a', 20)]);
    }

    public function test_a_403_room_type_disabled_is_logged_with_its_status_and_code(): void
    {
        Http::fake([self::LIVE_URL . '/token' => Http::response(['code' => 'room_type_disabled', 'message' => 'off'], 403)]);
        Log::spy();

        $this->mint()->assertStatus(500);

        Log::shouldHaveReceived('error')->withArgs(fn ($m, $c = []) => $m === 'Live token not minted' && ($c['status'] ?? null) === 403 && ($c['code'] ?? null) === 'room_type_disabled' && ($c['reason'] ?? null) === 'http_error')->once();
    }

    public function test_a_503_with_no_code_is_logged_with_the_status_and_no_code(): void
    {
        Http::fake([self::LIVE_URL . '/token' => Http::response('busy', 503)]);
        Log::spy();

        $this->mint()->assertStatus(500);

        Log::shouldHaveReceived('error')->withArgs(fn ($m, $c = []) => $m === 'Live token not minted' && ($c['status'] ?? null) === 503 && array_key_exists('code', $c) && $c['code'] === null)->once();
    }

    public function test_a_code_longer_than_64_characters_is_logged_cut_to_its_first_64(): void
    {
        // multibyte on purpose: the cut is by characters (mb_substr), a byte cut would leave 32 of them
        $code = str_repeat('ب', 64) . str_repeat('ت', 36);
        Http::fake([self::LIVE_URL . '/token' => Http::response(['code' => $code, 'message' => 'x'], 403)]);
        Log::spy();

        $this->mint()->assertStatus(500);

        Log::shouldHaveReceived('error')->withArgs(fn ($m, $c = []) => $m === 'Live token not minted' && ($c['code'] ?? null) === str_repeat('ب', 64))->once();
    }

    public function test_a_code_of_exactly_64_characters_is_logged_whole(): void
    {
        $code = 'c' . str_repeat('d', 63);
        Http::fake([self::LIVE_URL . '/token' => Http::response(['code' => $code, 'message' => 'x'], 403)]);
        Log::spy();

        $this->mint()->assertStatus(500);

        Log::shouldHaveReceived('error')->withArgs(fn ($m, $c = []) => $m === 'Live token not minted' && ($c['code'] ?? null) === $code)->once();
    }

    public function test_a_minted_token_logs_nothing_of_the_kind(): void
    {
        Http::fake([self::LIVE_URL . '/token' => Http::response(['token' => 'tk'], 200)]);
        Log::spy();

        $this->mint()->assertOk();

        Log::shouldNotHaveReceived('error');
    }
}
