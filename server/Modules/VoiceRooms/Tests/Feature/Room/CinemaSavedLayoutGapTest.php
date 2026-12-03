<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Controllers\Api\V1\StreamTokenMinter;
use Modules\VoiceRooms\Services\RoomModeService;
use Tests\TestCase;

/**
 * A room saved in the cinema (mode 5) comes to a guest who mints first (the engine room was emptied, the host is not in yet) as the cinema, not as the
 * default layout: the engine and the app have a layout '5' for it. A cinema that is not installed, or that the admin switched off, still gives the default.
 */
class CinemaSavedLayoutGapTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string,true> */
    private array $installedBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $this->installedBefore = $installed->getValue();
        Setting::where('key', RoomModeService::settingKey(5))->delete();
        Setting::where('key', 'youtube_status')->delete();
        Cache::forget('all_settings');
    }

    protected function tearDown(): void
    {
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $installed->setValue(null, $this->installedBefore);
        Cache::forget('all_settings');
        parent::tearDown();
    }

    /** @return array<string,mixed> what the minter asks the engine for a guest of a room saved in $mode */
    private function guestExtra(string $mode, array $extra = []): array
    {
        $minter = (new \ReflectionClass(StreamTokenMinter::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod($minter, 'withSavedLayout');
        $method->setAccessible(true);
        $room = new Room();
        $room->mode = $mode;

        return $method->invoke($minter, $extra, $room);
    }

    public function test_a_guest_token_for_a_cinema_room_carries_the_cinema_and_its_nine_seats(): void
    {
        RoomModeService::register('5');

        $extra = $this->guestExtra('5');

        $this->assertSame('5', (string) ($extra['mode_id'] ?? ''), 'the guest got mode ' . ($extra['mode_id'] ?? 'none'));
        $this->assertSame(RoomModeService::seats('5'), (int) $extra['seat_count']);
    }

    public function test_a_cinema_that_is_not_installed_gives_the_default_layout(): void
    {
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $installed->setValue(null, []);

        $this->assertSame(RoomModeService::defaultMode(), (string) $this->guestExtra('5')['mode_id']);
    }

    public function test_a_cinema_the_admin_switched_off_gives_the_default_layout(): void
    {
        RoomModeService::register('5');
        Setting::updateOrCreate(['key' => RoomModeService::settingKey(5)], ['value' => '0']);
        Cache::forget('all_settings');

        $this->assertSame(RoomModeService::defaultMode(), (string) $this->guestExtra('5')['mode_id']);
    }

    public function test_the_host_s_own_values_still_win(): void
    {
        RoomModeService::register('5');

        $extra = $this->guestExtra('5', ['mode_id' => '3', 'seat_count' => '9']);

        $this->assertSame('3', (string) $extra['mode_id']);
    }
}
