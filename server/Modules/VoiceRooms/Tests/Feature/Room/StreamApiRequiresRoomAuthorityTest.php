<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#137.
 *
 * routes/utd-stream.php sits inside the plain auth:sanctum group, and
 * UtdStreamController checked nothing: any app user could close any room on the
 * engine, kick / mute / silence anyone, ban anyone from one room or from every
 * room (empty room_name), lift any ban, and push commands into a room. The app
 * calls none of those -- the kits talk to the engine directly -- so they are
 * gone from the app-facing API; the trait methods stay for server-side callers.
 *
 * stream/token passed the client's `role` and `room_owner_id` to the engine as
 * sent, so anyone could join any room as its host. Both now come from the room
 * row: owner = rooms.uid, admin = room_administrators or the legacy CSV. A
 * client may ask for less than it is entitled to, never more.
 */
class StreamApiRequiresRoomAuthorityTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private int $roomId;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'room_administrators', 'configs'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing");
            }
        }

        Cache::flush();
        Queue::fake();

        \Modules\VoiceRooms\Services\StreamSettings::set('app_id', 'qa-app');
        \Modules\VoiceRooms\Services\StreamSettings::set('server_secret', 'qa-secret');
        \Modules\VoiceRooms\Services\StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::flush();

        Http::fake(['*' => Http::response(['token' => 'qa-token', 'ok' => true], 200)]);

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        $this->owner = User::factory()->create();
        $this->roomId = (int) DB::table('rooms')->insertGetId([
            'uid' => $this->owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-137-' . uniqid(),
            'room_status' => 1, 'room_class' => 1, 'room_type' => 1, 'room_cover' => 'room/qa.png',
            'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'sort_num' => 0,
            'total_game_coins' => 0, 'is_show_pk' => 0, 'writing_disabled' => 0,
            'is_pk_custom' => 0, 'is_live' => 0, 'is_comment_closed' => 0, 'type' => 'audio',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function engineActions(): array
    {
        return [
            'close room'          => ['DELETE', 'rooms/{room}', []],
            'patch room metadata' => ['PATCH', 'rooms/{room}/metadata', ['metadata' => '{"x":1}']],
            'send data'           => ['POST', 'rooms/{room}/send-data', ['data' => '{"cmd":"x"}']],
            'kick'                => ['DELETE', 'rooms/{room}/participants/{victim}', []],
            'mute'                => ['PUT', 'rooms/{room}/participants/{victim}/mute', []],
            'forbid stream'       => ['PUT', 'rooms/{room}/participants/{victim}/forbid-stream', []],
            'resume stream'       => ['PUT', 'rooms/{room}/participants/{victim}/resume-stream', []],
            'permissions'         => ['PUT', 'rooms/{room}/participants/{victim}/permissions', ['canPublish' => true]],
            'participant meta'    => ['PUT', 'rooms/{room}/participants/{victim}/metadata', ['metadata' => '{}']],
            'participant info'    => ['GET', 'rooms/{room}/participants/{victim}', []],
            'ban from room'       => ['POST', 'rooms/ban', ['identity' => '{victim}', 'room_name' => '{room}']],
            'global ban'          => ['POST', 'rooms/ban', ['identity' => '{victim}']],
            'unban'               => ['DELETE', 'rooms/ban', ['identity' => '{victim}', 'room_name' => '{room}']],
            'list bans'           => ['GET', 'rooms/bans', []],
            'list rooms'          => ['GET', 'rooms', []],
            'room info'           => ['GET', 'rooms/{room}', []],
            'project info'        => ['GET', 'project', []],
            'make call'           => ['POST', 'calls', ['callee' => '{victim}']],
        ];
    }

    /** @dataProvider engineActions */
    public function test_a_plain_app_user_cannot_drive_the_engine(string $method, string $path, array $body): void
    {
        $victim = User::factory()->create();
        $fill = fn ($value) => is_string($value)
            ? str_replace(['{room}', '{victim}'], [(string) $this->roomId, (string) $victim->id], $value)
            : $value;

        Sanctum::actingAs(User::factory()->create());

        $response = $this->json($method, 'api/stream/' . $fill($path), array_map($fill, $body));

        $this->assertContains($response->getStatusCode(), [403, 404, 405], "{$method} {$path} answered " . $response->getStatusCode());
        Http::assertNothingSent();
    }

    public function test_forged_engine_webhooks_are_not_accepted_from_an_app_user(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('api/stream/webhooks/participant_joined', [
            'room' => ['name' => (string) $this->roomId, 'sid' => 'RM_forged'],
            'participant' => ['identity' => '1'],
        ])->assertNotFound();
    }

    private function mintedFor(User $user, array $request): array
    {
        Sanctum::actingAs($user);

        $this->postJson('api/stream/token', array_merge([
            'room_name' => (string) $this->roomId,
            'service'   => 'rooms',
        ], $request))->assertOk();

        $sent = null;
        Http::assertSent(function ($engineRequest) use (&$sent) {
            if (! str_ends_with($engineRequest->url(), '/token')) {
                return false;
            }
            $sent = $engineRequest->data();

            return true;
        });

        return $sent;
    }

    public function test_a_stranger_asking_to_be_host_joins_as_audience_with_the_real_owner(): void
    {
        $sent = $this->mintedFor(User::factory()->create(), ['role' => 'host', 'room_owner_id' => '999999']);

        $this->assertSame('audience', $sent['role']);
        $this->assertSame((string) $this->owner->id, (string) $sent['room_owner_id']);
    }

    public function test_a_stranger_asking_to_be_admin_or_guest_joins_as_audience(): void
    {
        $stranger = User::factory()->create();

        $this->assertSame('audience', $this->mintedFor($stranger, ['role' => 'admin'])['role']);
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);
        $this->assertSame('audience', $this->mintedFor($stranger, ['role' => 'guest'])['role']);
    }

    public function test_a_room_admin_asking_to_be_host_joins_as_admin(): void
    {
        $admin = User::factory()->create();
        DB::table('room_administrators')->insert([
            'room_id' => $this->roomId, 'user_id' => $admin->id, 'permissions' => null,
            'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame('admin', $this->mintedFor($admin, ['role' => 'host'])['role']);
    }

    public function test_a_legacy_csv_admin_joins_as_admin(): void
    {
        $admin = User::factory()->create();
        DB::table('rooms')->where('id', $this->roomId)->update(['room_admin' => '0,' . $admin->id]);

        $this->assertSame('admin', $this->mintedFor($admin, ['role' => 'admin'])['role']);
    }

    public function test_the_owner_joins_as_host_and_may_ask_for_less(): void
    {
        $this->assertSame('host', $this->mintedFor($this->owner, ['role' => 'host'])['role']);
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);
        $this->assertSame('audience', $this->mintedFor($this->owner, ['role' => 'audience'])['role']);
    }

    public function test_an_old_app_that_sends_no_role_gets_what_it_is_entitled_to(): void
    {
        $this->assertSame('host', $this->mintedFor($this->owner, [])['role']);
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);
        $this->assertSame('audience', $this->mintedFor(User::factory()->create(), [])['role']);
    }

    public function test_a_room_that_does_not_exist_never_mints_a_privileged_role(): void
    {
        $sent = $this->mintedFor(User::factory()->create(), ['room_name' => 'no-such-room-' . uniqid(), 'role' => 'host', 'room_owner_id' => '1']);

        $this->assertSame('audience', $sent['role']);
        $this->assertArrayNotHasKey('room_owner_id', $sent);
    }
}
