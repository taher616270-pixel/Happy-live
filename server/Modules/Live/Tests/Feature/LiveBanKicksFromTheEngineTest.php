<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Events\UserBanChanged;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Live\Models\LiveStream;
use Modules\Live\Support\StreamBans;
use Tests\Concerns\AppliesPanelBans;
use Tests\Concerns\FakesNotifier;
use Tests\TestCase;

/**
 * A ban takes effect while the user is inside a broadcast, not only at the next entry: a viewer is kicked from the engine and leaves
 * `live_session_viewers`; a host's stream is closed. Every ban goes through the real panel action; the engine is faked (Http::fake).
 */
final class LiveBanKicksFromTheEngineTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;
    use FakesNotifier;

    private bool $engineUp = true;

    /** @var list<array{method:string,url:string,body:array}> every request to the engine, in order */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        Event::fake([UserBanChanged::class]);
        // the broadcast keeps its engine credentials in its own settings (live.utd_stream.*)
        $settings = new \App\Services\SettingsService();
        $settings->set('live.utd_stream.app_id', 'qa-app');
        $settings->set('live.utd_stream.server_secret', 'qa-secret');
        $settings->set('live.utd_stream.base_url', 'https://engine.live.qa.invalid/api/v1');
        Cache::flush();
        $this->engineUp = true;
        $this->sent = [];
        Http::fake(function ($request) {
            $this->sent[] = ['method' => $request->method(), 'url' => $request->url(), 'body' => $request->data()];

            return Http::response(['ok' => true], $this->engineUp ? 200 : 500);
        });
    }

    private function stream(User $owner): LiveStream
    {
        return LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'qa-' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => true]);
    }

    private function watch(LiveStream $stream, User $viewer): void
    {
        DB::table('live_session_viewers')->insert(['room_id' => $stream->id, 'user_id' => $viewer->id, 'created_at' => now()]);
    }

    /** the request went to the broadcast's engine (its own keys and url), not the rooms' */
    private function isLiveEngine($request): bool
    {
        return str_contains($request->url(), 'engine.live.qa.invalid');
    }

    private function assertKicked(LiveStream $stream, User $user): void
    {
        $this->assertNotEmpty($this->evictionsOf($stream, $user), 'the engine bans him from the stream (that puts him out and keeps him out)');
        $this->assertSame([], array_values(array_filter($this->sent, fn ($s) => str_contains($s['url'], '/participants/'))), '"remove participant" is no kick');
    }

    private function viewing(LiveStream $stream, User $user): int
    {
        return DB::table('live_session_viewers')->where('room_id', $stream->id)->where('user_id', $user->id)->count();
    }

    public function test_a_full_ban_kicks_the_viewer_from_the_engine_and_takes_him_off_the_viewers(): void
    {
        $stream = $this->stream($this->appUser());
        $viewer = $this->appUser();
        $this->watch($stream, $viewer);

        $this->applyPanelBan($viewer, ['duration' => '1d', 'type' => ['normal']]);

        $this->assertKicked($stream, $viewer);
        $this->assertSame(0, $this->viewing($stream, $viewer));
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $this->isLiveEngine($r) && str_ends_with($r->url(), '/rooms/ban') && ($r['identity'] ?? null) === (string) $viewer->id);
    }

    public function test_a_ban_on_watching_streams_kicks_the_viewer_and_only_him(): void
    {
        $stream = $this->stream($this->appUser());
        $viewer = $this->appUser();
        $other = $this->appUser();
        $this->watch($stream, $viewer);
        $this->watch($stream, $other);

        $this->applyPanelBan($viewer, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);

        $this->assertKicked($stream, $viewer);
        $this->assertSame(0, $this->viewing($stream, $viewer));
        $this->assertSame(1, $this->viewing($stream, $other), 'the others stay');
        $this->assertSame([], $this->evictionsOf($stream, $other));
    }

    public function test_a_ban_on_starting_a_stream_leaves_a_running_stream_and_its_viewers_alone(): void
    {
        $host = $this->appUser();
        $stream = $this->stream($host);
        $viewer = $this->appUser();
        $this->watch($stream, $viewer);

        $this->applyPanelBan($host, ['duration' => '1d', 'restrictions' => [StreamBans::OPEN_STREAM]]);

        $this->assertTrue((bool) LiveStream::query()->whereKey($stream->id)->value('is_live'));
        $this->assertSame(1, $this->viewing($stream, $viewer));
    }

    public function test_banning_the_host_closes_his_stream_and_clears_its_viewers(): void
    {
        $host = $this->appUser();
        $stream = $this->stream($host);
        $viewer = $this->appUser();
        $this->watch($stream, $viewer);

        $this->applyPanelBan($host, ['duration' => '1d', 'type' => ['normal']]);

        $row = LiveStream::query()->whereKey($stream->id)->first();
        $this->assertFalse((bool) $row->is_live, 'his stream must be closed');
        $this->assertFalse((bool) $row->is_broadcasting);
        $this->assertSame(0, DB::table('live_session_viewers')->where('room_id', $stream->id)->count());
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && $this->isLiveEngine($r) && str_ends_with($r->url(), '/rooms/' . $stream->id));
    }

    public function test_lifting_the_account_ban_lifts_the_engine_ban_too(): void
    {
        $viewer = $this->appUser();
        $this->applyPanelBan($viewer, ['duration' => '1d', 'type' => ['normal']]);

        $this->fakeNotifier()->shouldReceive('deliver')->once()->withArgs(fn ($e) => $e === 'account_unbanned');
        $this->liftPanelBans($viewer);
        \App\Domain\Services\BanLifter::notify($viewer->id, ['count' => 1, 'full' => true, 'restrictions' => []]);

        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && $this->isLiveEngine($r) && str_ends_with($r->url(), '/rooms/ban') && ($r['identity'] ?? null) === (string) $viewer->id);
    }

    // ---- the engine remembers a restriction, a failed engine call is asked again by the sweep, a restriction of another kind kicks nobody ----

    /** the engine bans of this person from this stream, as sent */
    private function evictionsOf(LiveStream $stream, User $user): array
    {
        return array_values(array_filter($this->engineBanBodies(), fn ($s) => (string) ($s['body']['room_name'] ?? '') === (string) $stream->id && (string) $s['body']['identity'] === (string) $user->id));
    }

    private function engineBanBodies(): array
    {
        return array_values(array_filter($this->sent, fn ($s) => $s['method'] === 'POST' && str_ends_with($s['url'], '/rooms/ban')));
    }

    public function test_a_ban_on_watching_streams_is_remembered_by_the_engine_with_its_duration(): void
    {
        $stream = $this->stream($this->appUser());
        $viewer = $this->appUser();
        $this->watch($stream, $viewer);

        $this->applyPanelBan($viewer, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);

        $bans = $this->evictionsOf($stream, $viewer);
        $this->assertNotEmpty($bans, 'the old token of a viewer cannot rejoin: the engine bans him');
        $this->assertSame((string) $viewer->id, (string) $bans[0]['body']['identity']);
        $this->assertGreaterThan(80000, $bans[0]['body']['duration']);
        $this->assertLessThanOrEqual(86400, $bans[0]['body']['duration']);
    }

    public function test_a_full_ban_is_remembered_by_the_engine_with_its_duration(): void
    {
        $viewer = $this->appUser();

        $this->applyPanelBan($viewer, ['duration' => '1d', 'type' => ['normal']]);

        $bans = $this->engineBanBodies();
        $this->assertNotEmpty($bans);
        $this->assertGreaterThan(80000, $bans[0]['body']['duration']);
        $this->assertLessThanOrEqual(86400, $bans[0]['body']['duration']);
    }

    public function test_a_restriction_that_is_not_watching_kicks_a_viewer_from_nothing(): void
    {
        $stream = $this->stream($this->appUser());
        $viewer = $this->appUser();
        $this->watch($stream, $viewer);

        $this->applyPanelBan($viewer, ['duration' => '1d', 'restrictions' => [StreamBans::OPEN_STREAM]]);

        $this->assertSame(1, $this->viewing($stream, $viewer));
        $this->assertSame([], array_values(array_filter($this->sent, fn ($s) => str_contains($s['url'], '/participants/'))));
        $this->assertSame([], $this->engineBanBodies(), 'a ban on starting a stream is not a ban on watching');
    }

    public function test_the_sweep_kicks_again_a_viewer_the_engine_would_not_kick_the_first_time(): void
    {
        $stream = $this->stream($this->appUser());
        $viewer = $this->appUser();
        $this->watch($stream, $viewer);
        $this->engineUp = false;
        $this->applyPanelBan($viewer, ['duration' => '1d', 'type' => ['normal']]);
        $this->assertSame(1, $this->viewing($stream, $viewer), 'the engine did not confirm: he is still counted');
        $this->assertGreaterThan(0, app(\App\Domain\Services\BanEnforcer::class)->sweep($viewer->fresh(), ['normal'], []), 'a kick the engine refused is a failure the sweep job asks again');

        $this->engineUp = true;
        $this->sent = [];
        app(\App\Domain\Services\BanEnforcer::class)->sweep($viewer->fresh(), ['normal'], []);

        $this->assertNotEmpty($this->evictionsOf($stream, $viewer));
        $this->assertSame(0, $this->viewing($stream, $viewer));
    }

    public function test_the_sweep_of_a_restriction_kicks_again_and_bans_at_the_engine(): void
    {
        $stream = $this->stream($this->appUser());
        $viewer = $this->appUser();
        $this->watch($stream, $viewer);
        $this->engineUp = false;
        $this->applyPanelBan($viewer, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->assertSame(1, $this->viewing($stream, $viewer));

        $this->engineUp = true;
        $this->sent = [];
        app(\App\Domain\Services\BanEnforcer::class)->sweep($viewer->fresh(), [], [StreamBans::ENTER_STREAMS]);

        $this->assertNotEmpty($this->evictionsOf($stream, $viewer));
        $this->assertSame(0, $this->viewing($stream, $viewer));
    }

    public function test_a_host_whose_stream_the_engine_would_not_close_is_closed_by_the_sweep(): void
    {
        $host = $this->appUser();
        $stream = $this->stream($host);
        $this->engineUp = false;
        $this->applyPanelBan($host, ['duration' => '1d', 'type' => ['normal']]);

        $row = LiveStream::query()->whereKey($stream->id)->first();
        $this->assertTrue((bool) $row->is_live, 'the engine did not confirm the close: the stream is still there to be closed again');
        $this->assertFalse((bool) $row->is_broadcasting, 'but it is off the on-air lists now');
        $this->assertGreaterThan(0, app(\App\Domain\Services\BanEnforcer::class)->sweep($host->fresh(), ['normal'], []), 'a close the engine refused is a failure the sweep job asks again');

        $this->engineUp = true;
        $this->sent = [];
        app(\App\Domain\Services\BanEnforcer::class)->sweep($host->fresh(), ['normal'], []);

        $this->assertFalse((bool) LiveStream::query()->whereKey($stream->id)->value('is_live'));
        $this->assertNotEmpty(array_filter($this->sent, fn ($s) => $s['method'] === 'DELETE' && str_ends_with($s['url'], '/rooms/' . $stream->id)));
    }

    public function test_a_stream_that_is_over_is_not_closed_at_the_engine_again(): void
    {
        $host = $this->appUser();
        $stream = $this->stream($host);
        $stream->forceFill(['is_live' => false, 'is_broadcasting' => false])->save();

        $this->applyPanelBan($host, ['duration' => '1d', 'type' => ['normal']]);

        $this->assertSame([], array_values(array_filter($this->sent, fn ($s) => $s['method'] === 'DELETE' && str_ends_with($s['url'], '/rooms/' . $stream->id))));
    }

    public function test_lifting_the_watching_ban_lifts_the_engine_ban(): void
    {
        $user = $this->appUser();
        $stream = $this->stream($this->appUser());
        $this->watch($stream, $user);
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->sent = [];

        $this->fakeNotifier()->shouldReceive('deliver')->once()->withArgs(fn ($e) => $e === 'restriction_lifted');
        $this->liftPanelBans($user);
        \App\Domain\Services\BanLifter::notify($user->id, ['count' => 1, 'full' => false, 'restrictions' => [StreamBans::ENTER_STREAMS]]);

        $lifts = array_values(array_filter($this->sent, fn ($s) => $s['method'] === 'DELETE' && str_ends_with($s['url'], '/rooms/ban')));
        $this->assertCount(1, $lifts);
        $this->assertSame((string) $stream->id, (string) ($lifts[0]['body']['room_name'] ?? ''), 'lifted from that stream, never account-wide');
    }
}
