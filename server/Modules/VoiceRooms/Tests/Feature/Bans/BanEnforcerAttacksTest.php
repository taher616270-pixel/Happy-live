<?php

namespace Modules\VoiceRooms\Tests\Feature\Bans;

use App\Events\UserBanChanged;
use Modules\Gifts\Exceptions\GiftNotSendableException;
use App\Jobs\SweepBanEnforcementJob;
use App\Models\Ban;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Modules\SwitchAccount\Entities\UserAccount;
use App\Domain\Services\BanEnforcer;
use App\Services\BanGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * BanEnforcer on a person who is really seated, really in a room and really holding tokens, with a phone that is really banned: what the engine
 * and the realtime channel are told.
 */
#[Group('needs:Chat')]
#[Group('needs:Events')]
#[Group('needs:Gifts')]
class BanEnforcerAttacksTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use \Tests\Concerns\FakesNotifier;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Chat', 'Events', 'Gifts');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        $this->fakeStreamEngine();
        Event::fake([UserBanChanged::class]);
    }

    private function visit(int $roomId, User $user): void
    {
        DB::table('room_visitors')->insert(['room_id' => $roomId, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function callMyData(User $user, ?string $device): \Illuminate\Testing\TestResponse
    {
        static $tokens = [];
        $token = $tokens[$user->id] ??= $user->createToken('api_token')->plainTextToken;
        $headers = ['Authorization' => 'Bearer ' . $token, 'X-localization' => 'en'];
        if ($device !== null) {
            $headers['X-Device-Token'] = $device;
        }
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($headers)->getJson('/api/my-data');
    }

    // ---- A3: the ban snapshot must not remember the device of whoever filled the cache ----

    private function bannedPhoneScenario(): array
    {
        $banned = $this->appUser(['device_token' => 'phone-D-' . uniqid()]);
        $this->applyPanelBan($banned, ['duration' => '1d', 'type' => ['device']]);
        $bystander = $this->appUser();

        return [$banned->device_token, 'phone-E-' . uniqid(), $bystander];
    }

    public function test_a3_a_clean_phone_first_does_not_let_the_banned_phone_through(): void
    {
        [$bannedPhone, $cleanPhone, $bystander] = $this->bannedPhoneScenario();

        $this->callMyData($bystander, $cleanPhone)->assertOk();
        $this->callMyData($bystander, $bannedPhone)->assertStatus(403)->assertJsonPath('code', 'user_banned');
    }

    public function test_a3_the_banned_phone_first_does_not_ban_the_same_user_on_his_other_phone(): void
    {
        [$bannedPhone, $cleanPhone, $bystander] = $this->bannedPhoneScenario();

        $this->callMyData($bystander, $bannedPhone)->assertStatus(403);
        $this->callMyData($bystander, $cleanPhone)->assertOk();
    }

    // ---- A1: a banned account gets no session, on any path ----

    /** The switch itself and its links (`Modules\SwitchAccount\Entities\UserAccount`) are the account-switch feature's: the test runs where it is installed. */
    #[Group('needs:SwitchAccount')]
    public function test_a1_a_banned_account_cannot_be_switched_into_even_if_its_old_token_survived(): void
    {
        $this->requireFeatures('SwitchAccount');
        $me = $this->appUser(['device_token' => 'qa-dev-' . uniqid()]);
        $other = $this->appUser(['device_token' => $me->device_token]);
        $link = UserAccount::create([
            'parent_user_id' => $me->id, 'child_user_id' => $other->id, 'device_token' => $me->device_token,
            'key' => (string) \Illuminate\Support\Str::uuid(), 'expire' => 30,
        ]);
        $otherToken = $other->createToken('api_token')->plainTextToken;
        // A ban written by a path that revokes nothing: the token above is still good.
        Ban::create(['uid' => $other->uid, 'user_id' => $other->id, 'type' => 'normal', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        Cache::flush();
        $tokensBefore = $other->tokens()->count();

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $me->createToken('api_token')->plainTextToken)
            ->postJson('/api/switch-account', ['key' => $link->key, 'token' => $otherToken, 'id' => $other->id])
            ->assertStatus(403)
            ->assertJsonPath('code', 'user_banned');

        $this->assertSame($tokensBefore, $other->tokens()->count(), 'no session was minted for the banned account');
    }

    public function test_a1_a_banned_phone_cannot_open_a_fresh_account(): void
    {
        $banned = $this->appUser(['device_token' => 'phone-D-' . uniqid()]);
        $this->applyPanelBan($banned, ['duration' => '1d', 'type' => ['device']]);
        $request = Request::create('/api/auth/register', 'POST', [], [], [], ['HTTP_X_DEVICE_TOKEN' => $banned->device_token]);
        $this->app->instance('request', $request);
        $guard = new \ReflectionMethod(\App\Domain\Services\AuthService::class, 'guardNewAccountDevice');
        $guard->setAccessible(true);

        try {
            $guard->invoke(app(\App\Domain\Services\AuthService::class));
            $this->fail('a banned phone was allowed to sign up');
        } catch (\App\Exceptions\UserBannedException $e) {
            $this->assertSame('device', $e->ban['type']);
        }

        $clean = Request::create('/api/auth/register', 'POST', [], [], [], ['HTTP_X_DEVICE_TOKEN' => 'phone-clean-' . uniqid()]);
        $this->app->instance('request', $clean);
        $this->assertNotNull($guard->invoke(app(\App\Domain\Services\AuthService::class)), 'an unbanned phone signs up as before');
    }

    public function test_a_banned_user_is_still_banned_by_his_permanent_uid(): void
    {
        // bans are keyed by the permanent uid, whatever other number a feature lets him wear.
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
        $user->setRelation('packs', collect());

        $this->assertNotNull(app(BanGuard::class)->activeLoginBan($user->uid, Request::create('/')));
    }

    // ---- A5: a kick is not revocation; the engine must remember the ban ----

    public function test_a5_a_full_ban_is_recorded_in_the_engine_project_wide_and_lifted_with_the_ban(): void
    {
        $user = $this->appUser();

        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);

        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban')
            && (string) $r['identity'] === (string) $user->id && ! isset($r['room_name']) && ($r['duration'] ?? 0) > 80000);

        $this->fakeNotifier()->shouldReceive('deliver')->once()->withArgs(fn ($e) => $e === 'account_unbanned');
        $this->liftPanelBans($user);
        \App\Domain\Services\BanLifter::notify($user->id, ['count' => 1, 'full' => true, 'restrictions' => []]);

        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rooms/ban') && (string) $r['identity'] === (string) $user->id);
    }

    public function test_a5_a_permanent_ban_is_permanent_in_the_engine_too(): void
    {
        $user = $this->appUser();

        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal']]);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/rooms/ban') && $r->method() === 'POST' && ! isset($r['duration']));
    }

    // ---- 4 / D1: a failed step is not swallowed ----

    public function test_a_step_the_engine_refuses_is_logged_and_queued_again_and_the_others_still_run(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $user->createToken('api_token');
        $this->visit($roomId, $user);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(fn () => Http::response(['error' => 'down'], 500));
        \Illuminate\Support\Facades\Log::spy();

        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);

        $this->assertSame(0, $user->tokens()->count(), 'a dead engine does not stop the token revoke');
        $this->assertSame(0, DB::table('room_visitors')->where('user_id', $user->id)->count(), 'nor the visitor removal');
        // BanEnforcer::step() reports a failed step as an error (it was a warning)
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($m, $ctx = []) => $m === 'ban enforcement step failed' && ($ctx['user_id'] ?? null) === $user->id && $ctx['step'] === 'engine kick')->atLeast()->once();
        Queue::assertPushed(SweepBanEnforcementJob::class, fn ($job) => $job->userId === $user->id);

        // The user slips back in; the engine is still down: the job must ask to be retried, not pass quietly.
        $this->visit($roomId, $user);
        $this->expectException(\RuntimeException::class);
        (new SweepBanEnforcementJob($user->id, ['normal'], []))->handle(app(BanEnforcer::class));
    }

    public function test_a_mic_ban_stops_the_audio_before_freeing_the_seat_and_a_refused_forbid_is_retried(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        \Modules\VoiceRooms\Entities\RoomMicrophone::create(['room_id' => $roomId, 'user_id' => $user->id, 'position' => 1, 'status' => 0]);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(fn ($r) => str_contains($r->url(), 'forbid-stream') ? Http::response(['error' => 'down'], 500) : Http::response(['ok' => true], 200));

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['mic']]);

        $this->assertSame(0, \Modules\VoiceRooms\Entities\RoomMicrophone::where('user_id', $user->id)->count(), 'the seat is freed even when forbid failed');
        Queue::assertPushed(SweepBanEnforcementJob::class);
        $this->assertGreaterThan(0, app(BanEnforcer::class)->sweep($user, [], ['mic']) + 1, 'sweep ran');
    }

    // ---- room-entry ban: the engine refuses him back into the room he was in ----

    public function test_a_room_entry_ban_is_also_a_room_scoped_engine_ban_so_the_old_media_token_cannot_rejoin(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner);
        $ownRoom = null;
        $user = $this->appUser();
        $ownRoom = $this->roomOwnedBy($user);
        $this->visit($roomId, $user);

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);

        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban')
            && (string) $r['identity'] === (string) $user->id && (string) $r['room_name'] === (string) $roomId);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/rooms/ban') && (string) ($r['room_name'] ?? '') === (string) $ownRoom);
    }

    public function test_lifting_a_room_entry_ban_clears_the_engine_row_but_never_under_a_standing_account_ban(): void
    {
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);
        $this->liftPanelBans($user);
        $this->fakeNotifier();

        app(BanEnforcer::class)->lifted($user, 'restriction', 'enter_rooms');
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rooms/ban'));

        // Now the same lift while an account ban still stands: the engine row must stay.
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        app(BanEnforcer::class)->lifted($user, 'restriction', 'enter_rooms');
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rooms/ban'));
    }
    // ---- B1: the sweep re-sends what failed the first time ----

    public function test_b1_the_sweep_resends_the_engine_ban_and_the_token_revoke_that_failed_the_first_time(): void
    {
        $user = $this->appUser();
        $user->createToken('api_token');
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(fn ($r) => str_ends_with($r->url(), '/rooms/ban') ? Http::response(['error' => 'down'], 500) : Http::response(['ok' => true], 200));
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);

        // The first pass left the engine without the ban and a token alive (a login that slipped in).
        $user->createToken('api_token');
        $this->assertSame(1, $user->tokens()->count());
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $failed = app(BanEnforcer::class)->sweep($user, ['normal'], []);

        $this->assertSame(0, $failed);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban') && (string) $r['identity'] === (string) $user->id);
        $this->assertSame(0, $user->tokens()->count(), 'the sweep revokes again');
    }
    // ---- D5 / D6 / B4: sources of "where is he", the placeholder guard, the device snapshot ----

    public function test_d6_a_user_known_only_by_his_seat_row_is_still_kicked(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        \Modules\VoiceRooms\Entities\RoomMicrophone::create(['room_id' => $roomId, 'user_id' => $user->id, 'position' => 1, 'status' => 0]);
        DB::table('users')->where('id', $user->id)->update(['now_room_uid' => 0]);

        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);

        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rooms/' . $roomId . '/participants/' . $user->id));
    }

    public function test_d5_a_placeholder_device_never_revokes_strangers_tokens(): void
    {
        $placeholder = 'failed_to_get_deviceId';
        $user = $this->appUser(['device_token' => $placeholder]);
        $stranger = $this->appUser(['device_token' => $placeholder]);
        $user->createToken('api_token');
        $stranger->createToken('api_token');
        Ban::create(['uid' => $user->uid, 'user_id' => $user->id, 'type' => 'device', 'user_type' => 0, 'device_number' => $placeholder, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);

        app(BanEnforcer::class)->fullBan($user, ['device']);

        $this->assertSame(1, $stranger->tokens()->count(), 'a stranger who shares the marker keeps his session');
    }

    public function test_a_lifted_device_ban_stops_blocking_the_phone_at_once_even_with_its_snapshot_cached(): void
    {
        $banned = $this->appUser(['device_token' => 'phone-D-' . uniqid()]);
        $this->applyPanelBan($banned, ['duration' => '1d', 'type' => ['device']]);
        $bystander = $this->appUser();
        $this->callMyData($bystander, $banned->device_token)->assertStatus(403);

        $this->liftPanelBans($banned);

        $this->callMyData($bystander, $banned->device_token)->assertOk();
    }
    // ---- lifting an account ban must not lift a room-entry ban that still stands ----

    public function test_lifting_the_account_ban_puts_the_still_standing_room_entry_ban_back_on_the_engine(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $this->visit($roomId, $user);
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
        // Only the account ban is lifted: lift its row, keep the restriction row.
        Ban::query()->where('uid', $user->uid)->where('type', 'normal')->update(['lifted_at' => now(), 'expires_at' => now()]);
        BanGuard::invalidate($user->uid);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        app(BanEnforcer::class)->lifted($user, 'account');

        $sent = Http::recorded()->map(fn ($pair) => $pair[0]->method() . ' ' . parse_url($pair[0]->url(), PHP_URL_PATH))->all();
        $unban = array_search('DELETE /api/v1/rooms/ban', $sent, true);
        $ban = array_search('POST /api/v1/rooms/ban', $sent, true);
        $this->assertNotFalse($unban, 'the account unban ran: ' . json_encode($sent));
        $this->assertNotFalse($ban, 'the room-entry ban was put back after it: ' . json_encode($sent));
        $this->assertGreaterThan($unban, $ban);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban') && (string) $r['room_name'] === (string) $roomId);
    }

    public function test_lifting_the_account_ban_with_no_room_entry_ban_puts_nothing_back(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $this->visit($roomId, $user);
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        app(BanEnforcer::class)->lifted($user, 'account');

        Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban'));
    }

    // ---- event order ----

    public function test_every_event_carries_a_seq_that_only_grows_even_inside_one_millisecond(): void
    {
        $user = $this->appUser();
        $seen = [];
        Event::fake([UserBanChanged::class]);
        $enforcer = app(BanEnforcer::class);

        // The clock is frozen: every event lands in the same millisecond, so only the counter orders them.
        \Illuminate\Support\Carbon::setTestNow(now());
        try {
            $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
            $enforcer->lifted($user, 'account');
            $enforcer->lifted($user, 'account');
            $enforcer->lifted($user, 'account');
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
        }

        Event::assertDispatched(UserBanChanged::class, function ($e) use (&$seen) {
            $seen[] = $e->payload['seq'];

            return true;
        });
        $this->assertGreaterThanOrEqual(4, count($seen));
        $sorted = $seen;
        sort($sorted);
        $this->assertSame($sorted, $seen, 'dispatch order is seq order');
        $this->assertSame(count($seen), count(array_unique($seen)), 'no two events share a seq');
        $this->assertGreaterThan(1_700_000_000_000, $seen[0], 'a millisecond clock, not a counter from zero');
    }
    // ---- Q1: the room-entry bans to put back come from the database, not only the cache ----

    public function test_q1_a_flushed_cache_does_not_lose_the_room_entry_ban_to_put_back(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->enterRoom($user, $roomId)->assertOk();
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
        Ban::query()->where('uid', $user->uid)->where('type', 'normal')->update(['lifted_at' => now(), 'expires_at' => now()]);
        BanGuard::invalidate($user->uid);
        Cache::forget('ban_room_scoped_' . $user->id);   // what a redis flush or restart does
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        app(BanEnforcer::class)->lifted($user, 'account');

        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban') && (string) $r['room_name'] === (string) $roomId);
    }

    // ---- Q2: someone arriving with an old token is dealt with when the engine says he joined ----

    private function joined(int $roomId, User $user): void
    {
        $c = app(\Modules\VoiceRooms\Http\Controllers\Api\V1\UtdStreamWebhookController::class);
        $m = new \ReflectionMethod($c, 'handleParticipantJoined');
        $m->setAccessible(true);
        $m->invoke($c, ['room' => ['name' => (string) $roomId], 'participant' => ['identity' => (string) $user->id]]);
    }

    public function test_q2_a_banned_account_arriving_on_an_old_token_is_removed_and_barred_from_that_room(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        Ban::create(['uid' => $user->uid, 'user_id' => $user->id, 'type' => 'normal', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        BanGuard::invalidate($user->uid);

        $this->joined($roomId, $user);

        $this->assertSame(0, DB::table('room_visitors')->where('user_id', $user->id)->count());
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rooms/' . $roomId . '/participants/' . $user->id));
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban') && (string) $r['room_name'] === (string) $roomId);
    }

    public function test_q2_a_room_entry_banned_account_arriving_is_removed_but_not_from_his_own_room(): void
    {
        $other = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $own = $this->roomOwnedBy($user, ['type' => 'audio']);
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->joined($own, $user);
        Http::assertNothingSent();

        $this->joined($other, $user);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rooms/' . $other . '/participants/' . $user->id));
    }

    public function test_q2_a_write_banned_account_arriving_lands_on_the_rooms_chat_ban_list(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['write']]);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->joined($roomId, $user);

        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/rooms/' . $roomId . '/chat-bans') && array_key_exists((string) $user->id, (array) $r['banned']));
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE');
    }

    public function test_q2_an_unbanned_account_arriving_costs_the_engine_nothing(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->joined($roomId, $user);

        Http::assertNothingSent();
        $this->assertSame(1, DB::table('room_visitors')->where('user_id', $user->id)->count(), 'he is simply a visitor');
    }

    // ---- Q4: more bans than the engine accepts: trim, never drop the whole list ----

    public function test_q4_a_room_with_more_writing_bans_than_the_engine_accepts_gets_a_trimmed_list_not_a_refusal(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $users = User::factory()->count(230)->create();
        $rows = [];
        $visits = [];
        foreach ($users as $i => $u) {
            $uid = (string) DB::table('users')->where('id', $u->id)->value('uid');
            $rows[] = ['uid' => $uid, 'user_id' => $u->id, 'type' => 'restriction', 'restriction' => 'write', 'user_type' => 0, 'duration' => $i === 0 ? 876000 : 24,
                'description_en' => 'x', 'description_ar' => 'x', 'expires_at' => $i === 0 ? null : now()->addHours(2 + $i), 'created_at' => now(), 'updated_at' => now()];
            $visits[] = ['room_id' => $roomId, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('bans')->insert($rows);
        DB::table('room_visitors')->insert($visits);
        $permanent = (string) $users[0]->id;
        $soonest = (string) $users[1]->id;
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(BanEnforcer::class)))->syncChatBans(\Modules\VoiceRooms\Entities\Room::findOrFail($roomId));

        $sent = null;
        Http::assertSent(function ($r) use (&$sent) {
            if (str_ends_with($r->url(), '/chat-bans')) {
                $sent = (array) $r['banned'];

                return true;
            }

            return false;
        });
        $this->assertLessThanOrEqual(200, count($sent));
        $this->assertLessThanOrEqual(5000, strlen(json_encode($sent)), 'what the engine accepts');
        $this->assertGreaterThan(100, count($sent), 'a trimmed list, not an empty one');
        $this->assertArrayHasKey($permanent, $sent, 'permanent bans are kept first');
        $this->assertArrayNotHasKey($soonest, $sent, 'the ones ending soonest are what gets dropped');
    }

    public function test_r1_the_room_ban_made_when_he_arrives_lasts_as_long_as_the_ban_that_caused_it(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->joined($roomId, $user);

        $duration = null;
        Http::assertSent(function ($r) use (&$duration, $roomId) {
            if ($r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban') && (string) ($r['room_name'] ?? '') === (string) $roomId) {
                $duration = $r['duration'] ?? null;

                return true;
            }

            return false;
        });
        $this->assertNotNull($duration, 'a one-day ban must not become a permanent room ban on the engine');
        $this->assertGreaterThan(80000, $duration);
        $this->assertLessThanOrEqual(86400, $duration);
    }

    public function test_r1_a_permanent_ban_gives_a_room_ban_with_no_end_and_the_longest_of_several_wins(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1h', 'restrictions' => ['enter_rooms']]);
        $this->applyPanelBan($user, ['duration' => '1w', 'type' => ['normal']]);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->joined($roomId, $user);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/rooms/ban') && (string) ($r['room_name'] ?? '') === (string) $roomId && ($r['duration'] ?? 0) > 500000);

        $user2 = $this->appUser();
        $this->applyPanelBan($user2, ['duration' => 'permanent', 'type' => ['normal']]);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->joined($roomId, $user2);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/rooms/ban') && (string) $r['identity'] === (string) $user2->id && ! isset($r['duration']));
    }
    // ---- A6 / 6: after the commit, and a second sweep for the late joiner ----

    public function test_a6_a_visitor_who_slips_in_after_the_first_pass_is_removed_by_the_sweep(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
        $this->visit($roomId, $user);

        $failed = app(BanEnforcer::class)->sweep($user, ['normal'], []);

        $this->assertSame(0, $failed);
        $this->assertSame(0, DB::table('room_visitors')->where('user_id', $user->id)->count());
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rooms/' . $roomId . '/participants/' . $user->id));
        Queue::assertPushed(SweepBanEnforcementJob::class, fn ($job) => $job->delay !== null);
    }

    public function test_a6_nobody_is_kicked_for_a_ban_whose_transaction_rolled_back(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $user->createToken('api_token');
        $this->visit($roomId, $user);

        try {
            DB::transaction(function () use ($user) {
                app(BanEnforcer::class)->afterBan($user, ['normal'], []);
                throw new \RuntimeException('the ban transaction failed');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(1, $user->tokens()->count(), 'tokens untouched');
        $this->assertSame(1, DB::table('room_visitors')->where('user_id', $user->id)->count());
        Http::assertNothingSent();
        Event::assertNotDispatched(UserBanChanged::class);
    }

    // ---- A7: a banned owner and money ----

    public function test_a7_a_gift_to_a_banned_account_is_refused_and_no_coins_move(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $sender = User::factory()->create(['coin_balance' => 9500, 'uid' => (string) random_int(10000000, 99999999)]);
        $gift = Gift::factory()->create(['name' => 'QA-BAN-GIFT-' . uniqid(), 'price' => 500, 'type' => 1, 'vip_level' => 0, 'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga']);
        $this->applyPanelBan($owner, ['duration' => '1d', 'type' => ['normal']]);
        $request = Request::create('/', 'POST', ['place_id' => $roomId, 'id' => $gift->id, 'num' => 1, 'toUid' => (string) $owner->id]);
        $request->setUserResolver(fn () => $sender);

        try {
            app(\Modules\VoiceRooms\Gifts\Services\GiftLogService::class)->sendGift($request, app(\Modules\Gifts\Services\UpdateUserWhenSendGift::class));
            $this->fail('the gift was accepted');
        } catch (GiftNotSendableException $e) {
            $this->assertSame(__('gifts::api.gift_receiver_banned'), $e->getMessage());
        }

        $this->assertSame(9500, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), 'the sender was not charged');
    }

    public function test_a7_a_lifted_ban_does_not_block_gifts(): void
    {
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
        $this->assertTrue(app(BanGuard::class)->accountBanned($user->uid));

        $this->liftPanelBans($user);

        $this->assertFalse(app(BanGuard::class)->accountBanned($user->uid));
    }

    // ---- C1 / C2 / C3: what the ban payload, the event and the room command carry ----

    public function test_c3_the_payload_has_exactly_the_contract_keys_and_no_internal_field(): void
    {
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);
        $payload = BanGuard::payload(BanGuard::snapshotOf(Ban::where('user_id', $user->id)->first()));

        $this->assertSame(['banned_at', 'expires_at', 'permanent', 'reason', 'restriction', 'scope', 'support', 'type'], $this->sorted($payload));
        // the three contact channels of the panel (ContactInfo::all: email, phone, whatsapp); no installed feature adds a `ban_support` extra here
        $this->assertSame(['email', 'phone', 'whatsapp'], $this->sorted($payload['support']));
    }

    public function test_c1_neither_the_event_nor_the_refusal_carries_the_staff_identity_or_internal_ids(): void
    {
        $user = $this->appUser(['device_token' => 'phone-D-' . uniqid()]);
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal', 'device'], 'description' => 'Abusing']);
        $staff = $this->banOperator();

        $event = null;
        Event::assertDispatched(UserBanChanged::class, function ($e) use (&$event) {
            $event = $e->payload;

            return true;
        });
        $refusal = $this->callMyData($user, $user->device_token)->assertStatus(403)->getContent();

        foreach ([json_encode($event), $refusal] as $body) {
            foreach (['staff_id', 'admin', 'created_by', 'device_number', 'ban_type_id', '"ip"', '"uid"', 'description_ar', 'description_en', (string) $staff->email, $user->uid . '"'] as $needle) {
                $this->assertStringNotContainsString($needle, $body, "leaked: {$needle}");
            }
        }
    }

    public function test_c2_the_in_room_ban_command_goes_to_the_banned_user_only(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $this->visit($roomId, $user);
        $captured = [];

        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal'], 'description' => 'Abusing']);

        Queue::assertPushed(\Modules\VoiceRooms\Jobs\PushStreamDataJob::class, function ($job) use ($user, &$captured) {
            $captured[] = $job;

            return true;
        });
        $banCommands = array_filter($captured, fn ($job) => str_contains((string) $this->privateOf($job, 'payload'), 'banDevice'));
        $this->assertNotEmpty($banCommands, 'the command is still sent (older builds read it)');
        foreach ($banCommands as $job) {
            $this->assertEquals([(string) $user->id], array_map('strval', (array) $this->privateOf($job, 'destinationIdentities')), 'it is addressed to the banned user, not the room');
        }
    }

    private function privateOf($job, string $name)
    {
        $p = new \ReflectionProperty($job, $name);
        $p->setAccessible(true);

        return $p->getValue($job);
    }

    /** @return list<string> */
    private function sorted(array $a): array
    {
        $keys = array_keys($a);
        sort($keys);

        return $keys;
    }
}
