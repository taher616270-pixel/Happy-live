<?php

namespace Modules\VoiceRooms\Tests\Feature\Rooms;

use App\Events\Ticker;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Gifts\Events\GiftBannerEvent;
use Modules\VoiceRooms\Jobs\AllOpeningRoomsZegoRequest;
use Modules\VoiceRooms\Support\PublicRoomAnnouncement;
use ReflectionProperty;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The banners everybody can read (the gift banner on the public ticker, the special message ticker) go out for a PUBLIC room only: not one its
 * owner hides, not one with a password.
 */
class PublicRoomAnnouncementTest extends TestCase
{
    use DatabaseTransactions;

    private function makeRoom(array $extra = []): Room
    {
        $owner = User::factory()->create();
        $base = (array) DB::table('rooms')->first();
        unset($base['id']);

        return Room::create(array_merge($base, [
            'uid' => $owner->id,
            'type' => 'audio',
            'numid' => rand(111111, 999999),
            'room_name' => 'TST-PUB-' . uniqid(),
            'room_pass' => null,
        ], $extra));
    }

    /** @return mixed the part that was there, to put back */
    private function hideRoomAs(?\Closure $fn): mixed
    {
        $parts = new ReflectionProperty(UserPayload::class, 'parts');
        $all = $parts->getValue();
        $before = $all['hide_room'] ?? null;
        $all['hide_room'] = ['owner' => 'test', 'fn' => $fn ?? fn () => false, 'preload' => null];
        $parts->setValue(null, $all);

        return $before;
    }

    private function putBack(mixed $before): void
    {
        $parts = new ReflectionProperty(UserPayload::class, 'parts');
        $all = $parts->getValue();
        if ($before === null) {
            unset($all['hide_room']);
        } else {
            $all['hide_room'] = $before;
        }
        $parts->setValue(null, $all);
    }

    private function specialMessageTicker(Room $room): string
    {
        return json_encode(['messageContent' => ['msg' => 'specialMessage', 'room' => ['id' => $room->id, 'name' => $room->room_name, 'cover' => 'c.png'], 'ps' => (bool) $room->room_pass, 'oid' => $room->uid]]);
    }

    public function test_the_rule(): void
    {
        $owner = User::factory()->create();
        $before = $this->hideRoomAs(fn ($subject = null) => (int) ($subject->id ?? 0) === (int) $owner->id);
        try {
            $this->assertTrue(PublicRoomAnnouncement::allows(false, User::factory()->create()), 'a public room');
            $this->assertFalse(PublicRoomAnnouncement::allows(true, User::factory()->create()), 'a room with a password');
            $this->assertFalse(PublicRoomAnnouncement::allows(false, $owner), 'a room its owner hides');
            $this->assertFalse(PublicRoomAnnouncement::allowsRoom(null), 'no room, nothing to announce');
        } finally {
            $this->putBack($before);
        }
    }

    public function test_the_special_message_ticker_goes_out_for_a_public_room(): void
    {
        Event::fake([Ticker::class]);
        $room = $this->makeRoom();
        $before = $this->hideRoomAs(null);
        try {
            (new AllOpeningRoomsZegoRequest($this->specialMessageTicker($room), 1, $room->id))->handle();
        } finally {
            $this->putBack($before);
        }

        Event::assertDispatched(Ticker::class);
    }

    public function test_the_special_message_ticker_skips_a_room_with_a_password_and_a_hidden_room(): void
    {
        Event::fake([Ticker::class]);
        $withPass = $this->makeRoom(['room_pass' => '1234']);
        $hidden = $this->makeRoom();
        $hiddenOwner = (int) $hidden->uid;

        $before = $this->hideRoomAs(fn ($subject = null) => (int) ($subject->id ?? 0) === $hiddenOwner);
        try {
            (new AllOpeningRoomsZegoRequest($this->specialMessageTicker($withPass), 1, $withPass->id))->handle();
            (new AllOpeningRoomsZegoRequest($this->specialMessageTicker($hidden), 1, $hidden->id))->handle();
        } finally {
            $this->putBack($before);
        }

        Event::assertNotDispatched(Ticker::class);
    }

    public function test_the_gift_banner_job_skips_a_room_with_a_password_and_a_hidden_room(): void
    {
        Event::fake([GiftBannerEvent::class]);
        $withPass = $this->makeRoom(['room_pass' => '1234']);
        $hidden = $this->makeRoom();
        $hiddenOwner = (int) $hidden->uid;
        $json = fn (Room $r) => json_encode(['messageContent' => ['message' => 'showBanner', 'gift' => ['num_gift' => 5, 'place_id' => $r->id]]]);

        $before = $this->hideRoomAs(fn ($subject = null) => (int) ($subject->id ?? 0) === $hiddenOwner);
        try {
            (new AllOpeningRoomsZegoRequest($json($withPass), 1, $withPass->id))->handle();
            (new AllOpeningRoomsZegoRequest($json($hidden), 1, $hidden->id))->handle();
        } finally {
            $this->putBack($before);
        }

        Event::assertNotDispatched(GiftBannerEvent::class);
    }

