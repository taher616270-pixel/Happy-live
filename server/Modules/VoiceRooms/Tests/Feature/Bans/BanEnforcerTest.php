<?php

namespace Modules\VoiceRooms\Tests\Feature\Bans;

use App\Events\UserBanChanged;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * A ban must take effect the same second. Someone on a
 * mic or in a room used to stay there until he left the app himself. The engine
 * is faked (Http::fake) and so is the realtime publish (Event::fake), and every
 * ban goes through the real panel action so the test measures what the panel does.
 */
#[Group('needs:Chat')]
#[Group('needs:Events')]
class BanEnforcerTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use \Tests\Concerns\FakesNotifier;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Chat', 'Events');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        $this->fakeStreamEngine();
        Event::fake([UserBanChanged::class]);
    }

    private function seat(int $roomId, $user, int $position = 1): void
    {
        RoomMicrophone::create(['room_id' => $roomId, 'user_id' => $user->id, 'position' => $position, 'status' => 0]);
    }

    private function visit(int $roomId, $user): void
    {
        DB::table('room_visitors')->insert(['room_id' => $roomId, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function assertKicked(int $roomId, $user): void
    {
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rooms/' . $roomId . '/participants/' . $user->id));
    }

    private function eventOf($user, string $type): ?array
    {
        $found = null;
        Event::assertDispatched(UserBanChanged::class, function ($e) use ($user, $type, &$found) {
            if ($e->userId === $user->id && $e->payload['type'] === $type) {
                $found = $e->payload;

                return true;
            }

            return false;
        });

        return $found;
    }

    public function test_an_account_ban_signs_out_clears_the_seat_and_room_and_tells_the_app(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $user->createToken('api_token');
        $this->visit($roomId, $user);
        $this->seat($roomId, $user);

        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal'], 'description' => 'Abusing']);

        $this->assertSame(0, $user->tokens()->count(), 'tokens must be revoked');
        $this->assertSame(0, RoomMicrophone::where('user_id', $user->id)->count(), 'seat must be freed');
        $this->assertSame(0, DB::table('room_visitors')->where('user_id', $user->id)->count());
        $this->assertKicked($roomId, $user);
        $payload = $this->eventOf($user, 'account_banned');
        $this->assertSame('account', $payload['ban']['scope']);
        $this->assertSame('Abusing', $payload['ban']['reason']);
        $this->assertFalse($payload['ban']['permanent']);
    }

    /**
     * The rooms' enter_room takes audio rooms only (a live broadcast is the live feature's, with its own viewers and its own ban hooks: feature-live
     * LiveBanKicksFromTheEngineTest). What stays the rooms': a visitor known only by the room marker enter_room wrote, before the engine's webhook
     * wrote his visitor row, is still kicked from that room, and only from it.
     */
    public function test_a_room_visitor_found_only_through_the_room_marker_is_kicked(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $otherRoom = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->enterRoom($user, $roomId)->assertOk();
        DB::table('room_visitors')->where('user_id', $user->id)->delete();
        $this->assertNotSame(0, (int) DB::table('users')->where('id', $user->id)->value('now_room_uid'));

        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);

        $this->assertKicked($roomId, $user);
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rooms/' . $otherRoom . '/participants/' . $user->id));
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('now_room_uid'));
    }

    public function test_banning_a_room_owner_closes_his_room_and_removes_his_visitors(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner, ['type' => 'audio', 'is_live' => 1]);
        $guest = $this->appUser();
        $this->visit($roomId, $guest);

        $this->applyPanelBan($owner, ['duration' => '1d', 'type' => ['normal']]);

        $this->assertSame(0, (int) DB::table('rooms')->where('id', $roomId)->value('is_live'), 'his room must be closed');
        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $roomId)->count());
        $this->assertKicked($roomId, $owner);
        $this->assertKicked($roomId, $guest);
    }

    public function test_a_device_ban_also_signs_out_the_other_accounts_on_that_phone(): void
    {
        $device = 'dev-' . uniqid();
        $user = $this->appUser(['device_token' => $device]);
        $second = $this->appUser(['device_token' => $device]);
        $bystander = $this->appUser(['device_token' => 'other-' . uniqid()]);
        foreach ([$user, $second, $bystander] as $u) {
            $u->createToken('api_token');
        }

        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['device']]);

        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, $second->tokens()->count());
        $this->assertSame(1, $bystander->tokens()->count(), 'an unrelated phone is untouched');
        $this->assertSame('device', $this->eventOf($user, 'account_banned')['ban']['scope']);
    }

    public function test_a_mic_ban_takes_him_off_the_seat_now_and_keeps_him_in_the_room(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $user->createToken('api_token');
        $this->visit($roomId, $user);
        $this->seat($roomId, $user);

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['mic']]);

        $this->assertSame(0, RoomMicrophone::where('user_id', $user->id)->count());
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/rooms/' . $roomId . '/participants/' . $user->id . '/forbid-stream'));
        $this->assertSame(1, DB::table('room_visitors')->where('user_id', $user->id)->count(), 'still in the room');
        $this->assertSame(1, $user->tokens()->count(), 'a partial ban never signs him out');
        $payload = $this->eventOf($user, 'restriction_applied');
        $this->assertSame('mic', $payload['ban']['restriction']);
        $this->assertSame('restriction', $payload['ban']['scope']);
    }

    public function test_a_room_entry_ban_kicks_him_out_of_the_room_now(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $this->visit($roomId, $user);

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);

        $this->assertKicked($roomId, $user);
        $this->assertSame(0, DB::table('room_visitors')->where('user_id', $user->id)->count());
        $this->assertSame('enter_rooms', $this->eventOf($user, 'restriction_applied')['ban']['restriction']);
    }

    public function test_reels_and_write_bans_only_send_the_event(): void
    {
        $user = $this->appUser();

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['write']]);

        $this->assertSame('write', $this->eventOf($user, 'restriction_applied')['ban']['restriction']);
        Http::assertNothingSent();
    }

    public function test_a_dead_engine_never_undoes_the_ban(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $user->createToken('api_token');
        $this->visit($roomId, $user);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(fn () => Http::response(['error' => 'down'], 500));

        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);

        $this->assertSame(1, DB::table('bans')->where('user_id', $user->id)->where('type', 'normal')->whereNull('lifted_at')->count());
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotNull($this->eventOf($user, 'account_banned'));
    }

    public function test_lifting_tells_the_app(): void
    {
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal']]);

        $this->liftPanelBans($user);
        // The panel queues the announcement; run what the worker runs.
        $this->fakeNotifier()->shouldReceive('deliver')->once()->withArgs(fn ($e) => $e === 'account_unbanned');
        \App\Domain\Services\BanLifter::notify($user->id, ['count' => 1, 'full' => true, 'restrictions' => []]);

        $this->assertSame('account', $this->eventOf($user, 'ban_lifted')['scope']);
    }

    private function sentChatBans(): array
    {
        $sent = null;
        Http::assertSent(function ($r) use (&$sent) {
            if ($r->method() === 'PUT' && str_ends_with($r->url(), '/chat-bans')) {
                $sent = $r['banned'];

                return true;
            }

            return false;
        });

        return (array) $sent;
    }

    public function test_a_write_ban_puts_him_on_the_rooms_chat_ban_list_never_in_his_own_participant_metadata(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $other = $this->appUser();
        $this->visit($roomId, $user);
        $this->visit($roomId, $other);

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['write']]);

        $list = $this->sentChatBans();
        $this->assertArrayHasKey((string) $user->id, $list);
        $this->assertNotNull($list[(string) $user->id], 'carries the end of the ban');
        $this->assertArrayNotHasKey((string) $other->id, $list, 'only the banned');
        Http::assertNotSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/metadata'));
    }

    public function test_the_list_is_rebuilt_from_our_bans_so_a_lift_empties_it_and_a_second_ban_survives_the_first_lift(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $a = $this->appUser();
        $b = $this->appUser();
        $this->visit($roomId, $a);
        $this->visit($roomId, $b);
        $this->applyPanelBan($a, ['duration' => '1d', 'restrictions' => ['write']]);
        $this->applyPanelBan($b, ['duration' => '1d', 'restrictions' => ['write']]);
        $this->liftPanelBans($a);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $this->fakeNotifier();

        \App\Domain\Services\BanLifter::notify($a->id, ['count' => 1, 'full' => false, 'restrictions' => ['write']]);

        $list = $this->sentChatBans();
        $this->assertArrayNotHasKey((string) $a->id, $list);
        $this->assertArrayHasKey((string) $b->id, $list, 'the other banned user stays on the list');
    }

    public function test_a_write_banned_user_joining_a_room_is_put_on_its_list_once_the_room_exists(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['write']]);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        $this->mintStreamToken($user, $roomId)->assertOk();

        $this->assertArrayHasKey((string) $user->id, $this->sentChatBans());
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/token') && isset($r['metadata']), 'the ban is no longer asked of the client\'s own metadata');
    }

    public function test_an_unbanned_user_joining_writes_no_list(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        $this->mintStreamToken($user, $roomId)->assertOk();

        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/chat-bans'));
    }

    public function test_lifting_a_mic_ban_does_not_call_resume_stream(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser());
        $user = $this->appUser();
        $this->visit($roomId, $user);
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['mic']]);
        $this->liftPanelBans($user);
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $this->fakeNotifier();

        \App\Domain\Services\BanLifter::notify($user->id, ['count' => 1, 'full' => false, 'restrictions' => ['mic']]);

        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/resume-stream'));
    }

    public function test_banning_an_absent_owner_still_closes_his_room_and_clears_the_guests(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner, ['type' => 'audio', 'is_live' => 0]);
        $guest = $this->appUser();
        $this->visit($roomId, $guest);

        $this->applyPanelBan($owner, ['duration' => '1d', 'type' => ['normal']]);

        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $roomId)->count(), 'guests of an absent owner are removed');
        $this->assertKicked($roomId, $guest);
    }
    /** The phone and its password are the phone login's (the `phone` column of users and the `phone_pass` method): the test runs where it is installed. */
    #[Group('needs:LoginPhone')]
    public function test_a_banned_account_logging_in_gets_the_unified_403_shape(): void
    {
        $this->requireFeatures('LoginPhone');
        $user = $this->appUser(['phone' => '+2010' . random_int(10000000, 99999999), 'password' => 'qa-secret-123', 'status' => 1]);
        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal'], 'description' => 'Abusing']);

        $this->postJson('/api/auth/login', ['type' => 'phone_pass', 'phone' => $user->phone, 'password' => 'qa-secret-123'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'user_banned')
            ->assertJsonPath('ban.scope', 'account')
            ->assertJsonPath('ban.permanent', true)
            ->assertJsonPath('ban.reason', 'Abusing');
    }
}
