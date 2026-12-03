<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * The live API is /api/live/streams/* (list, end, taps), keyed by `stream_id`, on the feature's own table: no route of it lives under
 * /rooms and none answers to a room id. A closed `live` switch closes all of it.
 */
final class LiveStreamRoutesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->switch(true);
    }

    private function switch(bool $open): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'live'], ['status' => $open ? 1 : 0, 'name' => 'live']);
        Cache::forget('app_feature_status_live');
    }

    private function stream(User $owner, array $extra = []): LiveStream
    {
        return LiveStream::query()->create(array_merge([
            'owner_id' => $owner->id, 'title' => 'QA stream ' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => true,
        ], $extra));
    }

    public function test_the_routes_are_the_features_and_none_is_left_under_rooms(): void
    {
        $uris = [];
        foreach (Route::getRoutes() as $route) {
            $uri = ltrim($route->uri(), '/');
            if (str_starts_with($uri, 'api/live/streams')) {
                $uris[$uri . ' ' . implode('|', $route->methods())] = ltrim((string) $route->getActionName(), '\\');
            }
            $this->assertNotContains($uri, ['api/rooms/live-rooms', 'api/rooms/end-live', 'api/rooms/taps'], 'the old paths are gone, with no alias');
        }

        $keys = array_keys($uris);
        sort($keys);
        $this->assertSame([
            'api/live/streams GET|HEAD', 'api/live/streams POST', 'api/live/streams/countries GET|HEAD', 'api/live/streams/end POST', 'api/live/streams/followed GET|HEAD', 'api/live/streams/friends GET|HEAD', 'api/live/streams/options GET|HEAD', 'api/live/streams/taps POST',
            'api/live/streams/{stream_id} PATCH', 'api/live/streams/{stream_id}/admins GET|HEAD', 'api/live/streams/{stream_id}/admins POST',
            'api/live/streams/{stream_id}/admins/{user_id} DELETE', 'api/live/streams/{stream_id}/admins/{user_id} PATCH',
            'api/live/streams/{stream_id}/bans GET|HEAD', 'api/live/streams/{stream_id}/bans/{user_id} DELETE',
            'api/live/streams/{stream_id}/enter POST', 'api/live/streams/{stream_id}/kick POST', 'api/live/streams/{stream_id}/token POST',
        ], $keys);
        foreach ($uris as $action) {
            $this->assertStringStartsWith('Modules\\Live\\Http\\Controllers\\Api\\', $action);
        }
    }

    public function test_a_closed_switch_closes_all_of_it(): void
    {
        $this->switch(false);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/live/streams')->assertStatus(404);
        $this->postJson('/api/live/streams/end')->assertStatus(404);
        $this->postJson('/api/live/streams/taps', ['stream_id' => 1, 'count' => 1])->assertStatus(404);
    }

    public function test_the_list_holds_the_streams_on_air_keyed_by_stream_id(): void
    {
        $host = User::factory()->create();
        $onAir = $this->stream($host, ['pin' => true]);
        $notYet = $this->stream(User::factory()->create(), ['is_broadcasting' => false]);
        $over = $this->stream(User::factory()->create(), ['is_live' => false]);
        Sanctum::actingAs(User::factory()->create());

        $r = $this->getJson('/api/live/streams')->assertOk();

        $ids = array_column($r->json('data'), 'stream_id');
        $this->assertContains($onAir->id, $ids);
        $this->assertNotContains($notYet->id, $ids, 'a stream whose host is not publishing yet is not listed');
        $this->assertNotContains($over->id, $ids, 'an ended stream is not listed');
        $row = collect($r->json('data'))->firstWhere('stream_id', $onAir->id);
        $this->assertSame($host->id, $row['owner_id']);
        $this->assertArrayNotHasKey('room_id', $row);
        $this->assertArrayNotHasKey('room_name', $row);
    }

    public function test_ending_my_stream_delists_it_and_keeps_its_tap_total(): void
    {
        $host = User::factory()->create();
        $stream = $this->stream($host, ['live_viewers_total' => 7]);
        $other = $this->stream(User::factory()->create());
        Redis::shouldReceive('get')->with("live:taps:{$stream->id}")->andReturn('42');
        Redis::shouldReceive('del')->with("live:taps:{$stream->id}")->once()->andReturn(1);
        DB::table('live_session_viewers')->insert(['room_id' => $stream->id, 'user_id' => $other->owner_id, 'created_at' => now()]);
        Sanctum::actingAs($host);

        $this->postJson('/api/live/streams/end')->assertOk();

        $stream->refresh();
        $this->assertFalse($stream->is_live);
        $this->assertFalse($stream->is_broadcasting);
        $this->assertSame(0, $stream->live_viewers_total);
        $this->assertSame(42, (int) DB::table('live_tap_totals')->where('room_id', $stream->id)->value('total'));
        $this->assertSame(0, DB::table('live_session_viewers')->where('room_id', $stream->id)->count());
        $this->assertTrue($other->fresh()->is_live, 'only the caller\'s own stream ends');

        $this->postJson('/api/live/streams/end')->assertStatus(404);
    }

    public function test_taps_are_counted_on_the_stream_id_and_an_unknown_stream_is_404(): void
    {
        $stream = $this->stream(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());
        Redis::shouldReceive('incrby')->with("live:taps:{$stream->id}", 3)->once()->andReturn(3);
        Redis::shouldReceive('expire')->andReturn(true);
        Redis::shouldReceive('eval')->andReturn(3);      // the abuse guard's token bucket credits all three
        Redis::shouldReceive('ttl')->andReturn(-2);      // and nobody is blocked
        Redis::shouldReceive('set')->andReturn(false);   // the one-broadcast-a-second gate is closed: nothing goes to the engine
        Redis::shouldReceive('get')->andReturn('3');

        $this->postJson('/api/live/streams/taps', ['stream_id' => $stream->id, 'count' => 3])->assertOk()->assertJsonPath('data.credited', 3);
        $this->postJson('/api/live/streams/taps', ['stream_id' => 99999999, 'count' => 1])->assertStatus(404);
        $this->postJson('/api/live/streams/taps', ['room_id' => $stream->id, 'count' => 1])->assertStatus(422);
    }

    public function test_a_host_opens_his_stream_and_it_is_the_same_row_every_time(): void
    {
        $host = User::factory()->create(['name' => 'Host Name']);
        Sanctum::actingAs($host);

        $first = $this->postJson('/api/live/streams', ['title' => 'My first', 'intro' => 'hello'])->assertOk();
        $id = $first->json('data.stream_id');
        $this->assertSame('My first', $first->json('data.title'));
        $this->assertTrue($first->json('data.is_live'));
        $this->assertFalse($first->json('data.is_broadcasting'), 'on air only when the engine says his video is published');

        $second = $this->postJson('/api/live/streams')->assertOk();
        $this->assertSame($id, $second->json('data.stream_id'), 'one stream per host, so one engine name');
        $this->assertSame('My first', $second->json('data.title'), 'a missing title keeps the old one');
        $this->assertSame(1, LiveStream::query()->where('owner_id', $host->id)->count());
        $this->assertGreaterThanOrEqual(1000000, $id === null ? 0 : (int) LiveStream::query()->find($id)->numid);
    }

    public function test_a_panel_ban_on_opening_a_stream_stops_the_start(): void
    {
        $host = User::factory()->create();
        Sanctum::actingAs($host);
        $this->partialMock(\App\Services\BanGuard::class, function ($m) {
            $m->shouldReceive('restriction')->andReturnUsing(fn ($user, $key) => $key === \Modules\Live\Support\StreamBans::OPEN_STREAM ? ['id' => 1, 'type' => 'restriction'] : null);
            $m->shouldReceive('restrictionRefusal')->andReturn(response()->json(['success' => false], 377));
        });

        $this->postJson('/api/live/streams', ['title' => 'x'])->assertStatus(377);
        $this->assertSame(0, LiveStream::query()->where('owner_id', $host->id)->count());
    }

    public function test_a_viewer_is_counted_once_and_the_host_never_and_a_closed_or_unknown_stream_refuses(): void
    {
        $host = User::factory()->create();
        $viewer = User::factory()->create();
        $stream = $this->stream($host);
        $closed = $this->stream(User::factory()->create(), ['is_live' => false]);

        Sanctum::actingAs($viewer);
        $this->postJson("/api/live/streams/{$stream->id}/enter")->assertOk()->assertJsonPath('data.stream_id', $stream->id)->assertJsonPath('data.viewers_total', 1);
        $this->postJson("/api/live/streams/{$stream->id}/enter")->assertOk()->assertJsonPath('data.viewers_total', 1);
        $this->postJson("/api/live/streams/{$closed->id}/enter")->assertStatus(422);
        $this->postJson('/api/live/streams/99999999/enter')->assertStatus(404);

        Sanctum::actingAs($host);
        $this->postJson("/api/live/streams/{$stream->id}/enter")->assertOk()->assertJsonPath('data.viewers_total', 1);
        $this->assertSame(1, DB::table('live_session_viewers')->where('room_id', $stream->id)->count());
    }

    public function test_the_token_is_minted_for_the_streams_own_name_with_the_role_the_row_gives(): void
    {
        $host = User::factory()->create(['name' => 'Host']);
        $viewer = User::factory()->create(['name' => 'Viewer']);
        $stream = $this->stream($host);
        $calls = [];
        $this->mock(\Modules\Live\Services\LiveStreamEngine::class, function ($m) use (&$calls) {
            $m->shouldReceive('streamData')->andReturn(['app_id' => 'a', 'server_secret' => 's']);
            $m->shouldReceive('generateStreamToken')->andReturnUsing(function ($identity, $room, $name, $role, $service, $extra, &$outcome = null) use (&$calls) {
                $calls[] = compact('identity', 'room', 'role', 'extra');
                $outcome = ['delivered' => true, 'status' => 200];

                return ['token' => 't-' . $identity];
            });
        });

        Sanctum::actingAs($viewer);
        $this->postJson("/api/live/streams/{$stream->id}/token", ['role' => 'host'])->assertOk()->assertJsonPath('data.token', 't-' . $viewer->id);
        Sanctum::actingAs($host);
        $this->postJson("/api/live/streams/{$stream->id}/token")->assertOk();

        $this->assertSame((string) $stream->id, $calls[0]['room']);
        $this->assertSame('audience', $calls[0]['role'], 'a viewer cannot ask for host: the role is the row\'s');
        $this->assertSame('host', $calls[1]['role']);
        $this->assertSame('live_stream', $calls[0]['extra']['type']);
        $this->assertSame((string) $host->id, $calls[0]['extra']['room_owner_id']);
        $this->postJson('/api/live/streams/99999999/token')->assertStatus(404);
    }

    public function test_the_token_says_so_when_the_engine_is_not_configured(): void
    {
        $stream = $this->stream(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());
        $this->mock(\Modules\Live\Services\LiveStreamEngine::class, fn ($m) => $m->shouldReceive('streamData')->andReturn([]));

        $this->postJson("/api/live/streams/{$stream->id}/token")->assertStatus(503);
    }
}
