<?php

namespace Modules\Live\Tests\Feature\Regression;

use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Http\Controllers\Api\LiveTapsController;
use Modules\Live\Models\LiveStream;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Barrier #2 of the 09-22 adversarial review: the entry of a broadcast reads its tap counter from Redis, and a Redis blip must degrade that counter to 0
 * (as every other Redis-backed field of the entry does) instead of turning every entry into a 500. The broadcast has its own entry since it left the
 * rooms (`POST live/streams/{id}/enter`, the counter is `taps_total`); the rooms' entry takes audio rooms only. Exercised through the real endpoint.
 */
class EnterRoomOwnerFieldsAndRedisResilienceTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }

        Queue::fake();
        AppFeature::query()->updateOrCreate(['slug' => 'live'], ['status' => 1, 'name' => 'live']);
        Cache::forget('app_feature_status_live');
    }

    private function streamOwnedBy(User $owner): int
    {
        return (int) LiveStream::query()->create([
            'owner_id' => $owner->id, 'title' => 'qa-' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => true,
        ])->id;
    }

    private function enterStream(User $viewer, int $streamId)
    {
        Sanctum::actingAs($viewer);

        return $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class])
            ->postJson("/api/live/streams/{$streamId}/enter");
    }

    public function test_entering_a_stream_reads_the_taps_counter_from_redis(): void
    {
        $streamId = $this->streamOwnedBy($this->appUser());

        Redis::shouldReceive('get')->with(LiveTapsController::totalKey($streamId))->andReturn('42');

        $response = $this->enterStream($this->appUser(), $streamId);

        $response->assertOk();
        $this->assertSame(42, $response->json('data.taps_total'));
    }

    public function test_a_redis_failure_degrades_the_taps_counter_to_zero_instead_of_a_500(): void
    {
        $streamId = $this->streamOwnedBy($this->appUser());

        Redis::shouldReceive('get')->with(LiveTapsController::totalKey($streamId))->andThrow(new \RuntimeException('taps redis unavailable'));

        $response = $this->enterStream($this->appUser(), $streamId);

        $response->assertOk();
        $this->assertSame(0, $response->json('data.taps_total'));
    }
}
