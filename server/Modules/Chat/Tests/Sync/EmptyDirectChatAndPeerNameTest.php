<?php

namespace Modules\Chat\Tests\Sync;

use Illuminate\Support\Facades\DB;
use Modules\Chat\Http\Controllers\SyncController;

class EmptyDirectChatAndPeerNameTest extends SyncTestCase
{
    private const ID_KEY = 'room_id';

    private function chatBetween(int $a, int $b, string $kind = 'friends'): int
    {
        $id = $this->makeRoom($a, $b, $kind);
        $this->addMember($id, $a);
        $this->addMember($id, $b);

        return $id;
    }

    private function list(int $as): array
    {
        return $this->decode((new SyncController())->rooms($this->requestAs($as)))['data'];
    }

    private function titles(int $as): array
    {
        return collect($this->list($as))->pluck('title', self::ID_KEY)->all();
    }

    public function test_a_direct_chat_nobody_wrote_in_is_not_listed_until_the_first_message(): void
    {
        $this->seedUser(1, 'Mona');
        $this->seedUser(2, 'Lina K');
        $chat = $this->chatBetween(1, 2, 'guest');

        $this->assertSame([], $this->titles(1));
        $this->assertSame([], $this->titles(2));

        $this->addMessage($chat, 1, 'hello');

        $this->assertSame([$chat => 'Lina K'], $this->titles(1));
        $this->assertSame([$chat => 'Mona'], $this->titles(2));
    }

    public function test_a_deleted_peer_is_a_translated_label_not_a_blank_or_a_number(): void
    {
        $this->seedUser(1, 'Mona');
        $this->seedUser(2, 'Gone');
        $chat = $this->chatBetween(1, 2);
        $this->addMessage($chat, 2, 'bye');
        DB::table('users')->where('id', 2)->update(['deleted_at' => now()]);

        $row = $this->list(1)[0];

        $this->assertSame(__('chat::api_responses.deleted_account'), $row['title']);
        $this->assertNull($row['peer_user_id']);
        $this->assertNull($row['avatar']);
        $this->assertNotSame('Gone', $row['title']);

        app()->setLocale('ar');
        $this->assertSame('حساب محذوف', $this->list(1)[0]['title']);
    }

    public function test_an_old_chat_with_messages_and_no_last_message_at_stays_listed(): void
    {
        $this->seedUser(1, 'Mona');
        $this->seedUser(2, 'Lina K');
        $chat = $this->chatBetween(1, 2);
        $this->addMessage($chat, 2, 'old');
        DB::table('chat_rooms')->where('id', $chat)->update(['last_message_at' => null]);

        $this->assertSame([$chat => 'Lina K'], $this->titles(1));
    }

    public function test_an_unnamed_peer_is_a_translated_label_with_the_number(): void
    {
        $this->seedUser(1, 'Mona');
        DB::table('users')->insert(['id' => 2, 'name' => null]);
        $chat = $this->chatBetween(1, 2);
        $this->addMessage($chat, 2, 'hi');

        $this->assertSame([$chat => 'User #2'], $this->titles(1));

        app()->setLocale('ar');
        $this->assertSame([$chat => 'مستخدم #2'], $this->titles(1));
    }
}