    public function test_the_gift_banner_job_announces_a_public_room(): void
    {
        Event::fake([GiftBannerEvent::class]);
        $room = $this->makeRoom();

        $before = $this->hideRoomAs(null);
        try {
            (new AllOpeningRoomsZegoRequest(json_encode(['messageContent' => ['message' => 'showBanner', 'gift' => ['num_gift' => 5, 'place_id' => $room->id]]]), 1, $room->id))->handle();
        } finally {
            $this->putBack($before);
        }

        Event::assertDispatched(GiftBannerEvent::class);
    }

    public function test_the_gift_send_path_asks_the_rule_before_it_fires_the_ticker(): void
    {
        $source = (string) file_get_contents(base_path('Modules/VoiceRooms/Gifts/Services/GiftLogService.php'));

        $this->assertMatchesRegularExpression('/PublicRoomAnnouncement::allows\w*\(.*?\)\s*\{\s*event\(new GiftBannerEvent\(/s', $source);
    }

    public function test_the_lucky_box_asks_the_rooms_and_gets_true_only_for_a_public_room(): void
    {
        \Modules\VoiceRooms\Services\RoomBoxVenues::register();
        $open = $this->makeRoom();
        $withPass = $this->makeRoom(['room_pass' => '1234']);
        $hidden = $this->makeRoom();
        $hiddenOwner = (int) $hidden->uid;

        $before = $this->hideRoomAs(fn ($subject = null) => (int) ($subject->id ?? 0) === $hiddenOwner);
        try {
            $this->assertTrue(\App\Support\FeatureCalls::call('box_venue.is_public', false, $open->id), 'a public room');
            $this->assertFalse(\App\Support\FeatureCalls::call('box_venue.is_public', true, $withPass->id), 'a room with a password');
            $this->assertFalse(\App\Support\FeatureCalls::call('box_venue.is_public', true, $hidden->id), 'a room its owner hides');
            $this->assertFalse(\App\Support\FeatureCalls::call('box_venue.is_public', true, 987654321), 'a room that does not exist');
        } finally {
            $this->putBack($before);
        }
    }

    private function luckyAnnounce(Room $room, bool $withModel = true): void
    {
        $gr = new \Modules\VoiceRooms\Gifts\Support\GiftRoom(
            id: (int) $room->id, uid: (int) $room->uid, type: 'audio', mode: 3, name: (string) $room->room_name, cover: 'c.png',
            hasPassword: (bool) $room->room_pass, passwordSet: (bool) $room->room_pass, charismaOn: false,
            model: $withModel ? $room : null, background: static fn (): string => 'b.png', owner: static fn () => 1,
        );
        $target = new \Modules\LuckyGifts\Support\LuckyTarget(id: (int) $room->id, handle: $gr);
        $sender = User::factory()->create();
        $gift = (object) ['img' => 'g.png', 'price' => 10];
        try {
            (new \Modules\VoiceRooms\Gifts\Lucky\RoomLuckyPlace('audio'))->announce($target, $sender, ['gift' => $gift, 'coins' => 10000000, 'percentage' => 5, 'win_id' => 'w1']);
        } catch (\Throwable $e) {
            // the in-room frame goes to the stream engine, which is not here; the public ticker is decided before it
        }
    }

    #[Group('needs:LuckyGifts')]
    public function test_the_lucky_win_ticker_names_a_public_room_only(): void
    {
        Event::fake([Ticker::class]);
        $open = $this->makeRoom();
        $withPass = $this->makeRoom(['room_pass' => '1234']);
        $hidden = $this->makeRoom();
        $hiddenOwner = (int) $hidden->uid;

        $before = $this->hideRoomAs(fn ($subject = null) => (int) ($subject->id ?? 0) === $hiddenOwner);
        try {
            $this->luckyAnnounce($withPass);
            $this->luckyAnnounce($hidden);
            Event::assertNotDispatched(Ticker::class);
            $this->luckyAnnounce($open);
            Event::assertDispatchedTimes(Ticker::class, 1);
        } finally {
            $this->putBack($before);
        }
    }

    #[Group('needs:LuckyGifts')]
    public function test_a_gift_room_whose_model_cannot_be_read_is_not_announced(): void
    {
        Event::fake([Ticker::class]);
        $room = $this->makeRoom();
        $before = $this->hideRoomAs(null);
        try {
            $this->luckyAnnounce($room, withModel: false);
        } finally {
            $this->putBack($before);
        }

        Event::assertNotDispatched(Ticker::class);
    }
}
