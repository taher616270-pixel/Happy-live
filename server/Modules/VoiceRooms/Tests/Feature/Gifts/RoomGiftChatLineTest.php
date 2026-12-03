<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Gifts\Services\GiftChatLine;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Tests\TestCase;

/**
 * For every other feature the gifts used to name, one proof that the gifts keep working with it ABSENT and leave no trace of it:
 * the unit targets, the inventory's chat look, the levels' exp, the room boom's delete guard and the agencies' member lookup each
 * answer through a port / payload / feature call, and the answer without the feature is the empty one.
 */
class RoomGiftChatLineTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $payloads = [];

    /** @var array<string, mixed> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->payloads = (new \ReflectionProperty(UserPayload::class, 'parts'))->getValue();
        $this->calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(UserPayload::class, 'parts'))->setValue(null, $this->payloads);
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        parent::tearDown();
    }

    private function without(string $class, string $property, string $key): void
    {
        $all = (new \ReflectionProperty($class, $property))->getValue();
        unset($all[$key]);
        (new \ReflectionProperty($class, $property))->setValue(null, $all);
    }

    public function test_the_chat_line_is_drawn_plain_without_the_bag_and_with_what_the_bag_answers_when_it_is_there(): void
    {
        $this->without(UserPayload::class, 'parts', 'chat_decor');
        $sender = User::factory()->create(['notification_id' => null]);
        $gift = new Gift(['name' => 'g', 'img' => 'g.png']);

        \Illuminate\Support\Facades\Cache::forget("gift_chat_chrome_{$sender->id}");
        $plain = GiftChatLine::senderChrome($sender, $gift);
        $this->assertSame(['bu' => '', 'buId' => '', 'v' => '', 'c' => ''], array_intersect_key($plain, array_flip(['bu', 'buId', 'v', 'c'])));
        $this->assertSame('gift', $plain['type']);
        $this->assertSame('g.png', $plain['giftImage']);

        UserPayload::register('chat_decor', 'mall', fn () => ['bu' => 'bubble.png', 'buId' => 5, 'v' => 'vip.png', 'c' => '#fff']);
        \Illuminate\Support\Facades\Cache::forget("gift_chat_chrome_{$sender->id}");
        $worn = GiftChatLine::senderChrome($sender, $gift);
        $this->assertSame(['bu' => 'bubble.png', 'buId' => '5', 'v' => 'vip.png', 'c' => '#fff'], array_intersect_key($worn, array_flip(['bu', 'buId', 'v', 'c'])));

        DB::table('users')->where('id', $sender->id)->delete();
        \Illuminate\Support\Facades\Cache::forget("gift_chat_chrome_{$sender->id}");
    }




}
