<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\VoiceRooms\Gifts\Events\GiftBannerEvent;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\VoiceRooms\Gifts\Support\GiftRoom;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Owner 2026-11-11/12: the strip a costly gift draws is chosen by the gifts feature (`gifts.banner_look`: VIP strip, coin range, default) and the
 * room that announces the gift adds it to the payload, on the public ticker AND on the frame inside the room. The frame must stay under the
 * 1024 bytes the stream accepts, and with no look the payload is exactly the old one.
 */
class GiftBannerPayloadTest extends TestCase
{
    use DatabaseTransactions;

    private const BASE_KEYS = ['num_gift', 's_image', 'r_image', 'gift_img', 'is_password', 'place_id', 'room_owner_id', 'room_type', 'gift_price', 'room_name', 'room_cover', 'room_background', 'room_mode', 'room_uid'];

    /** @var list<array{0: mixed, 1: mixed}> what the gifts feature was asked: total, sender */
    private array $asked = [];

    private mixed $original = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = (new ReflectionProperty(FeatureCalls::class, 'calls'))->getValue()['gifts.banner_look'] ?? null;
    }

    protected function tearDown(): void
    {
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        if ($this->original !== null) {
            $all['gifts.banner_look'] = $this->original;
        } else {
            unset($all['gifts.banner_look']);
        }
        $calls->setValue(null, $all);
        parent::tearDown();
    }

    private function look(?array $answer): void
    {
        FeatureCalls::register('gifts.banner_look', 'gifts', function ($total, $sender) use ($answer) {
            $this->asked[] = [$total, $sender];

            return $answer;
        });
    }

    private function giftData(string $roomName = 'room', string $url = 'https://cdn.test/a.png'): array
    {
        $sender = User::factory()->create(['name' => 'sender']);
        $receiver = User::factory()->create(['name' => 'receiver']);
        $gift = (object) ['show_img' => $url, 'show_img2' => $url, 'img' => $url, 'id' => 1, 'price' => 1, 'image_type' => 'mp4'];
        $room = new GiftRoom(id: 123456, uid: 7, type: 'voice', mode: 3, name: $roomName, cover: $url, hasPassword: false, passwordSet: false, charismaOn: false, background: fn () => $url);

        return app(GiftLogService::class)->giftEvent($gift, User::find($sender->id), 5000, User::find($receiver->id), [$receiver->id], $room, 1)
            + ['_sender_id' => $sender->id];
    }

    private function frame(array $data): string
    {
        $m = new ReflectionMethod(GiftLogService::class, 'buildStreamBannerJson');

        return $m->invoke(app(GiftLogService::class), $data);
    }

    public function test_the_look_joins_the_gift_data_and_the_gifts_feature_is_asked_for_this_gift_and_this_sender(): void
    {
        $this->look(['img' => 'https://cdn.test/strip.svga', 'type' => 'svga']);

        $data = $this->giftData();

        $this->assertSame('https://cdn.test/strip.svga', $data['banner_img']);
        $this->assertSame('svga', $data['banner_type']);
        $this->assertSame([[5000, $data['_sender_id']]], $this->asked, 'the total the threshold is compared with, and the sender');
    }

    public function test_the_look_is_on_the_ticker_and_on_the_frame_inside_the_room(): void
    {
        $this->look(['img' => 'https://cdn.test/strip.svga', 'type' => 'svga']);
        $data = $this->giftData();

        $ticker = (new GiftBannerEvent($data))->gift;
        $this->assertSame('https://cdn.test/strip.svga', $ticker['banner_img']);
        $this->assertSame('svga', $ticker['banner_type']);

        $gift = json_decode($this->frame($data), true)['messageContent']['gift'];
        $this->assertSame('https://cdn.test/strip.svga', $gift['banner_img']);
        $this->assertSame('svga', $gift['banner_type']);
    }

    public function test_without_a_look_the_payload_is_the_old_one_exactly(): void
    {
        foreach ([null, ['img' => '', 'type' => 'image']] as $answer) {
            $this->look($answer);
            $data = $this->giftData();

            $this->assertArrayNotHasKey('banner_img', $data);
            $this->assertArrayNotHasKey('banner_type', $data);
            $this->assertEqualsCanonicalizing(self::BASE_KEYS, array_keys((new GiftBannerEvent($data))->gift), 'the ticker keeps its 14 keys');
            $this->assertEqualsCanonicalizing(self::BASE_KEYS, array_keys(json_decode($this->frame($data), true)['messageContent']['gift']), 'the frame keeps its 14 keys');
        }
    }

    public function test_without_the_gifts_feature_nothing_is_added_and_nothing_breaks(): void
    {
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        unset($all['gifts.banner_look']);
        $calls->setValue(null, $all);

        $data = $this->giftData();

        $this->assertArrayNotHasKey('banner_img', $data);
    }

    public function test_with_a_look_the_frame_carries_sixteen_keys_and_stays_under_the_1024_bytes_in_the_worst_case_of_real_data(): void
    {
        // a long Arabic room name (2 bytes a letter) and a 70-character cdn link on every picture, the strip's too (links of 100 characters
        // everywhere do not fit with the strip: that is the next test, where the frame goes without it)
        $url = 'https://cdn.meowlive.app/uploads/images/gifts/2026/11/' . str_repeat('a', 12) . '.webp';
        $this->look(['img' => $url, 'type' => 'svga']);
        $data = $this->giftData(str_repeat('غرفة', 8), $url);
        $data['s_image'] = $data['r_image'] = $url;

        $json = $this->frame($data);
        $gift = json_decode($json, true)['messageContent']['gift'];

        $this->assertCount(16, $gift);
        $this->assertSame($url, $gift['banner_img']);
        $this->assertLessThan(1024, strlen($json), 'the body the stream accepts: ' . strlen($json) . ' bytes');
        $this->assertCount(16, (new GiftBannerEvent($data))->gift);
    }

    public function test_a_frame_that_the_strip_would_push_past_the_limit_goes_without_it_instead_of_being_refused(): void
    {
        $url = 'https://storage.googleapis.com/meow-live-prod/uploads/images/gifts/2026/11/' . str_repeat('a', 20) . '.webp';
        $this->look(['img' => 'https://cdn.test/' . str_repeat('y', 700) . '.svga', 'type' => 'svga']);
        $data = $this->giftData(str_repeat('غرفة', 8), $url);
        $data['s_image'] = $data['r_image'] = $url;

        $json = $this->frame($data);

        $gift = json_decode($json, true)['messageContent']['gift'];
        $this->assertArrayNotHasKey('banner_img', $gift, 'the strip is what was dropped');
        $this->assertArrayNotHasKey('banner_type', $gift);
        $this->assertCount(14, $gift, 'the banner itself still goes');
        $this->assertLessThan(GiftLogService::STREAM_BANNER_MAX_BYTES, strlen($json), 'and it fits');
    }

    /** the body of the frame when the strip's picture is $letters letters long (no slash or non-ASCII letter: one letter is one byte) */
    private function frameWith(int $letters): array
    {
        $this->look(['img' => str_repeat('a', $letters), 'type' => 'svga']);
        $data = $this->giftData();
        $json = $this->frame($data);

        return [$json, json_decode($json, true)['messageContent']['gift']];
    }

    public function test_the_limit_is_exact_a_body_of_1023_bytes_keeps_the_strip_and_one_of_1024_goes_without_it(): void
    {
        // what the frame weighs with a one-letter strip picture, so the picture can be sized to the byte
        $without = strlen($this->frameWith(1)[0]);
        $exact = 1 + (GiftLogService::STREAM_BANNER_MAX_BYTES - $without);
        $this->assertGreaterThan(1, $exact, 'the fixed part of the frame leaves room for the strip');

        [$json, $gift] = $this->frameWith($exact - 1);
        $this->assertSame(1023, strlen($json), 'a 1023-byte body fits');
        $this->assertArrayHasKey('banner_img', $gift, 'the strip stays in a body of 1023 bytes');

        [$json, $gift] = $this->frameWith($exact);
        $this->assertArrayNotHasKey('banner_img', $gift, 'a body of exactly 1024 bytes is refused by the stream, so the strip goes');
        $this->assertArrayNotHasKey('banner_type', $gift);
        $this->assertLessThan(1024, strlen($json));
    }
}
