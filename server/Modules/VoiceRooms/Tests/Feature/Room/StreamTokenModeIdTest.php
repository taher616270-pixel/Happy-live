<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Config;
use App\Models\Setting;
use App\Models\User;
use Modules\VoiceRooms\Services\RoomModeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Tests\TestCase;

/**
 * stream/token downgraded a mode_id only when enabled() said it was closed, and
 * enabled() says "open" for any id outside the catalogue. "05", "5.0", "+5"
 * all mean the closed mode 5 to whoever parses them as a number, and reached
 * the engine untouched.
 */
class StreamTokenModeIdTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;

    private User $owner;

    /** A mode of the catalogue that setUp switched off, and another one left open: read from the catalogue, because which add-ons are installed differs by server. */
    private ?string $closedMode = null;

    private ?string $openMode = null;

    /** @var array<string,true> */
    private array $installedBefore = [];

    protected function tearDown(): void
    {
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $installed->setValue(null, $this->installedBefore);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'settings', 'configs', 'room_microphones'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake();

        // Every add-on mode in the catalogue, as SavedLayoutTest does, so a closed and an open layout exist on any server (int has them closed).
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $this->installedBefore = $installed->getValue();
        foreach (array_keys(RoomModeService::ADDON) as $addonMode) {
            RoomModeService::register((string) $addonMode);
        }

        $keys = array_map(fn ($id) => RoomModeService::settingKey($id), array_keys(RoomModeService::MODES));
        Setting::whereIn('key', $keys)->delete();

        // Neither the default layout (always open, and the one a downgrade lands on) nor a number written here: the catalogue of this server says.
        $others = array_values(array_filter(
            array_keys(RoomModeService::modes()),
            fn ($id) => (string) $id !== RoomModeService::DEFAULT_AUDIO && (string) $id !== RoomModeService::LIVE_ROOM
        ));
        $this->closedMode = isset($others[0]) ? (string) $others[0] : null;
        $layouts = array_values(array_filter($others, fn ($id) => in_array((string) $id, array_map('strval', RoomModeService::layoutIds()), true) && (string) $id !== $this->closedMode));
        $this->openMode = isset($layouts[0]) ? (string) $layouts[0] : null;
        if ($this->closedMode !== null) {
            Setting::updateOrCreate(['key' => RoomModeService::settingKey($this->closedMode)], ['value' => '0']);
        }
        Cache::forget('all_settings');

        \Modules\VoiceRooms\Services\StreamSettings::set('app_id', 'qa-app');
        \Modules\VoiceRooms\Services\StreamSettings::set('server_secret', 'qa-secret');
        \Modules\VoiceRooms\Services\StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::flush();

        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        $this->owner = User::factory()->create();
        Sanctum::actingAs($this->owner);
    }

    private function mintedModeId(string $modeId): ?string
    {
        // The role is the room row's, never the request's: only the owner of an existing room is the host, and only the host's layout is read.
        $room = $this->roomOwnedBy($this->owner);
        $this->postJson('api/stream/token', [
            'room_name' => (string) $room,
            'service'   => 'rooms',
            'role'      => 'host',
            'mode_id'   => $modeId,
        ])->assertOk();

        $sent = null;
        Http::assertSent(function ($request) use (&$sent) {
            if (!str_ends_with($request->url(), '/token')) {
                return false;
            }
            $sent = $request->data();

            return true;
        });

        return $sent['mode_id'] ?? null;
    }

    public function test_an_id_outside_the_catalogue_is_downgraded_to_the_default(): void
    {
        $this->needsClosedMode();
        $closed = $this->closedMode;
        $this->assertFalse(RoomModeService::enabled($closed), "precondition: mode {$closed} is closed");

        foreach (['0' . $closed, $closed . '.0', '+' . $closed, '42', 'cinema'] as $modeId) {
            $this->assertSame(
                RoomModeService::defaultMode(),
                $this->mintedModeId($modeId),
                "mode_id {$modeId} reached the engine"
            );
        }
    }

    public function test_a_closed_catalogue_id_is_still_downgraded(): void
    {
        $this->needsClosedMode();
        $this->assertSame(RoomModeService::defaultMode(), $this->mintedModeId($this->closedMode));
    }

    public function test_an_open_catalogue_id_is_passed_through(): void
    {
        if ($this->openMode === null) {
            $this->markTestSkipped('this server has no seat layout besides the default one to pass through');
        }
        $this->assertTrue(RoomModeService::enabled($this->openMode), "precondition: mode {$this->openMode} is open");
        $this->assertSame($this->openMode, $this->mintedModeId($this->openMode));
    }

    private function needsClosedMode(): void
    {
        if ($this->closedMode === null) {
            $this->markTestSkipped('this server has no mode besides the default one that can be switched off');
        }
    }

    /** Mode 0 was the live copy of the 9-seat layout; audio rooms never had it. */
    public function test_mode_0_is_outside_the_audio_catalogue(): void
    {
        $this->assertSame(RoomModeService::defaultMode(), $this->mintedModeId('0'));
    }
}
