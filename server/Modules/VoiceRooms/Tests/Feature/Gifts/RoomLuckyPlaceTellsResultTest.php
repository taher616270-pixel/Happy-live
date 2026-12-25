<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Events\Ticker;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Modules\Gifts\Entities\Gift;
use Modules\LuckyGifts\Contracts\TellsLuckyResult;
use Modules\LuckyGifts\Support\LuckyTarget;
use Modules\VoiceRooms\Gifts\Lucky\RoomLuckyPlace;
use Modules\VoiceRooms\Gifts\Support\GiftRoom;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The result of a lucky win in a room or a live is told to the people in it BY THE SERVER, with the numbers the lucky engine worked out:
 * the win frame and, for a win big enough, the sound frame. They go to the stream (the people inside), never to the app-wide ticker.
 */
#[Group('needs:LuckyGifts')]
class RoomLuckyPlaceTellsResultTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<array> */
    private array $pushed = [];

    private mixed $callsBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $this->callsBefore = $property->getValue();
        // the rooms own this call (FeatureCalls refuses a second owner): take their entry out for the test, tearDown puts all back
        $without = $this->callsBefore;
        unset($without['rooms.push_stream_data']);
        $property->setValue(null, $without);
        FeatureCalls::register('rooms.push_stream_data', 'test', function (...$args): void {
            $this->pushed[] = $args;
        });
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->callsBefore);
        parent::tearDown();
    }

    private function room(): GiftRoom
    {
        return new GiftRoom(
            id: 4711, uid: 9, type: 'audio', mode: 3, name: 'r', cover: 'c.png',
            hasPassword: true, passwordSet: true, charismaOn: false,
            model: null, background: static fn (): string => 'b.png', owner: static fn () => 1,
        );
    }

    private function tell(array $over = []): User
    {
        $sender = User::factory()->create(['name' => 'Guest 8']);
        $gift = new Gift(['name' => 'Rose']);
        $result = $over + ['win_id' => 'lr_1', 'gift' => $gift, 'win_times' => 60, 'win_coins' => 12345, 'announce' => 2000, 'sound' => true, 'reject_client_frames' => false, 'receiver_name' => 'Guest 3', 'receivers_ids' => [5, 6]];
        (new RoomLuckyPlace('audio'))->tellResult(new LuckyTarget(id: 4711, handle: $this->room()), $sender, $result);

        return $sender;
    }

    public function test_the_room_place_can_be_told_a_result(): void
    {
        $this->assertInstanceOf(TellsLuckyResult::class, new RoomLuckyPlace('audio'));
    }

    public function test_the_win_and_the_sound_go_to_the_room_with_the_engines_numbers_in_the_senders_name(): void
    {
        Event::fake([Ticker::class]);

        $sender = $this->tell();

        $frames = [];
        foreach ($this->pushed as $args) {
            $this->assertSame('4711', (string) $args[0], 'to the room it was won in');
            $content = json_decode(json_decode($args[1], true)['MessageContent'], true)['messageContent'];
            $frames[$content['message']] = $content;
        }

        $this->assertSame(['lucky_gift_result', 'lucky_gift_winner', 'play_lucky_gift_winner_sound'], array_keys($frames));
        foreach (['lucky_gift_result', 'lucky_gift_winner'] as $type) {
            $win = $frames[$type];
            $this->assertSame([(string) $sender->id, 'lr_1', 60, 12345, 'Guest 8', 'Rose', false], [$win['senderId'], $win['win_id'], $win['winTimes'], $win['winCoins'], $win['senderName'], $win['giftName'], $win['rejectClientFrames']], $type);
        }
        $this->assertSame(['Guest 3', ['5', '6']], [$frames['lucky_gift_result']['receiverName'], $frames['lucky_gift_result']['receiversId']]);
        $this->assertSame((string) $sender->id, $frames['play_lucky_gift_winner_sound']['senderId']);
        Event::assertNotDispatched(Ticker::class);
    }

    public function test_a_win_below_the_sound_threshold_sends_no_sound_frame(): void
    {
        $this->tell(['sound' => false, 'win_coins' => 100, 'win_times' => 55]);

        $this->assertCount(2, $this->pushed, 'the result and the winner banner, no sound');
    }

    public function test_a_small_win_is_a_result_only_no_banner_and_no_sound(): void
    {
        $this->tell(['sound' => false, 'win_coins' => 100, 'win_times' => 3]);

        $this->assertCount(1, $this->pushed);
        $content = json_decode(json_decode($this->pushed[0][1], true)['MessageContent'], true)['messageContent'];
        $this->assertSame(['lucky_gift_result', 100, 3], [$content['message'], $content['winCoins'], $content['winTimes']]);
    }

    public function test_a_win_of_exactly_fifty_times_gets_the_winner_banner_and_forty_nine_does_not(): void
    {
        $this->tell(['sound' => false, 'win_coins' => 100, 'win_times' => 50]);
        $types = [];
        foreach ($this->pushed as $args) {
            $types[] = json_decode(json_decode($args[1], true)['MessageContent'], true)['messageContent']['message'];
        }
        $this->assertSame(['lucky_gift_result', 'lucky_gift_winner'], $types, '50 times is the first win that gets the banner (>= 50)');

        $this->pushed = [];
        $this->tell(['sound' => false, 'win_coins' => 100, 'win_times' => 49]);
        $this->assertCount(1, $this->pushed, '49 times is the result only');
    }

    public function test_the_panel_switch_travels_on_every_frame(): void
    {
        $this->tell(['reject_client_frames' => true]);

        foreach ($this->pushed as $args) {
            $content = json_decode(json_decode($args[1], true)['MessageContent'], true)['messageContent'];
            $this->assertTrue($content['rejectClientFrames']);
        }
    }
}
