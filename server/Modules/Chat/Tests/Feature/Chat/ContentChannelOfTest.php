<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Support\LinkPreview\LinkPreviews;
use Modules\Chat\Support\LinkPreview\LinkPreviewSettings;
use Modules\Chat\Support\LinkPreview\UpdateMessageLinkPreview;
use Modules\Chat\Support\RoomKinds;
use Modules\Chat\Tests\Support\FakeWeb;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Modules\Chat\Tests\Support\RecordsPusherBatches;
use Modules\Chat\Tests\Support\StubRoomKind;
use Tests\TestCase;

/**
 * Where the words and the cards of a room travel: the encrypted channel its kind names, never the own channel of a member (that one is not
 * encrypted). The chat never learns the name of a kind, so these run with a kind of their own, the way the chat is tested alone.
 */
final class ContentChannelOfTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;
    use RecordsPusherBatches;

    private const TYPE = 'stubroom';

    private const LINK = 'https://news.example.com/story';

    private const CARD_TITLE = 'KIND-CARD-TITLE-31415';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('public');
        config(['filesystems.default' => 'public', 'queue.default' => 'sync']);
        $this->openChatSwitches('chat');
        DB::table('settings')->where('key', LinkPreviewSettings::KEY)->delete();
        RoomKinds::add(new StubRoomKind(self::TYPE));
    }

    protected function tearDown(): void
    {
        RoomKinds::forget(self::TYPE);
        FakeWeb::uninstall();
        parent::tearDown();
    }

    private function room(string $type, ?int $ownerId = null, ?int $peerId = null): ChatRoom
    {
        $id = (int) DB::table('chat_rooms')->insertGetId([
            'user_id' => $ownerId ?? User::factory()->create()->id,
            'user_id2' => $peerId,
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ChatRoom::find($id);
    }

    private function member(ChatRoom $room, string $status): User
    {
        $user = User::factory()->create();
        DB::table('chat_room_members')->insert(['chat_room_id' => $room->id, 'user_id' => $user->id, 'role' => 'member', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    public function test_a_one_to_one_chat_has_the_encrypted_channel_of_its_pair(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $room = $this->room('friends', $b->id, $a->id);

        $this->assertSame('private-encrypted-chat.dm.' . min($a->id, $b->id) . '_' . max($a->id, $b->id), RoomKinds::contentChannelOf($room));
    }

    public function test_a_shared_room_has_the_channel_its_kind_names_and_a_room_whose_kind_is_gone_has_none(): void
    {
        $room = $this->room(self::TYPE);
        $orphan = $this->room('nokind');

        $this->assertSame('private-encrypted-' . self::TYPE . '.msg.' . $room->id, RoomKinds::contentChannelOf($room));
        $this->assertSame('', RoomKinds::contentChannelOf($orphan), 'nobody can read a room whose kind is not registered');
        $this->assertSame('', RoomKinds::contentChannelOf($this->room('friends')), 'no peer and a one-to-one type: no pair, no channel');
    }

    /** @return array{0: ChatRoom, 1: ChatMessage, 2: array<string, User>} */
    private function aRoomWithALinkAndItsReaders(string $type): array
    {
        FakeWeb::install()->page(self::LINK, '<head><meta property="og:title" content="' . self::CARD_TITLE . '"></head>');
        $owner = User::factory()->create();
        $room = $this->room($type, $owner->id);
        $readers = ['owner' => $owner, 'active' => $this->member($room, 'active'), 'muted' => $this->member($room, 'muted'), 'left' => $this->member($room, 'left'), 'banned' => $this->member($room, 'banned')];
        DB::table('chat_room_members')->insert(['chat_room_id' => $room->id, 'user_id' => $owner->id, 'role' => 'owner', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $message = ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $owner->id, 'message' => 'read ' . self::LINK, 'type' => 'message', 'kind' => 'user', 'server_seq' => 7]);

        return [$room, $message, $readers];
    }

    public function test_the_card_a_link_brings_to_a_shared_room_rides_the_channel_of_its_kind_and_a_member_channel_gets_only_which_message_has_it(): void
    {
        [$room, $message, $readers] = $this->aRoomWithALinkAndItsReaders(self::TYPE);
        $spy = $this->recordPusher();

        (new UpdateMessageLinkPreview($message->id, $readers['owner']->id))->handle(app(LinkPreviews::class));

        $cards = array_values(array_filter($spy->published(), fn ($e) => $e['name'] === 'link-preview'));
        $onKind = array_values(array_filter($cards, fn ($e) => $e['channel'] === 'private-encrypted-' . self::TYPE . '.msg.' . $room->id));
        $this->assertCount(1, $onKind, 'the card is told once, on the encrypted channel of the room');
        $this->assertSame(self::CARD_TITLE, $onKind[0]['data']['link_preview']['title']);
        $this->assertSame((int) $message->id, $onKind[0]['data']['id']);

        $onUsers = array_values(array_filter($cards, fn ($e) => str_starts_with((string) $e['channel'], 'private-user.')));
        $told = array_column($onUsers, 'channel');
        sort($told);
        $expected = array_map(fn (User $u) => 'private-user.' . $u->id, [$readers['owner'], $readers['active'], $readers['muted']]);
        sort($expected);
        $this->assertSame($expected, $told, 'every member who reads the room is told, not the one who left nor the one who is banned');
        foreach ($onUsers as $event) {
            $this->assertSame(['id' => (int) $message->id, 'chat_room_id' => (int) $room->id, 'server_seq' => 7], $event['data'], 'which message of which room has its card now, and nothing the page said');
            $this->assertStringNotContainsString(self::CARD_TITLE, json_encode($event), 'no word of the page on the unencrypted member channel');
        }
        $this->assertCount(count($cards), array_merge($onKind, $onUsers), 'no other channel was told');
    }

    public function test_the_card_a_link_brings_to_a_room_whose_kind_is_gone_is_told_to_nobody(): void
    {
        [, $message, $readers] = $this->aRoomWithALinkAndItsReaders(self::TYPE);
        RoomKinds::forget(self::TYPE);
        $spy = $this->recordPusher();

        (new UpdateMessageLinkPreview($message->id, $readers['owner']->id))->handle(app(LinkPreviews::class));

        $this->assertSame([], $spy->published(), 'a closed room is not read, so nobody is told and no word of the page goes out');
        $this->assertNotNull(DB::table('chat_messages')->where('id', $message->id)->value('link_preview'), 'the card is still saved on the row');
    }
}
