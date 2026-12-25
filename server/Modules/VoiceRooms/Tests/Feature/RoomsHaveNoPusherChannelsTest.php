<?php

namespace Modules\VoiceRooms\Tests\Feature;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Nwidart\Modules\Facades\Module;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The rooms and their add-ons talk to the app over UTD Stream only. Pusher carries the app-wide big gift banner (the gifts' feature) and
 * nothing of a room.
 *
 * Two things are checked: every channel registered with the broadcaster is in the allow-list below, and belongs to another feature; and no room
 * event names a channel in code (scanned in the sources of every room module).
 */
class RoomsHaveNoPusherChannelsTest extends TestCase
{
    /** the channels other features own; anything else is a room (or an add-on) talking to the app over Pusher */
    private const ALLOWED = ['/^user\.\{[a-zA-Z]+\}$/', '/^status-user\.\{[a-zA-Z]+\}$/', '/^chat\./', '/^channels\./', '/^groups\./', '/^country\.notifications\./'];

    private const GIFT_TICKER_EVENT = 'Modules/VoiceRooms/Gifts/Events/GiftBannerEvent.php';

    private const BANNER_EVENT ='Modules/RoomBoom/Events/EndRoomBoomEvent.php';

    private const OWN_CHANNEL_EVENT ='Modules/RoomBoom/Events/RoomBoomWonEvent.php';

    /** the add-ons that are rooms but do not start with Room; every Modules/Room* folder is scanned without being listed */
    private const NAMED_ROOM_MODULES = ['VoiceRooms', 'Emoji', 'Music', 'Charizma', 'SpecialMessage'];

    /** @return list<string> */
    private static function roomModules(): array
    {
        $found = array_map('basename', glob(base_path('Modules/Room*'), GLOB_ONLYDIR) ?: []);

        return array_values(array_unique(array_merge($found, self::NAMED_ROOM_MODULES)));
    }

    public function test_the_room_modules_are_switched_on_here(): void
    {
        $rooms = Module::find('VoiceRooms');
        $this->assertNotNull($rooms, 'VoiceRooms is not on disk');
        $this->assertTrue($rooms->isEnabled(), 'VoiceRooms is off in this run (modules_statuses.json): the channel check below would pass with nothing registered');

        // the add-ons are not in the rooms' requires: an install without them is a valid one, so only an add-on that is on disk must be on
        foreach (['RoomBoom', 'RoomPk'] as $module) {
            $found = Module::find($module);
            if ($found !== null) {
                $this->assertTrue($found->isEnabled(), "{$module} is off in this run (modules_statuses.json): the channel check below would pass with nothing registered");
            }
        }
    }

    public function test_every_registered_channel_belongs_to_another_feature(): void
    {
        $driver = app(BroadcastManager::class)->connection();
        $this->assertInstanceOf(Broadcaster::class, $driver);

        foreach (array_keys($driver->getChannels()->all()) as $pattern) {
            $allowed = false;
            foreach (self::ALLOWED as $rule) {
                $allowed = $allowed || preg_match($rule, $pattern) === 1;
            }
            $this->assertTrue($allowed, "channel '{$pattern}' is registered and belongs to no feature but UTD Stream or the allow-list");
        }
    }

    public function test_the_channel_files_and_the_room_broadcast_events_are_gone(): void
    {
        foreach (['VoiceRooms', 'RoomBoom', 'RoomPk'] as $module) {
            $this->assertFileDoesNotExist(base_path("Modules/{$module}/Routes/channels.php"));
        }
        $this->assertFalse(class_exists('Modules\\VoiceRooms\\Events\\RoomEvent'));
        $this->assertFalse(class_exists('Modules\\RoomBoom\\Events\\RoomBoomRewardsEvent'));
    }

    public function test_no_room_source_names_a_pusher_channel(): void
    {
        $hits = [];
        foreach (self::roomModules() as $module) {
            $root = base_path("Modules/{$module}");
            if (! is_dir($root)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/')) {
                    continue;
                }
                $source = (string) file_get_contents($path);
                $relative = substr($path, strlen(str_replace('\\', '/', base_path())) + 1);
                // a winner's own prize on his own private channel is the one thing a room may push: user.{id}, in the one event that does it
                // and the boom banner: one public channel, for a public room, carrying EndRoomBoomEvent::KEYS only
                if ($relative === self::BANNER_EVENT) {
                    $this->assertSame(1, preg_match_all('/new\s+Channel\s*\(\s*\'end\.room\.boom\'\s*\)/', $source), "{$relative} opens only end.room.boom");
                    $this->assertSame(1, preg_match_all('/new\s+\w*Channel\s*\(/', $source));
                    $this->assertDoesNotMatchRegularExpression('/room_name|room_cover|room_owner_id|is_password|room_uid/', $source);

                    continue;
                }
                // and the gift banner (Pusher carries the app-wide gift banner): the public ticker channel, nothing else
                if ($relative === self::GIFT_TICKER_EVENT) {
                    $this->assertSame(1, preg_match_all('/new\s+Channel\s*\(\s*\'ticker\'\s*\)/', $source), "{$relative} opens only the ticker");
                    $this->assertSame(1, preg_match_all('/new\s+\w*Channel\s*\(/', $source));

                    continue;
                }
                if ($relative === self::OWN_CHANNEL_EVENT) {
                    $this->assertMatchesRegularExpression("/new PrivateChannel\\('user\\.' \\. /", $source);
                    $this->assertSame(1, preg_match_all('/new\s+\w*Channel\s*\(/', $source), "{$relative} opens one channel");

                    continue;
                }
                if (preg_match('/new\s+(?:\\\\?Illuminate\\\\Broadcasting\\\\)?(?:Private|Presence)?Channel\s*\(|implements\s+[^{]*ShouldBroadcast/', $source) === 1) {
                    $hits[] = $relative;
                }
            }
        }

        $this->assertSame([], $hits, 'a room module opens a broadcast channel; rooms talk to the app over UTD Stream only');
    }

    public function test_every_public_ticker_in_a_room_module_asks_the_public_room_rule(): void
    {
        $bare = [];
        foreach (self::roomModules() as $module) {
            $root = base_path("Modules/{$module}");
            if (! is_dir($root)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/')) {
                    continue;
                }
                $source = (string) file_get_contents($path);
                // each broadcast sits inside an `if (` whose condition asks the rule itself: another ticker later in the same file does not borrow it
                preg_match_all('/event\(\s*new\s+[\\\w]*(?:Ticker|GiftBannerEvent|EndRoomBoomEvent)\s*\(/', $source, $found, PREG_OFFSET_CAPTURE);
                foreach ($found[0] as [$text, $offset]) {
                    $before = substr($source, 0, $offset);
                    $ifAt = strrpos($before, 'if (');
                    $guard = $ifAt === false ? '' : substr($before, $ifAt);
                    if (! preg_match('/^if \(.*PublicRoomAnnouncement::allows\w*\([^{]*\)\s*\{\s*$/s', $guard)) {
                        $bare[] = substr($path, strlen(str_replace('\\', '/', base_path())) + 1) . ' @' . (substr_count($before, "\n") + 1);
                    }
                }
            }
        }

        $this->assertSame([], $bare, 'a public announcement is fired without asking PublicRoomAnnouncement (hidden and password rooms would be named)');
    }

    #[Group('needs:RoomBoom')]
    public function test_the_public_banners_cut_their_payload_to_the_keys_the_app_draws(): void
    {
        $leaky = array_fill_keys(['room_session', 'owner_id', 'from_name', 'to_name', 'sender_id', 'receiver_id', 'room_pass', 'password', 'coins', 'secret'], 'x')
            + ['num_gift' => 9, 'room_id' => 7, 'room_name' => 'A', 'room_owner_id' => 3, 'explode_at' => 1, 'roomBoomLevel' => 2, 'duration' => 30, 'user_image' => 'u.png', 'is_password' => false];

        $gift = (new \Modules\VoiceRooms\Gifts\Events\GiftBannerEvent($leaky))->broadcastWith()['gift'];
        $this->assertSame([], array_diff(array_keys($gift), \Modules\VoiceRooms\Gifts\Events\GiftBannerEvent::KEYS));
        foreach (['room_session', 'owner_id', 'from_name', 'sender_id', 'coins', 'secret', 'password', 'room_pass'] as $leak) {
            $this->assertArrayNotHasKey($leak, $gift);
        }
        $this->assertSame(7, $gift['place_id'], 'the banner of the room the viewer stands in is told apart by place_id');

        $boom = (new \Modules\RoomBoom\Events\EndRoomBoomEvent($leaky))->endData;
        $this->assertSame([], array_diff(array_keys($boom), \Modules\RoomBoom\Events\EndRoomBoomEvent::KEYS));
        foreach (['room_name', 'room_owner_id', 'is_password', 'room_session', 'secret'] as $leak) {
            $this->assertArrayNotHasKey($leak, $boom);
        }
    }
}
