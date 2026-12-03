<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Events\UserBanChanged;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Models\LiveStream;
use Modules\Live\Models\LiveStreamAdmin;
use Modules\Live\Support\StreamBans;
use Tests\Concerns\AppliesPanelBans;
use Tests\Concerns\FakesNotifier;
use Tests\TestCase;

/**
 * The engine keeps one ban per (person, stream), so the broadcast keeps who asked for it: a kick is cut to 1440 minutes (never turned into a ban),
 * a short kick never shortens a longer ban, the panel's "watching live streams" bans him per stream (never account-wide: that would refuse him his own stream),
 * and lifting the panel's ban leaves the ban of the host where it is.
 */
final class LiveBanStrongestWinsTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;
    use FakesNotifier;
    use \Modules\Live\Tests\Support\OpensTheLiveSwitch;

    /** @var list<array{method:string,url:string,body:array}> */
    private array $sent = [];

    /** the engine refuses every ban it is sent while this is on */
    private bool $postsFail = false;

    /** what runs while the engine is being sent a ban (a lift that arrives in the middle of it) */
    private ?\Closure $whileBanning = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $s = new \App\Services\SettingsService();
        $s->set('live.utd_stream.app_id', 'qa-app');
        $s->set('live.utd_stream.server_secret', 'qa-secret');
        $s->set('live.utd_stream.base_url', 'https://engine.live.qa.invalid/api/v1');
        $this->openTheLiveSwitch();
        Cache::flush();
        Queue::fake();
        Event::fake([UserBanChanged::class]);
        Http::fake(function ($request) {
            $this->sent[] = ['method' => $request->method(), 'url' => $request->url(), 'body' => $request->data()];
            if ($this->whileBanning !== null && $request->method() === 'POST') {
                ($this->whileBanning)();
            }

            return Http::response(['ok' => true], $this->postsFail && $request->method() === 'POST' ? 500 : 200);
        });
        FeatureCalls::register('vip.privilege_has', 'vip', fn ($user, $kind): bool => false);
    }

    private function user(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
    }

    private function stream(User $owner): LiveStream
    {
        return LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'qa', 'status' => 1, 'is_live' => true, 'is_broadcasting' => true]);
    }

    private function watch(LiveStream $stream, User $viewer): void
    {
        DB::table('live_session_viewers')->insert(['room_id' => $stream->id, 'user_id' => $viewer->id, 'created_at' => now()]);
    }

    private function kick(User $actor, LiveStream $s, User $t, array $x = [])
    {
        Sanctum::actingAs($actor);

        return $this->postJson('/api/live/streams/' . $s->id . '/kick', ['user_id' => $t->id] + $x);
    }

    private function bans(): array
    {
        return array_values(array_filter($this->sent, fn ($s) => $s['method'] === 'POST' && str_ends_with($s['url'], '/rooms/ban')));
    }

    private function unbans(): array
    {
        return array_values(array_filter($this->sent, fn ($s) => $s['method'] === 'DELETE' && str_ends_with($s['url'], '/rooms/ban')));
    }

    private function lift(User $user, bool $full, array $restrictions = []): void
    {
        $this->fakeNotifier()->shouldReceive('deliver')->andReturn([]);
        $this->liftPanelBans($user);
        \App\Domain\Services\BanLifter::notify($user->id, ['count' => 1, 'full' => $full, 'restrictions' => $restrictions]);
    }

    // ---- G2: the cap of a kick ----

    public function test_a_kick_is_cut_to_1440_minutes(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $adm = $this->user();
        LiveStreamAdmin::query()->create(['stream_id' => $s->id, 'user_id' => $adm->id, 'permissions' => ['kick_from_room'], 'assigned_by' => $host->id, 'assigned_at' => now()]);

        $this->kick($adm, $s, $this->user(), ['type' => 'kick', 'minutes' => 525599])->assertOk();

        $b = $this->bans();
        $this->assertCount(1, $b);
        $this->assertSame(1440 * 60, (int) $b[0]['body']['duration']);
    }

    public function test_a_kick_of_a_permanent_number_is_cut_not_turned_into_a_ban(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $adm = $this->user();
        LiveStreamAdmin::query()->create(['stream_id' => $s->id, 'user_id' => $adm->id, 'permissions' => ['kick_from_room'], 'assigned_by' => $host->id, 'assigned_at' => now()]);

        // an admin with the power to kick only: 525600 is still a kick (1440 minutes), it asks no power to ban
        $this->kick($adm, $s, $this->user(), ['minutes' => 525600])->assertOk();
        $this->kick($adm, $s, $this->user(), ['minutes' => 99999999])->assertOk();

        foreach ($this->bans() as $b) {
            $this->assertSame(1440 * 60, (int) $b['body']['duration']);
        }
        $this->assertCount(2, $this->bans());
    }

    public function test_a_kick_under_the_cap_keeps_its_minutes(): void
    {
        $host = $this->user();
        $s = $this->stream($host);

        $this->kick($host, $s, $this->user(), ['minutes' => 30])->assertOk();

        $this->assertSame(30 * 60, (int) $this->bans()[0]['body']['duration']);
    }

    // ---- G2: a short kick never shortens a stronger ban ----

    public function test_a_short_kick_after_a_ban_is_not_sent_over_it(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->kick($host, $s, $t, ['type' => 'kick', 'minutes' => 1])->assertOk();

        $this->assertCount(1, $this->bans());
        $this->assertArrayNotHasKey('duration', $this->bans()[0]['body'], 'the ban stays permanent');
    }

    public function test_a_short_kick_after_a_longer_kick_is_not_sent_but_a_longer_one_is(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->kick($host, $s, $t, ['minutes' => 60])->assertOk();
        $this->kick($host, $s, $t, ['minutes' => 5])->assertOk();
        $this->assertCount(1, $this->bans());

        $this->kick($host, $s, $t, ['minutes' => 600])->assertOk();
        $this->assertCount(2, $this->bans());
        $this->assertSame(600 * 60, (int) $this->bans()[1]['body']['duration']);
    }

    public function test_a_short_kick_does_not_shorten_the_panels_longer_ban_on_that_stream(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->watch($s, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->assertCount(1, $this->bans());

        $this->kick($host, $s, $t, ['minutes' => 5])->assertOk();

        $this->assertCount(1, $this->bans(), 'the 5 minutes were not sent over the seven days');
    }

    // ---- G1: "watching live streams" is a ban per stream ----

    public function test_a_ban_on_watching_streams_bans_per_stream_and_never_account_wide(): void
    {
        $other = $this->user();
        $s = $this->stream($other);
        $u = $this->user();
        $this->watch($s, $u);

        $this->applyPanelBan($u, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);

        $b = $this->bans();
        $this->assertNotEmpty($b);
        foreach ($b as $one) {
            $this->assertSame((string) $s->id, (string) ($one['body']['room_name'] ?? ''), 'every engine ban of it names the stream');
        }
    }

    public function test_a_ban_on_watching_streams_of_a_man_who_watches_none_sends_the_engine_nothing(): void
    {
        $this->applyPanelBan($this->user(), ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);

        $this->assertSame([], $this->bans());
    }

    public function test_the_account_ban_stays_account_wide(): void
    {
        $this->applyPanelBan($this->user(), ['duration' => '1d', 'type' => ['normal']]);

        $this->assertNotEmpty(array_filter($this->bans(), fn ($b) => ! isset($b['body']['room_name'])));
    }

    // ---- G3: lifting what the panel did leaves the host's ban ----

    public function test_lifting_the_account_ban_puts_the_hosts_ban_back(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->applyPanelBan($t, ['duration' => '1d', 'type' => ['normal']]);
        $this->sent = [];

        $this->lift($t, true);

        $this->assertNotEmpty($this->unbans(), 'the account-wide ban is lifted');
        $after = array_values(array_filter($this->bans(), fn ($b) => (string) ($b['body']['room_name'] ?? '') === (string) $s->id));
        $this->assertCount(1, $after, 'the ban of the host on his stream is sent again');
        $this->assertArrayNotHasKey('duration', $after[0]['body']);
        $this->assertGreaterThan(array_search($this->unbans()[0], $this->sent, true), array_search($after[0], $this->sent, true), 'after the lift, not before');
    }

    public function test_lifting_the_watching_ban_unbans_only_the_streams_the_panel_banned_and_never_account_wide(): void
    {
        $host = $this->user();
        $mine = $this->stream($host);
        $theirs = $this->stream($this->user());
        $t = $this->user();
        $this->kick($host, $mine, $t, ['type' => 'ban'])->assertOk();
        $this->watch($theirs, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->sent = [];

        $this->lift($t, false, [StreamBans::ENTER_STREAMS]);

        foreach ($this->unbans() as $u) {
            $this->assertSame((string) $theirs->id, (string) ($u['body']['room_name'] ?? ''), 'no unban without a stream, none of the host\'s stream');
        }
        $this->assertCount(1, $this->unbans());
        $this->assertSame([], $this->bans(), 'nothing of the host is touched');
    }

    public function test_lifting_the_watching_ban_on_the_hosts_stream_puts_his_ban_back(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->watch($s, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->sent = [];

        $this->lift($t, false, [StreamBans::ENTER_STREAMS]);

        $this->assertCount(1, $this->unbans());
        $this->assertCount(1, $this->bans());
        $this->assertSame((string) $s->id, (string) $this->bans()[0]['body']['room_name']);
        $this->assertArrayNotHasKey('duration', $this->bans()[0]['body'], 'permanent, as the host asked');
    }

    public function test_the_host_lifting_his_ban_puts_back_what_the_panel_still_holds(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->watch($s, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->sent = [];

        Sanctum::actingAs($host);
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertOk();

        $this->assertSame([], $this->unbans());
        $this->assertCount(1, $this->bans(), 'the panel\'s ban on this stream stays in force');
        $this->assertGreaterThan(80000, (int) $this->bans()[0]['body']['duration']);
    }

    public function test_the_same_kick_twice_in_the_same_second_is_sent_once(): void
    {
        $this->travelTo(now()->startOfSecond());
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();

        $this->kick($host, $s, $t, ['minutes' => 10])->assertOk();
        $this->kick($host, $s, $t, ['minutes' => 10])->assertOk();

        $this->assertCount(1, $this->bans());
    }

    // ---- the list of the banned of a stream ----

    public function test_the_host_reads_who_is_banned_from_his_stream(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $a = $this->user();
        $b = $this->user();
        $this->kick($host, $s, $a, ['type' => 'ban'])->assertOk();
        $this->kick($host, $s, $b, ['minutes' => 30])->assertOk();
        DB::table('f_live__stream_bans')->insert(['stream_id' => $s->id, 'user_id' => $this->user()->id, 'source' => 'host', 'expires_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($host);
        $rows = $this->getJson('/api/live/streams/' . $s->id . '/bans')->assertOk()->json('data');

        $this->assertCount(2, $rows, 'a kick that ran out is not listed');
        $this->assertSame($a->id, $rows[0]['user_id']);
        $this->assertNull($rows[0]['expires_at']);
        $this->assertSame($b->id, $rows[1]['user_id']);
        $this->assertNotNull($rows[1]['expires_at']);
        $this->assertArrayHasKey('name', $rows[0]);
    }

    public function test_only_the_host_and_an_admin_who_may_ban_read_the_list(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $kickOnly = $this->user();
        $banner = $this->user();
        LiveStreamAdmin::query()->create(['stream_id' => $s->id, 'user_id' => $kickOnly->id, 'permissions' => ['kick_from_room'], 'assigned_by' => $host->id, 'assigned_at' => now()]);
        LiveStreamAdmin::query()->create(['stream_id' => $s->id, 'user_id' => $banner->id, 'permissions' => ['ban_users'], 'assigned_by' => $host->id, 'assigned_at' => now()]);

        Sanctum::actingAs($this->user());
        $this->getJson('/api/live/streams/' . $s->id . '/bans')->assertStatus(403);
        Sanctum::actingAs($kickOnly);
        $this->getJson('/api/live/streams/' . $s->id . '/bans')->assertStatus(403);
        Sanctum::actingAs($banner);
        $this->getJson('/api/live/streams/' . $s->id . '/bans')->assertOk();
    }

    // ---- the host lifting his ban never leaves the panel's ban gone from the engine unnoticed ----

    public function test_a_host_lifting_his_ban_never_lifts_the_pair_while_the_panel_still_holds_him(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->watch($s, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->sent = [];

        Sanctum::actingAs($host);
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertOk();

        $this->assertSame([], $this->unbans(), 'no lift at all: there is no moment he is free');
        $this->assertCount(1, $this->bans(), 'the engine is sent the ban of the panel in place of the host ban');
        $this->assertSame((string) $s->id, (string) $this->bans()[0]['body']['room_name']);
        $this->assertGreaterThan(80000, (int) $this->bans()[0]['body']['duration']);
        $row = $this->getJson('/api/live/streams/' . $s->id . '/bans')->assertOk()->json('data.0');
        $this->assertNotNull($row['expires_at'], 'the list no longer says forever: the ban of the host is lifted, the day of the panel stays');
    }

    public function test_when_the_engine_refuses_the_ban_that_stays_the_lift_fails_and_nothing_changed(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->watch($s, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->sent = [];

        $this->postsFail = true;
        Sanctum::actingAs($host);
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertStatus(502);

        $this->assertSame([], $this->unbans(), 'the engine was never told to lift');
        // nothing changed: the host's ban is still his, so he tries again
        $this->postsFail = false;
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertOk();
        $this->assertSame([], $this->unbans());
    }

    public function test_a_lift_and_a_ban_of_the_same_pair_never_run_together(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->sent = [];

        // somebody is in the middle of writing a ban of this pair (the engine, then the record)
        $lock = \Illuminate\Support\Facades\Cache::lock('live_stream_ban:' . $s->id . ':' . $t->id, 30);
        $this->assertTrue($lock->get());
        try {
            Sanctum::actingAs($host);
            $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertStatus(409);
            $this->kick($host, $s, $t, ['minutes' => 5])->assertStatus(502);
            $this->assertSame([], $this->unbans(), 'the lift waited for the ban and gave up: it did not run');
            $this->assertSame([], $this->bans());
        } finally {
            $lock->release();
        }

        Sanctum::actingAs($host);
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertOk();
        $this->assertCount(1, $this->unbans());
    }

    public function test_a_host_lifting_his_ban_with_nothing_else_holding_him_is_ok_when_no_reban_is_needed(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();

        $this->postsFail = true;
        Sanctum::actingAs($host);
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertOk();
    }

    // ---- a shorter kick never shortens what the list and the next reban say ----

    public function test_a_short_kick_after_a_long_one_leaves_the_long_one_in_the_list_and_in_the_reban(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->watch($s, $t);
        $this->kick($host, $s, $t, ['minutes' => 1440])->assertOk();
        $this->kick($host, $s, $t, ['minutes' => 10])->assertOk();

        Sanctum::actingAs($host);
        $row = $this->getJson('/api/live/streams/' . $s->id . '/bans')->assertOk()->json('data.0');
        $left = \Illuminate\Support\Carbon::parse($row['expires_at'])->timestamp - time();
        $this->assertGreaterThan(86000, $left, 'the list says what the engine holds: a day, not ten minutes');

        // the panel's ban comes and goes: the host's day is what is sent again
        $this->watch($s, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->sent = [];
        $this->lift($t, false, [StreamBans::ENTER_STREAMS]);
        $rebans = array_values(array_filter($this->bans(), fn ($b) => (string) ($b['body']['room_name'] ?? '') === (string) $s->id));
        $this->assertCount(1, $rebans);
        $this->assertGreaterThan(80000, (int) $rebans[0]['body']['duration'], 'a day, not the ten minutes of the later kick');
    }

    public function test_a_lift_that_arrives_while_a_ban_is_on_its_way_to_the_engine_has_to_wait_for_it(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->watch($s, $t);
        $arrived = null;
        $this->whileBanning = function () use ($s, $t, &$arrived): void {
            // the lift of somebody else comes now: the pair is held by the ban being written
            $lock = \Illuminate\Support\Facades\Cache::lock('live_stream_ban:' . $s->id . ':' . $t->id, 5);
            $arrived = $lock->get();
            if ($arrived) {
                $lock->release();
            }
        };

        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);

        $this->assertFalse($arrived, 'the pair is locked from the engine call to its record');
        $this->assertNotNull(DB::table('f_live__stream_bans')->where(['stream_id' => $s->id, 'user_id' => $t->id, 'source' => 'panel'])->first());
    }


    private function lastFor($s): ?string
    {
        $last = null;
        foreach ($this->sent as $r) {
            if (str_ends_with($r['url'], '/rooms/ban') && ($r['method'] === 'DELETE' || (string) ($r['body']['room_name'] ?? '') === (string) $s->id)) { $last = $r['method']; }
        }
        return $last;
    }

    // Q1: the panel's lift is not under the lock: it lands between a host ban's POST and its record
    public function test_Q1_panel_lift_racing_a_host_ban(): void
    {
        $host = $this->user(); $s = $this->stream($host); $t = $this->user();
        $this->watch($s, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->fakeNotifier()->shouldReceive('deliver')->andReturn([]);
        $fired = false; $this->sent = [];
        Http::fake(function ($request) use (&$fired, $t) {
            $this->sent[] = ['method' => $request->method(), 'url' => $request->url(), 'body' => $request->data()];
            if ($request->method() === 'POST' && ! $fired) {
                $fired = true;
                $this->liftPanelBans($t);
                \App\Domain\Services\BanLifter::notify($t->id, ['count' => 1, 'full' => false, 'restrictions' => [StreamBans::ENTER_STREAMS]]);
            }
            return Http::response(['ok' => true], 200);
        });
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->assertSame(1, DB::table('f_live__stream_bans')->where('source', 'host')->count());
        $this->assertSame('POST', $this->lastFor($s), 'engine must end holding the host ban');
    }

    // Q2: engine refuses the replacing ban: nothing lost, 502, host row kept, no DELETE
    public function test_Q2_unban_engine_failure_keeps_everything(): void
    {
        $host = $this->user(); $s = $this->stream($host); $t = $this->user();
        $this->watch($s, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->sent = []; $this->postsFail = true;
        Sanctum::actingAs($host);
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertStatus(502);
        $this->assertCount(0, $this->unbans());
        $this->assertSame(1, DB::table('f_live__stream_bans')->where('source', 'host')->count());
        $this->postsFail = false; $this->sent = [];
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertOk();
        $this->assertCount(0, $this->unbans());
        $b = $this->bans();
        $this->assertCount(1, $b);
        $this->assertGreaterThan(80000, (int) $b[0]['body']['duration']);
        $this->assertSame(0, DB::table('f_live__stream_bans')->where('source', 'host')->count());
    }

    // Q3: host only: unban lifts at the engine (DELETE), no POST
    public function test_Q3_unban_host_only_is_a_delete(): void
    {
        $host = $this->user(); $s = $this->stream($host); $t = $this->user();
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->sent = []; Sanctum::actingAs($host);
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertOk();
        $this->assertCount(1, $this->unbans());
        $this->assertCount(0, $this->bans());
        $this->assertSame(0, DB::table('f_live__stream_bans')->count());
    }

    // Q4: a held lock: kick 502, unban 409, nothing sent; and a failed kick frees the lock
    public function test_Q4_lock_held_refuses_and_failed_engine_frees_lock(): void
    {
        $host = $this->user(); $s = $this->stream($host); $t = $this->user();
        $lock = \Illuminate\Support\Facades\Cache::lock('live_stream_ban:' . $s->id . ':' . $t->id, 30);
        $this->assertTrue($lock->get());
        $this->sent = [];
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertStatus(502);
        Sanctum::actingAs($host);
        $this->deleteJson('/api/live/streams/' . $s->id . '/bans/' . $t->id)->assertStatus(409);
        $this->assertCount(0, $this->sent);
        $lock->release();
        $this->postsFail = true;
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertStatus(502);
        $this->postsFail = false;
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
    }

    // Q5: two kicks racing (short inside long): the long one stays
    public function test_Q5_kick_racing_kick_keeps_the_long_one(): void
    {
        $host = $this->user(); $s = $this->stream($host); $t = $this->user();
        $fired = false; $inner = null;
        Http::fake(function ($request) use (&$fired, &$inner, $host, $s, $t) {
            $this->sent[] = ['method' => $request->method(), 'url' => $request->url(), 'body' => $request->data()];
            if ($request->method() === 'POST' && ! $fired) {
                $fired = true;
                $inner = $this->kick($host, $s, $t, ['minutes' => 10])->getStatusCode();
            }
            return Http::response(['ok' => true], 200);
        });
        $this->kick($host, $s, $t, ['minutes' => 1440])->assertOk();
        $this->assertNotSame(200, $inner, 'the nested kick must wait or be refused, not slip in');
        $row = DB::table('f_live__stream_bans')->where('stream_id', $s->id)->first();
        $this->assertGreaterThan(86000, \Illuminate\Support\Carbon::parse($row->expires_at)->timestamp - time());
    }

    // Q6: the account lift is not under the lock either
    public function test_Q6_account_lift_racing_a_host_ban(): void
    {
        $host = $this->user(); $s = $this->stream($host); $t = $this->user();
        $this->fakeNotifier()->shouldReceive('deliver')->andReturn([]);
        $fired = false; $this->sent = [];
        Http::fake(function ($request) use (&$fired, $t) {
            $this->sent[] = ['method' => $request->method(), 'url' => $request->url(), 'body' => $request->data()];
            if ($request->method() === 'POST' && ! $fired) {
                $fired = true;
                \App\Domain\Services\BanLifter::notify($t->id, ['count' => 1, 'full' => true, 'restrictions' => []]);
            }
            return Http::response(['ok' => true], 200);
        });
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertOk();
        $this->assertSame('POST', $this->lastFor($s), json_encode(array_map(fn ($r) => [$r['method'], substr($r['url'], -12), $r['body']['room_name'] ?? null], $this->sent)));
    }

    public function test_a_ban_the_engine_refuses_leaves_no_row_and_no_list_entry(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();

        $this->postsFail = true;
        $this->kick($host, $s, $t, ['type' => 'ban'])->assertStatus(502);

        $this->assertSame(0, DB::table('f_live__stream_bans')->count(), 'the row written before the engine was asked is taken away again');
        $this->postsFail = false;
        Sanctum::actingAs($host);
        $this->assertSame([], $this->getJson('/api/live/streams/' . $s->id . '/bans')->assertOk()->json('data'));
    }

    public function test_the_lift_of_the_panels_ban_waits_for_a_ban_of_the_pair_that_is_on_its_way(): void
    {
        $host = $this->user();
        $s = $this->stream($host);
        $t = $this->user();
        $this->watch($s, $t);
        $this->applyPanelBan($t, ['duration' => '1d', 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        $this->fakeNotifier()->shouldReceive('deliver')->andReturn([]);
        $this->sent = [];

        $lock = \Illuminate\Support\Facades\Cache::lock('live_stream_ban:' . $s->id . ':' . $t->id, 30);
        $this->assertTrue($lock->get());
        try {
            $this->liftPanelBans($t);
            \App\Domain\Services\BanLifter::notify($t->id, ['count' => 1, 'full' => false, 'restrictions' => [StreamBans::ENTER_STREAMS]]);
        } finally {
            $lock->release();
        }

        $this->assertSame([], $this->unbans(), 'the lift did not run while the pair was being written');
        $this->assertSame(1, DB::table('f_live__stream_bans')->where('source', 'panel')->count(), 'the panel row stays: the sweep lifts it later');
    }
}
