<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Tests\TestCase;

final class NoMessageTextTravelsOnTheUserChannelTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use \Modules\Chat\Tests\Support\RecordsPusherBatches;

    private const SECRET = 'SECRET-WORDS-91827';

    public function test_a_delete_tells_the_other_list_with_ids_and_a_count_never_with_words(): void
    {
        $this->giveTheChatItsPusherKeys();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        [$a, $b] = User::factory()->count(2)->create(['is_logout' => 0])->all();
        Sanctum::actingAs($a);
        $this->postJson('api/Chat-Message', ['user_id' => $b->id, 'message' => self::SECRET])->assertOk();
        $this->postJson('api/Chat-Message', ['user_id' => $b->id, 'message' => 'second'])->assertOk();
        $message = ChatMessage::where('user_id', $a->id)->oldest('id')->first();
        $spy = $this->recordPusher();

        $this->postJson('api/delete-Chat-Message', ['id' => [$message->id]])->assertOk();

        $onUsers = array_values(array_filter($spy->published(), fn ($e) => str_starts_with((string) $e['channel'], 'private-user.')));
        $this->assertNotEmpty($onUsers, 'the other side is told');
        foreach ($onUsers as $event) {
            $this->assertStringNotContainsString(self::SECRET, json_encode($event), 'no message text on the unencrypted user channel');
        }
        $card = array_values(array_filter($onUsers, fn ($e) => $e['name'] === 'card-delete-message'));
        $this->assertCount(1, $card);
        $data = is_string($card[0]['data']) ? json_decode($card[0]['data'], true) : $card[0]['data'];
        $this->assertEqualsCanonicalizing(['chat_room_id', 'server_seq', 'unread'], array_keys($data), 'a signal only: room, last sequence, count');
        $this->assertSame((int) $message->chat_room_id, $data['chat_room_id']);
        $this->assertSame(2, $data['unread'], 'the count is the receiver view: the two messages from the sender that the receiver has not read');
    }

    private const CARD_TITLE = 'CARD-TITLE-55213';

    /** @return array{0: User, 1: User, 2: ChatMessage, 3: string} the writer, the reader, the first message of the writer and the encrypted channel of the pair */
    private function aConversationWithOneMessage(): array
    {
        $this->giveTheChatItsPusherKeys();
        $this->openChatSwitches('chat');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        [$a, $b] = User::factory()->count(2)->create(['is_logout' => 0])->all();
        Sanctum::actingAs($a);
        $this->postJson('api/Chat-Message', ['user_id' => $b->id, 'message' => 'first'])->assertOk();

        return [$a, $b, ChatMessage::where('user_id', $a->id)->oldest('id')->first(), 'private-encrypted-chat.dm.' . min($a->id, $b->id) . '_' . max($a->id, $b->id)];
    }

    /** @return list<array{channel: string, name: string, data: mixed}> */
    private function onUserChannels(array $published): array
    {
        return array_values(array_filter($published, fn ($e) => str_starts_with((string) $e['channel'], 'private-user.')));
    }

    public function test_an_edit_tells_the_user_channels_with_a_signal_never_with_the_new_words_or_their_card(): void
    {
        \Modules\Chat\Tests\Support\FakeWeb::install()->page('https://news.example.com/story', '<head><meta property="og:title" content="' . self::CARD_TITLE . '"></head>');
        try {
            [, , $message, $pair] = $this->aConversationWithOneMessage();
            $spy = $this->recordPusher();

            $this->putJson('api/Chat-Message/' . $message->id, ['message_id' => $message->id, 'message' => self::SECRET . ' https://news.example.com/story'])->assertOk();

            $onUsers = $this->onUserChannels($spy->published());
            $this->assertNotEmpty($onUsers, 'the phones are told');
            foreach ($onUsers as $event) {
                $this->assertStringNotContainsString(self::SECRET, json_encode($event), 'no word of the edit on the unencrypted user channel');
                $this->assertStringNotContainsString(self::CARD_TITLE, json_encode($event), 'no card on the unencrypted user channel');
                $this->assertNotSame('message-edited', $event['name'], 'the edit event itself carries the words: it belongs to the encrypted channel');
            }
            $edit = array_values(array_filter($spy->published(), fn ($e) => $e['name'] === 'message-edited'));
            $this->assertSame([$pair], array_column($edit, 'channel'), 'the words ride the encrypted channel of the pair, once');
            $this->assertSame(self::SECRET . ' https://news.example.com/story', $edit[0]['data']['message']);
            $this->assertSame((int) $message->chat_room_id, $edit[0]['data']['server_room_id']);
            $signals = array_values(array_filter($onUsers, fn ($e) => $e['name'] === 'chat-updated'));
            $this->assertCount(2, $signals, 'each of the two users gets the signal that makes the phone catch the room up');
            foreach ($signals as $signal) {
                $this->assertEqualsCanonicalizing(['chat_room_id', 'server_seq', 'unread'], array_keys($signal['data']), 'a signal only: room, last sequence (none for an edit), count');
                $this->assertNull($signal['data']['server_seq']);
            }
        } finally {
            \Modules\Chat\Tests\Support\FakeWeb::uninstall();
        }
    }

    public function test_the_card_the_job_brings_rides_the_pair_channel_and_the_user_channels_get_only_which_message_has_it(): void
    {
        \Modules\Chat\Tests\Support\FakeWeb::install()->page('https://news.example.com/story', '<head><meta property="og:title" content="' . self::CARD_TITLE . '"></head>');
        try {
            [$a, $b, $message, $pair] = $this->aConversationWithOneMessage();
            $spy = $this->recordPusher();

            $this->putJson('api/Chat-Message/' . $message->id, ['message_id' => $message->id, 'message' => 'read https://news.example.com/story'])->assertOk();

            $cards = array_values(array_filter($spy->published(), fn ($e) => $e['name'] === 'link-preview'));
            $onPair = array_values(array_filter($cards, fn ($e) => $e['channel'] === $pair));
            $this->assertCount(1, $onPair, 'the card is told once, on the encrypted channel of the pair');
            $this->assertSame(self::CARD_TITLE, $onPair[0]['data']['link_preview']['title']);

            $onUsers = $this->onUserChannels($cards);
            $channels = array_column($onUsers, 'channel');
            sort($channels);
            $expected = ['private-user.' . $a->id, 'private-user.' . $b->id];
            sort($expected);
            $this->assertSame($expected, $channels);
            foreach ($onUsers as $event) {
                $this->assertSame(['id' => (int) $message->id, 'chat_room_id' => (int) $message->chat_room_id, 'server_seq' => (int) $message->server_seq], $event['data'], 'which message of which room has its card now, and nothing the page said');
                $this->assertStringNotContainsString(self::CARD_TITLE, json_encode($event));
            }
        } finally {
            \Modules\Chat\Tests\Support\FakeWeb::uninstall();
        }
    }
}
