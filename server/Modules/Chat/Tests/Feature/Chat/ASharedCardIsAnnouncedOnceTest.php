<?php

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Modules\Chat\Events\SharedToChats;
use Modules\Chat\Http\Services\ChatRoomService;
use Modules\Chat\Support\MessageTypes;
use Tests\TestCase;

class ASharedCardIsAnnouncedOnceTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use \Modules\Chat\Tests\Support\RegistersAShareCard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerTheShareCard();
        MessageTypes::register('other_card', 'chat', [], ['prefix' => 'share_other:', 'end' => 'Other', 'label' => 'Room']);
    }

    protected function tearDown(): void
    {
        $this->forgetTheShareCard();
        \App\Admin\Support\PanelSlots::forget(MessageTypes::PLACE, 'other_card');
        parent::tearDown();
    }

    private function announce(string $wire, string $type, array $to): void
    {
        $sender = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        app(ChatRoomService::class)->announceShare(['message' => $wire, 'url' => 'c.png'], $type, $sender->id, $to);
    }

    public function test_a_card_sent_to_two_people_is_announced_with_its_kind_target_and_count(): void
    {
        Event::fake([SharedToChats::class]);

        $this->announce("share_card:KEY:nice card\n:77:Card", 'one', [2, 3]);

        Event::assertDispatched(SharedToChats::class, fn ($e) => $e->type === 'test_card' && $e->targetId === 77 && $e->count === 2);
        Event::assertDispatchedTimes(SharedToChats::class, 1);
    }

    public function test_a_card_of_another_kind_carries_its_own_kind_so_a_listener_can_tell_them_apart(): void
    {
        Event::fake([SharedToChats::class]);

        $this->announce("share_other:KEY:x\n:77:Other", 'one', [2]);

        Event::assertDispatched(SharedToChats::class, fn ($e) => $e->type === 'other_card' && $e->targetId === 77);
        Event::assertNotDispatched(SharedToChats::class, fn ($e) => $e->type === 'test_card');
    }

    public function test_a_colon_in_the_title_still_finds_the_target(): void
    {
        Event::fake([SharedToChats::class]);

        $this->announce("share_card:KEY:watch: 10:30 tonight\n:91:Card", 'one', [2]);

        Event::assertDispatched(SharedToChats::class, fn ($e) => $e->targetId === 91 && $e->count === 1);
    }

    public function test_a_malformed_or_unregistered_wire_announces_nothing(): void
    {
        Event::fake([SharedToChats::class]);

        $this->announce("share_card:KEY:a:b:77:oops", 'one', [2]);
        $this->announce("share_nobody:KEY:x\n:77:Card", 'one', [2]);
        $this->announce('hello', 'one', [2]);

        Event::assertNotDispatched(SharedToChats::class);
    }
}
