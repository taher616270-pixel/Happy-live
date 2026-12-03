<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Services\RoomModeService;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Tests\TestCase;

/**
 * The engine closes a room when it empties and, for the next mint, sets the seat grid up from the layout the mint carries (seat_count + mode_id). The app
 * sends them only for the host, so a person who came in second asked for no layout and the room opened with no seats. Every mint of an audio room now
 * carries the layout the room was saved with.
 */
class StreamTokenSavedLayoutTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeStreamEngine();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    /** @return array<string,mixed> what the engine's /token received */
    private function mint(User $user, int $roomId, array $body = []): array
    {
        Sanctum::actingAs($user);
        $this->postJson('/api/stream/token', array_merge(['room_name' => (string) $roomId, 'service' => 'rooms'], $body))->assertOk();

        $sent = [];
        Http::assertSent(function ($request) use (&$sent) {
            if (!str_ends_with($request->url(), '/token')) {
                return false;
            }
            $sent = $request->data();

            return true;
        });

        return $sent;
    }

    public function test_a_guest_mint_carries_the_mode_and_seat_count_the_room_was_saved_with(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $room = $this->roomOwnedBy($owner, ['mode' => 3]);

        $sent = $this->mint($guest, $room);

        $this->assertSame('3', (string) ($sent['mode_id'] ?? null));
        $this->assertSame(9, $sent['seat_count'] ?? null, 'the default layout has 9 seats');
    }

    public function test_the_client_layout_of_a_host_is_not_overridden(): void
    {
        $owner = User::factory()->create();
        $room = $this->roomOwnedBy($owner, ['mode' => 3]);

        $sent = $this->mint($owner, $room, ['seat_count' => 5, 'mode_id' => '3', 'seat_mode' => 'free', 'host_seat' => 0]);

        $this->assertSame('3', (string) $sent['mode_id']);
        $this->assertSame(5, (int) $sent['seat_count'], 'what the host asked for is not replaced by the saved layout');
    }

    public function test_a_room_never_given_a_mode_gets_the_default_layout(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $room = $this->roomOwnedBy($owner, ['mode' => 0]);

        $sent = $this->mint($guest, $room);

        $this->assertSame('3', (string) ($sent['mode_id'] ?? null), 'rooms.mode 0 reads as the default layout (Room::getModeAttribute)');
        $this->assertSame(9, $sent['seat_count'] ?? null);
    }

    public function test_a_guest_cannot_choose_the_layout_of_the_room(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $room = $this->roomOwnedBy($owner, ['mode' => 3]);

        $sent = $this->mint($guest, $room, ['seat_count' => 1, 'mode_id' => '3', 'seat_mode' => 'request', 'host_seat' => 4]);

        $this->assertSame(9, $sent['seat_count'] ?? null, 'the saved layout, not the one the guest asked for');
        $this->assertSame('3', (string) ($sent['mode_id'] ?? null));
        $this->assertArrayNotHasKey('seat_mode', $sent);
        $this->assertArrayNotHasKey('host_seat', $sent);
    }

    public function test_an_admin_is_not_the_host_either(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $room = $this->roomOwnedBy($owner, ['mode' => 3, 'room_admin' => (string) $admin->id]);

        $sent = $this->mint($admin, $room, ['seat_count' => 2, 'mode_id' => '3']);

        $this->assertSame(9, $sent['seat_count'] ?? null);
    }

    /**
     * @dataProvider modesThatAreNotAnOpenLayout
     */
    public function test_a_mode_that_is_not_an_open_seat_layout_gives_the_default_layout(?int $saved): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $room = $this->roomOwnedBy($owner, ['mode' => $saved]);

        $sent = $this->mint($guest, $room);

        $this->assertSame('3', (string) ($sent['mode_id'] ?? null));
        $this->assertSame(9, $sent['seat_count'] ?? null);
    }

    /** @return array<string, array{0: ?int}> */
    public static function modesThatAreNotAnOpenLayout(): array
    {
        return [
            'none saved (null)'                          => [null],
            'an id outside the catalogue (42)'          => [42],
            'mode 4, the game mode that was never built' => [4],
            'the cinema (5), which runs inside a room'   => [5],
        ];
    }

    public function test_a_layout_the_admin_switched_off_gives_the_default_layout_and_an_open_one_is_kept(): void
    {
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $before = $installed->getValue();
        RoomModeService::register('6');

        try {
            $owner = User::factory()->create();
            $guest = User::factory()->create();
            $room = $this->roomOwnedBy($owner, ['mode' => 6]);

            $this->setMode(6, '1');
            $open = $this->mint($guest, $room);
            $this->assertSame('6', (string) ($open['mode_id'] ?? null));
            $this->assertSame(2, $open['seat_count'] ?? null, 'the date layout has 2 seats');

            $this->setMode(6, '0');
            $closed = $this->mint(User::factory()->create(), $room);
            $this->assertSame('3', (string) ($closed['mode_id'] ?? null), 'a layout switched off in the settings is not sent');
            $this->assertSame(9, $closed['seat_count'] ?? null);
        } finally {
            $installed->setValue(null, $before);
            Setting::where('key', RoomModeService::settingKey(6))->delete();
            Cache::forget(RoomModeService::settingKey(6));
            Cache::forget('all_settings');
        }
    }

    private function setMode(int $mode, string $value): void
    {
        Setting::updateOrCreate(['key' => RoomModeService::settingKey($mode)], ['value' => $value]);
        Cache::forget(RoomModeService::settingKey($mode));
        Cache::forget('all_settings');
    }

    /**
     * In production room_microphones is a mirror: empty, or with the one row change_room_mode leaves. A host whose layout is downgraded must be told the
     * layout's seat count, never the number of rows of that table (a room that came up with one seat).
     */
    public function test_a_downgraded_host_gets_the_layouts_seat_count_not_the_number_of_microphone_rows(): void
    {
        $owner = User::factory()->create();
        $room = $this->roomOwnedBy($owner, ['mode' => 3]);
        \Illuminate\Support\Facades\DB::table('room_microphones')->insert([
            'room_id' => $room, 'user_id' => null, 'position' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('room_microphones')->where('room_id', $room)->count(), 'precondition: one microphone row');

        $sent = $this->mint($owner, $room, ['mode_id' => '42', 'seat_count' => 16, 'seat_mode' => 'free', 'host_seat' => 0]);

        $default = RoomModeService::defaultMode();
        $this->assertSame($default, (string) ($sent['mode_id'] ?? null), 'a mode outside the catalogue is downgraded to the default layout');
        $this->assertSame(RoomModeService::seats($default), $sent['seat_count'] ?? null, 'the layout seat count');
        $this->assertNotSame(1, $sent['seat_count'] ?? null);
        $this->assertNotSame(16, $sent['seat_count'] ?? null, 'a downgraded host does not choose the seat count either');
    }

    /**
     * The card: a layout the host changes inside the room is kept in rooms.mode (the app calls change_room_mode after the kit's setupSeats), so the NEXT session of the
     * room, a guest's or the host's own, comes back with that layout and not the one the room was created with.
     */
    public function test_a_layout_saved_by_change_room_mode_is_what_the_next_mint_carries(): void
    {
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $before = $installed->getValue();
        RoomModeService::register('6');
        $this->setMode(6, '1');

        try {
            $owner = User::factory()->create();
            $guest = User::factory()->create();
            $room = $this->roomOwnedBy($owner, ['mode' => 3]);

            Sanctum::actingAs($owner);
            $this->postJson('api/change_room_mode', ['mode' => 6, 'room_id' => $room])->assertStatus(201);
            $this->assertSame(6, (int) \Illuminate\Support\Facades\DB::table('rooms')->where('id', $room)->value('mode'), 'the layout is saved');

            $asGuest = $this->mint($guest, $room);
            $this->assertSame('6', (string) ($asGuest['mode_id'] ?? null), 'a new guest gets the saved layout');
            $this->assertSame(RoomModeService::seats(6), $asGuest['seat_count'] ?? null);

            $asHost = $this->mint($owner, $room, ['mode_id' => '6', 'seat_count' => RoomModeService::seats(6)]);
            $this->assertSame('6', (string) ($asHost['mode_id'] ?? null));
        } finally {
            $installed->setValue(null, $before);
            Setting::where('key', RoomModeService::settingKey(6))->delete();
            Cache::forget(RoomModeService::settingKey(6));
            Cache::forget('all_settings');
        }
    }

    /** Whoever the app shows the layout picker to (the owner, nobody else) is the only one who can save a layout. */
    public function test_a_guest_and_an_admin_cannot_save_a_layout(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $admin = User::factory()->create();
        $room = $this->roomOwnedBy($owner, ['mode' => 3, 'room_admin' => (string) $admin->id]);

        foreach ([$guest, $admin] as $who) {
            Sanctum::actingAs($who);
            $this->postJson('api/change_room_mode', ['mode' => 3, 'room_id' => $room])->assertStatus(404);
        }
        $this->assertSame(3, (int) \Illuminate\Support\Facades\DB::table('rooms')->where('id', $room)->value('mode'));
    }

    public function test_a_live_stream_mint_carries_no_layout(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $room = $this->roomOwnedBy($owner, ['mode' => 3]);

        $sent = $this->mint($guest, $room, ['service' => 'streaming']);

        $this->assertArrayNotHasKey('mode_id', $sent);
        $this->assertArrayNotHasKey('seat_count', $sent);
    }
}
