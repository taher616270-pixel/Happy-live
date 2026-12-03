<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Repositories\RoomBlacklistRepository;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Tests\TestCase;

/**
 * Owner rule 11-29 (tracker 144 / 154): a KICK takes the person out at once and he cannot come back for N minutes (N goes to the engine
 * with the order: POST /rooms/ban with `duration`); a BAN takes him out at once and he cannot come back until it is lifted (the same call
 * without a duration, unbanned by DELETE /rooms/ban). The engine's "remove participant" is never the kick. Kick protection (VIP 9) and ban
 * protection (VIP 15) keep refusing.
 */
class RoomKickMinutesTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->fakeStreamEngine();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    protected function tearDown(): void
    {
        VoiceRoomsServiceProvider::registerFeatureCalls();
        parent::tearDown();
    }

    private function bans(): RoomBlacklistRepository
    {
        return app(RoomBlacklistRepository::class);
    }

    /** @return array{0: User, 1: User, 2: int} owner, target (in the room), room id */
    private function roomWithTarget(): array
    {
        $owner = User::factory()->create();
        $target = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        foreach ([$owner, $target] as $u) {
            DB::table('room_visitors')->insertOrIgnore(['room_id' => $roomId, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $target->forceFill(['now_room_uid' => $owner->id])->save();

        return [$owner, $target, $roomId];
    }

    /** the engine calls so far: [method, path, body] */
    private function engineCalls(): array
    {
        return Http::recorded()
            ->map(fn (array $pair) => [$pair[0]->method(), parse_url($pair[0]->url(), PHP_URL_PATH), $pair[0]->data()])
            ->filter(fn (array $c) => str_contains($c[1], '/rooms/'))
            ->values()
            ->all();
    }

    private function bansSent(): array
    {
        return array_values(array_filter($this->engineCalls(), fn (array $c) => $c[0] === 'POST' && str_ends_with($c[1], '/rooms/ban')));
    }

    private function removeParticipantCalls(): array
    {
        return array_values(array_filter($this->engineCalls(), fn (array $c) => $c[0] === 'DELETE' && str_contains($c[1], '/participants/')));
    }

    private function protect(array $userIds, int $kind): void
    {
        FeatureCalls::register('vip.privilege_has', 'vip', fn ($user, $k): bool => in_array((int) ($user instanceof User ? $user->id : $user), $userIds, true) && (int) $k === $kind);
    }

    public function test_a_kick_goes_to_the_engine_as_a_timed_room_ban_with_the_minutes_and_is_not_a_remove_participant(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 7])->assertOk();

        $bans = $this->bansSent();
        $this->assertCount(1, $bans);
        $this->assertSame((string) $target->id, (string) $bans[0][2]['identity']);
        $this->assertSame((string) $roomId, (string) $bans[0][2]['room_name']);
        $this->assertSame(420, (int) $bans[0][2]['duration'], 'minutes * 60 go to the engine with the order');
        $this->assertSame([], $this->removeParticipantCalls(), 'remove participant lets him walk back in: it is not the kick');
        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $roomId)->where('user_id', $target->id)->count());
        $this->assertSame(0, (int) User::find($target->id)->now_room_uid);
        $this->assertEqualsWithDelta(420, (int) $this->bans()->getTimeRemaining($roomId, $target->id), 5, 'our own token mint keeps him out for the same time');
    }

    public function test_a_kick_without_minutes_uses_the_default_five(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id])->assertOk();

        $this->assertSame(300, (int) $this->bansSent()[0][2]['duration']);
    }

    public function test_a_ban_goes_to_the_engine_with_no_duration(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertOk();

        $bans = $this->bansSent();
        $this->assertCount(1, $bans);
        $this->assertSame((string) $roomId, (string) $bans[0][2]['room_name']);
        $this->assertArrayNotHasKey('duration', $bans[0][2], 'a ban has no end');
        $this->assertSame([], $this->removeParticipantCalls());
        $this->assertTrue($this->bans()->isPermanentBan($roomId, $target->id));
    }

    public function test_a_shorter_kick_does_not_shorten_the_ban_that_stands_in_the_engine(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertOk();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertOk();

        $this->assertSame([], $this->bansSent(), 'the engine is not told the shorter time');
        $this->assertCount(1, $this->removeParticipantCalls(), 'but he is taken out of the room all the same');
        $this->assertTrue($this->bans()->isPermanentBan($roomId, $target->id));
    }

    public function test_when_the_engine_does_not_take_the_ban_he_is_still_put_out_the_old_way(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Http::swap(new \Illuminate\Http\Client\Factory()); // a second fake() would keep the first stub, which answers 200
        Http::fake(function (Request $r) {
            return str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/rooms/ban') ? Http::response(['error' => 'down'], 500) : Http::response(['ok' => true], 200);
        });
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertOk();

        $this->assertCount(1, $this->removeParticipantCalls(), 'the fallback: out now, and our token mint refuses him for the five minutes');
        $this->assertTrue($this->bans()->isBlacklisted($roomId, $target->id));
    }

    public function test_kick_protection_refuses_the_kick_and_the_engine_hears_nothing(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        $this->protect([$target->id], 9);
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertStatus(422);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertStatus(422);

        $this->assertSame([], $this->bansSent());
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));
        $this->assertSame(1, DB::table('room_visitors')->where('room_id', $roomId)->where('user_id', $target->id)->count());
    }

    public function test_ban_protection_refuses_the_ban_and_add_block_but_not_a_kick(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        $this->protect([$target->id], 15);
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertStatus(422);
        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertStatus(422);
        $this->assertSame([], $this->bansSent());
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertOk();
        $this->assertCount(1, $this->bansSent(), 'the type-15 holder is protected from the ban, not from the kick');
    }

    public function test_add_block_puts_him_out_at_once_and_bans_him_in_the_engine_until_it_is_lifted(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertOk();

        $bans = $this->bansSent();
        $this->assertCount(1, $bans);
        $this->assertSame((string) $roomId, (string) $bans[0][2]['room_name']);
        $this->assertArrayNotHasKey('duration', $bans[0][2]);
        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $roomId)->where('user_id', $target->id)->count(), 'out at once, not at the next resync');
        $this->assertSame(0, (int) User::find($target->id)->now_room_uid);
    }

    public function test_add_block_with_seconds_sends_them_to_the_engine(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $target->id, 'duration' => 600])->assertOk();

        $this->assertSame(600, (int) $this->bansSent()[0][2]['duration']);
    }

    public function test_remove_block_lifts_the_engine_ban_of_that_room(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertOk();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertOk();

        $lifts = array_values(array_filter($this->engineCalls(), fn (array $c) => $c[0] === 'DELETE' && str_ends_with($c[1], '/rooms/ban')));
        $this->assertCount(1, $lifts);
        $this->assertSame((string) $target->id, (string) $lifts[0][2]['identity']);
        $this->assertSame((string) $roomId, (string) $lifts[0][2]['room_name']);
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));
    }

    private function engineBanFails(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return str_ends_with($path, '/rooms/ban') ? Http::response(['error' => 'down'], 500) : Http::response(['token' => 'qa-token', 'ok' => true], 200);
        });
    }

    public function test_when_the_engine_ban_fails_the_kicked_and_the_banned_get_no_token_for_that_room_and_the_owner_does(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        $banned = User::factory()->create();
        DB::table('room_visitors')->insertOrIgnore(['room_id' => $roomId, 'user_id' => $banned->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->engineBanFails();
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertOk();
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $banned->id, 'type' => 'ban'])->assertOk();

        $this->mintStreamToken($target, $roomId)->assertStatus(403)->assertJsonPath('data.code', 'user_banned');
        $this->mintStreamToken($banned, $roomId)->assertStatus(403)->assertJsonPath('data.code', 'user_banned');
        $this->bans()->addBan($roomId, $owner->id, $owner->id, null, 'a stray row on the owner');
        $this->assertNotSame(403, $this->mintStreamToken($owner, $roomId)->getStatusCode(), 'the owner is never refused, even with a row of his own on the list');
    }

    public function test_the_kicked_gets_a_token_again_when_his_minutes_are_over_and_an_other_room_was_never_closed_to_him(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        $other = $this->roomOwnedBy(User::factory()->create());
        $this->engineBanFails();
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertOk();
        $this->mintStreamToken($target, $roomId)->assertStatus(403);
        $this->assertNotSame(403, $this->mintStreamToken($target, $other)->getStatusCode());

        DB::table('room_blacklist')->where('room_id', $roomId)->where('user_id', $target->id)->update(['expires_at' => now()->subMinute()]);

        $this->assertNotSame(403, $this->mintStreamToken($target, $roomId)->getStatusCode(), 'the minutes are over');
    }

    public function test_a_kick_longer_than_24_hours_is_cut_to_24_hours_in_the_engine_too(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 99999])->assertOk();

        $this->assertSame(86400, (int) $this->bansSent()[0][2]['duration']);
    }
}
