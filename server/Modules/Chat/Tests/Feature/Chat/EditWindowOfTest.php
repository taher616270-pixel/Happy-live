<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Support\MessageEdit;
use Modules\Chat\Support\RoomKinds;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Modules\Chat\Tests\Support\StubRoomKind;
use Tests\TestCase;

/**
 * The minutes a message of a room may be edited, as the sync tells the phone: the panel's number for a private chat, the number its kind
 * answers for a shared room, and none for a room whose kind is gone (nobody edits there, and the phone is not told otherwise).
 */
final class EditWindowOfTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private const TYPE = 'stubroom';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->openChatSwitches('chat');
        DB::table('settings')->where('key', MessageEdit::KEY)->delete();
        RoomKinds::add(new StubRoomKind(self::TYPE, 42));
    }

    protected function tearDown(): void
    {
        RoomKinds::forget(self::TYPE);
        parent::tearDown();
    }

    private function room(string $type, ?int $peerId = null): ChatRoom
    {
        $id = (int) DB::table('chat_rooms')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'user_id2' => $peerId,
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ChatRoom::find($id);
    }

    public function test_a_private_chat_has_the_minutes_of_the_panel(): void
    {
        $peer = User::factory()->create();

        $this->assertSame(MessageEdit::DEFAULT_MINUTES, RoomKinds::editWindowOf($this->room('friends', $peer->id)));

        (new SettingsService())->set(MessageEdit::KEY, '60');
        $this->assertSame(60, RoomKinds::editWindowOf($this->room('friends', $peer->id)));
    }

    public function test_a_shared_room_has_the_minutes_its_kind_answers_not_the_ones_of_the_private_chat(): void
    {
        (new SettingsService())->set(MessageEdit::KEY, '60');

        $this->assertSame(42, RoomKinds::editWindowOf($this->room(self::TYPE)));
    }

    public function test_a_room_whose_kind_is_gone_has_no_minutes_and_not_the_default_ones(): void
    {
        $this->assertSame(0, RoomKinds::editWindowOf($this->room('nokind')));

        (new SettingsService())->set(MessageEdit::KEY, '60');
        $this->assertSame(0, RoomKinds::editWindowOf($this->room('nokind')), 'the panel of the private chat does not open a room that has no kind');
    }
}
