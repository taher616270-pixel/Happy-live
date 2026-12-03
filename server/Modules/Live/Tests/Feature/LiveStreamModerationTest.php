<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Models\LiveStream;
use Modules\Live\Models\LiveStreamAdmin;
use Tests\TestCase;

/**
 * The host's two ways to put a person out of his broadcast. A kick: out at once and not back for `minutes` (the engine bans him from this stream for
 * that many seconds). A ban: out at once and not back until it is lifted (the same engine ban with no duration). Never "remove participant".
 * The VIP privileges 9 (no kick) and 15 (no ban) protect, as in the rooms. The engine is faked.
 */
final class LiveStreamModerationTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Live\Tests\Support\OpensTheLiveSwitch;

    private bool $engineUp = true;

    /** @var list<array{method:string,url:string,body:array}> */
    private array $sent = [];

    /** @var array<int,list<int>> user id => the privilege kinds he holds */
    private array $holds = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $settings = new \App\Services\SettingsService();
        $settings->set('live.utd_stream.app_id', 'qa-app');
        $settings->set('live.utd_stream.server_secret', 'qa-secret');
        $settings->set('live.utd_stream.base_url', 'https://engine.live.qa.invalid/api/v1');
        $this->openTheLiveSwitch();
        Cache::flush();
        Http::fake(function ($request) {
            $this->sent[] = ['method' => $request->method(), 'url' => $request->url(), 'body' => $request->data()];

            return Http::response(['ok' => true], $this->engineUp ? 200 : 500);
        });
        FeatureCalls::register('vip.privilege_has', 'vip', fn ($user, $kind): bool => in_array((int) $kind, $this->holds[(int) $user] ?? [], true));
        $this->holds = [];
    }

    private function user(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
    }

    private function stream(User $owner): LiveStream
    {
        return LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'qa-' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => true]);
    }

    private function watch(LiveStream $stream, User $viewer): void
    {
        DB::table('live_session_viewers')->insert(['room_id' => $stream->id, 'user_id' => $viewer->id, 'created_at' => now()]);
    }

    private function kick(User $actor, LiveStream $stream, User $target, array $extra = [])
    {
        Sanctum::actingAs($actor);

        return $this->postJson('/api/live/streams/' . $stream->id . '/kick', ['user_id' => $target->id] + $extra);
    }

    /** @return list<array> the engine bans of this person from this stream */
    private function bansOf(LiveStream $stream, User $target): array
    {
        return array_values(array_filter($this->sent, fn ($s) => $s['method'] === 'POST' && str_ends_with($s['url'], '/rooms/ban')
            && (string) ($s['body']['room_name'] ?? '') === (string) $stream->id && (string) $s['body']['identity'] === (string) $target->id));
    }

    private function viewing(LiveStream $stream, User $user): int
    {
        return DB::table('live_session_viewers')->where('room_id', $stream->id)->where('user_id', $user->id)->count();
    }

    public function test_a_kick_puts_him_out_for_the_minutes_asked(): void
    {
        $host = $this->user();
        $stream = $this->stream($host);
        $viewer = $this->user();
        $this->watch($stream, $viewer);

        $this->kick($host, $stream, $viewer, ['type' => 'kick', 'minutes' => 7])->assertOk();

        $bans = $this->bansOf($stream, $viewer);
        $this->assertCount(1, $bans);
        $this->assertSame(420, (int) $bans[0]['body']['duration'], 'seven minutes, in seconds');
        $this->assertSame(0, $this->viewing($stream, $viewer));
        $this->assertSame([], array_values(array_filter($this->sent, fn ($s) => str_contains($s['url'], '/participants/'))), '"remove participant" is no kick');
    }

    public function test_a_ban_puts_him_out_with_no_end(): void
    {
        $host = $this->user();
        $stream = $this->stream($host);
        $viewer = $this->user();
        $this->watch($stream, $viewer);

        $this->kick($host, $stream, $viewer, ['type' => 'ban'])->assertOk();

        $bans = $this->bansOf($stream, $viewer);
        $this->assertCount(1, $bans);
        $this->assertArrayNotHasKey('duration', $bans[0]['body'], 'no duration: out until somebody lifts it');
        $this->assertSame(0, $this->viewing($stream, $viewer));
    }

    public function test_lifting_a_ban_unbans_him_at_the_engine_from_that_stream(): void
    {
        $host = $this->user();
        $stream = $this->stream($host);
        $viewer = $this->user();
        Sanctum::actingAs($host);

        $this->deleteJson('/api/live/streams/' . $stream->id . '/bans/' . $viewer->id)->assertOk();

        $this->assertNotEmpty(array_filter($this->sent, fn ($s) => $s['method'] === 'DELETE' && str_ends_with($s['url'], '/rooms/ban')
            && (string) ($s['body']['room_name'] ?? '') === (string) $stream->id && (string) $s['body']['identity'] === (string) $viewer->id));
    }

    public function test_kick_protection_9_refuses_a_kick_and_a_ban_and_15_refuses_only_a_ban(): void
    {
        $host = $this->user();
        $stream = $this->stream($host);
        $vip9 = $this->user();
        $vip15 = $this->user();
        $this->holds = [$vip9->id => [9], $vip15->id => [15]];
        $this->watch($stream, $vip9);
        $this->watch($stream, $vip15);

        $this->kick($host, $stream, $vip9, ['type' => 'kick', 'minutes' => 5])->assertStatus(422);
        $this->kick($host, $stream, $vip9, ['type' => 'ban'])->assertStatus(422);
        $this->kick($host, $stream, $vip15, ['type' => 'ban'])->assertStatus(422);
        $this->assertSame([], $this->bansOf($stream, $vip9));
        $this->assertSame([], $this->bansOf($stream, $vip15));
        $this->assertSame(1, $this->viewing($stream, $vip9));

        $this->kick($host, $stream, $vip15, ['type' => 'kick', 'minutes' => 5])->assertOk();
        $this->assertCount(1, $this->bansOf($stream, $vip15), '15 protects from a ban, not from a kick');
    }

    public function test_a_stranger_cannot_kick_and_the_owner_cannot_be_kicked(): void
    {
        $host = $this->user();
        $stream = $this->stream($host);
        $viewer = $this->user();
        $this->watch($stream, $viewer);

        $this->kick($this->user(), $stream, $viewer)->assertStatus(403);
        $this->kick($host, $stream, $host)->assertStatus(422);
        $this->assertSame([], $this->bansOf($stream, $viewer));
    }

    public function test_an_admin_does_what_his_powers_allow(): void
    {
        $host = $this->user();
        $stream = $this->stream($host);
        $admin = $this->user();
        LiveStreamAdmin::query()->create(['stream_id' => $stream->id, 'user_id' => $admin->id, 'permissions' => ['kick_from_room'], 'assigned_at' => now()]);
        $viewer = $this->user();
        $this->watch($stream, $viewer);

        $this->kick($admin, $stream, $viewer, ['type' => 'ban'])->assertStatus(403);
        $this->kick($admin, $stream, $viewer, ['type' => 'kick', 'minutes' => 3])->assertOk();
        $this->assertCount(1, $this->bansOf($stream, $viewer));
    }

    public function test_when_the_engine_does_not_confirm_he_is_still_counted_and_the_host_is_told(): void
    {
        $host = $this->user();
        $stream = $this->stream($host);
        $viewer = $this->user();
        $this->watch($stream, $viewer);
        $this->engineUp = false;

        $this->kick($host, $stream, $viewer, ['type' => 'kick', 'minutes' => 5])->assertStatus(502);

        $this->assertSame(1, $this->viewing($stream, $viewer));
    }
}
