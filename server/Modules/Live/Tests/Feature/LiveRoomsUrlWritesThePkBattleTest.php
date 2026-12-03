<?php

namespace Modules\Live\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\LivePk\Entities\PkBattle;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * The engine sends all of a project's events to ONE url, and on a server with voice rooms that url is `/api/utd-stream-webhook`; nobody sends
 * to the broadcast's own `/api/live-utd-stream-webhook`. A PK that starts and ends on the rooms' url must still be written and closed in
 * `pk_battles`, with the real listeners (none is removed or faked), and the same event arriving on both urls writes one row.
 */
class LiveRoomsUrlWritesThePkBattleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['VoiceRooms', 'LivePk'] as $module) {
            if (! (Module::has($module) && Module::isEnabled($module))) {
                $this->markTestSkipped("needs the {$module} feature installed");
            }
        }
        $this->withoutMiddleware([
            \Modules\Live\Http\Middleware\VerifyLiveStreamWebhook::class,
            \Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook::class,
        ]);
        \App\Models\AppFeature::query()->where('slug', 'pk_live')->update(['status' => 1]);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_pk_live');
    }

    private function started(string $id): array
    {
        return ['event' => 'pk_started', 'battle' => [
            'battle_id' => $id, 'status' => 'active', 'room_a' => '1000001', 'host_a' => '46', 'room_b' => '1000002', 'host_b' => '48',
            'score_a' => 0, 'score_b' => 0, 'duration_seconds' => 300,
            'started_at' => '2026-12-01T10:00:00.000Z', 'ends_at' => '2026-12-01T10:05:00.000Z',
        ]];
    }

    private function ended(string $id): array
    {
        return ['event' => 'pk_ended', 'battle' => [
            'battle_id' => $id, 'status' => 'ended', 'room_a' => '1000001', 'host_a' => '46', 'room_b' => '1000002', 'host_b' => '48',
            'score_a' => 5, 'score_b' => 2, 'winner' => 'a', 'end_reason' => 'timeout', 'duration_seconds' => 300,
            'started_at' => '2026-12-01T10:00:00.000Z', 'ended_at' => '2026-12-01T10:05:00.000Z',
        ]];
    }

    public function test_pk_started_then_pk_ended_on_the_rooms_url_write_and_close_the_battle_row(): void
    {
        $id = 'rooms-url-' . uniqid();

        $this->postJson('/api/utd-stream-webhook', $this->started($id))->assertOk();
        $this->assertDatabaseHas('pk_battles', ['battle_id' => $id, 'status' => 'active']);

        $this->postJson('/api/utd-stream-webhook', $this->ended($id))->assertOk();
        $this->assertDatabaseHas('pk_battles', ['battle_id' => $id, 'status' => 'ended']);
    }

    public function test_the_same_pk_event_on_both_urls_leaves_one_row(): void
    {
        $id = 'both-urls-' . uniqid();

        $this->postJson('/api/utd-stream-webhook', $this->started($id))->assertOk();
        $this->postJson('/api/live-utd-stream-webhook', $this->started($id))->assertOk();
        $this->postJson('/api/live-utd-stream-webhook', $this->ended($id))->assertOk();
        $this->postJson('/api/utd-stream-webhook', $this->ended($id))->assertOk();

        $this->assertSame(1, PkBattle::query()->where('battle_id', $id)->count());
        $this->assertDatabaseHas('pk_battles', ['battle_id' => $id, 'status' => 'ended']);
    }
}
