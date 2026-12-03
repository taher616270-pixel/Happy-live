<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Support\MessageEdit;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The writer of a message in a private chat changes its words, like WhatsApp: the other person sees the new words and "Edited" at
 * the same moment, a phone that was away gets it in the sync, the window is the panel's number (15 minutes, 0 is off), and the
 * edit takes no seq. One route does it (the old one), so the first app keeps working.
 */
final class ChatMessageEditTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use \Modules\Chat\Tests\Support\RecordsPusherBatches;
    use \Modules\Chat\Tests\Support\RegistersAShareCard;
    use AppliesPanelBans;

    private User $a;

    private User $b;

    private ChatRoom $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches('chat');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        DB::table('settings')->where('key', MessageEdit::KEY)->delete();
        Carbon::setTestNow();
        [$this->a, $this->b] = User::factory()->count(2)->create(['is_logout' => 0])->all();
        $this->room = ChatRoom::create(['user_id' => $this->a->id, 'user_id2' => $this->b->id, 'type' => 'friends']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function say(string $text = 'first words', array $extra = [], ?User $by = null, ?ChatRoom $room = null, string $ago = '1 minute'): ChatMessage
    {
        $room ??= $this->room;
        $seq = (int) $room->fresh()->last_seq + 1;
        $message = ChatMessage::create(array_merge([
            'chat_room_id' => $room->id, 'user_id' => ($by ?? $this->a)->id, 'message' => $text, 'type' => 'message', 'kind' => 'user',
            'status' => 'sended', 'server_seq' => $seq,
        ], $extra));
        DB::table('chat_messages')->where('id', $message->id)->update(['created_at' => now()->sub($ago), 'updated_at' => now()->sub($ago)]);
        $room->update(['last_seq' => $seq, 'last_message_id' => $message->id, 'last_message_at' => now()]);

        return $message->fresh();
    }

    private function edit(User $who, ChatMessage $message, string $text, bool $inAddressOnly = false): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($who);

        return $this->putJson('api/Chat-Message/' . $message->id, $inAddressOnly ? ['message' => $text] : ['message_id' => $message->id, 'message' => $text]);
    }

    public function test_the_writer_edits_inside_the_window_and_the_row_says_when_without_taking_a_seq(): void
    {
        $message = $this->say();
        $lastSeq = $this->room->fresh()->last_seq;

        $this->edit($this->a, $message, 'second words')->assertOk()->assertJsonPath('data.message', 'second words');

        $row = $message->fresh();
        $this->assertSame('second words', $row->message);
        $this->assertNotNull($row->edited_at);
        $this->assertSame($message->server_seq, $row->server_seq);
        $this->assertSame($lastSeq, $this->room->fresh()->last_seq, 'an edit takes no seq');
    }

    public function test_the_message_may_be_named_in_the_address_alone(): void
    {
        $message = $this->say();

        $this->edit($this->a, $message, 'in the address', true)->assertOk();

        $this->assertSame('in the address', $message->fresh()->message);
    }

    private function pairChannel(): string
    {
        return 'private-encrypted-chat.dm.' . min($this->a->id, $this->b->id) . '_' . max($this->a->id, $this->b->id);
    }

    public function test_the_new_words_ride_the_encrypted_channel_of_the_pair_once_for_both_sides(): void
    {
        $spy = $this->recordPusher();
        $message = $this->say();

        $this->edit($this->a, $message, 'second words')->assertOk();

        $told = array_values(array_filter($spy->published(), fn ($e) => $e['name'] === 'message-edited'));
        $this->assertSame([$this->pairChannel()], array_column($told, 'channel'), 'told once, on the channel only the two of them can open: the other person and the writer other phones are on it');
        $data = $told[0]['data'];
        $this->assertSame($message->id, $data['message_id']);
        $this->assertSame($message->id, $data['server_message_id']);
        $this->assertSame($this->room->id, $data['server_room_id']);
        $this->assertSame('second words', $data['message']);
        $this->assertNotNull($data['edited_at']);
    }

    public function test_each_user_channel_gets_a_signal_without_words_and_without_a_seq_so_the_phone_catches_the_room_up(): void
    {
        $spy = $this->recordPusher();
        $message = $this->say();

        $this->edit($this->a, $message, 'second words')->assertOk();

        $signals = array_values(array_filter($spy->published(), fn ($e) => str_starts_with((string) $e['channel'], 'private-user.')));
        $channels = array_column($signals, 'channel');
        sort($channels);
        $expected = ['private-user.' . $this->a->id, 'private-user.' . $this->b->id];
        sort($expected);
        $this->assertSame($expected, $channels, 'the other person and the writer other phones, nothing else');
        $byChannel = array_column($signals, null, 'channel');
        foreach ($signals as $signal) {
            $this->assertSame('chat-updated', $signal['name']);
            $this->assertNull($signal['data']['server_seq'], 'no seq (an edit takes none): the phone has nothing to compare and catches the room up');
            $this->assertEqualsCanonicalizing(['chat_room_id', 'server_seq', 'unread'], array_keys($signal['data']), 'the list signal of every message: room, seq and count, never words');
            $this->assertSame($this->room->id, $signal['data']['chat_room_id']);
        }
        $this->assertSame(0, $byChannel['private-user.' . $this->a->id]['data']['unread'], 'the writer has nothing unread: the one message is his own');
        $this->assertSame(1, $byChannel['private-user.' . $this->b->id]['data']['unread'], 'the other person has the one message unread');
    }

    public function test_the_same_words_change_nothing_and_tell_nobody(): void
    {
        $spy = $this->recordPusher();
        $message = $this->say();

        $this->edit($this->a, $message, 'first words')->assertOk();

        $this->assertNull($message->fresh()->edited_at);
        $this->assertSame([], array_filter($spy->published(), fn ($e) => $e['name'] === 'message-edited'));
    }

    public function test_only_the_writer_edits(): void
    {
        $spy = $this->recordPusher();
        $message = $this->say();

        $this->edit($this->b, $message, 'hacked')->assertStatus(404);

        $this->assertSame('first words', $message->fresh()->message);
        $this->assertNull($message->fresh()->edited_at);
        $this->assertSame([], $spy->published());
    }

    public function test_a_stranger_cannot_edit_a_message_of_a_chat_that_is_not_his(): void
    {
        $stranger = User::factory()->create(['is_logout' => 0]);
        $message = $this->say();

        $this->edit($stranger, $message, 'hacked')->assertStatus(404);

        $this->assertSame('first words', $message->fresh()->message);
    }

    public function test_the_window_is_fifteen_minutes_unless_the_panel_says_otherwise_and_zero_turns_editing_off(): void
    {
        $old = $this->say('old words', [], null, null, '16 minutes');
        $this->edit($this->a, $old, 'late')->assertStatus(422);
        $this->assertSame('old words', $old->fresh()->message);

        (new \App\Services\SettingsService())->set(MessageEdit::KEY, '60');
        $this->edit($this->a, $old, 'now in time')->assertOk();
        $this->assertSame('now in time', $old->fresh()->message);

        $tooOld = $this->say('older', [], null, null, '61 minutes');
        $this->edit($this->a, $tooOld, 'late')->assertStatus(422);

        (new \App\Services\SettingsService())->set(MessageEdit::KEY, '0');
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        $fresh = $this->say('fresh', [], null, null, '0 seconds');
        $this->edit($this->a, $fresh, 'changed')->assertStatus(422);
        $this->assertSame('fresh', $fresh->fresh()->message);
        $this->assertSame(0, MessageEdit::windowMinutes());
    }

    public function test_the_window_closes_to_the_second_at_fifteen_minutes_and_at_the_number_the_panel_sets(): void
    {
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        $inside = $this->say('in time', [], null, null, '14 minutes 59 seconds');
        $outside = $this->say('too late', [], null, null, '15 minutes 1 second');
        $this->edit($this->a, $inside, 'changed')->assertOk();
        $this->edit($this->a, $outside, 'changed')->assertStatus(422);
        $this->assertSame('too late', $outside->fresh()->message);

        (new \App\Services\SettingsService())->set(MessageEdit::KEY, '60');
        $insideHour = $this->say('in the hour', [], null, null, '59 minutes 59 seconds');
        $afterHour = $this->say('after the hour', [], null, null, '60 minutes 1 second');
        $this->edit($this->a, $insideHour, 'changed')->assertOk();
        $this->edit($this->a, $afterHour, 'changed')->assertStatus(422);
        $this->assertSame('after the hour', $afterHour->fresh()->message);
    }

    public function test_a_stored_window_that_is_not_a_number_or_is_beyond_the_ceiling_falls_back_to_fifteen(): void
    {
        foreach (['abc', '-3', '99999', ''] as $bad) {
            (new \App\Services\SettingsService())->set(MessageEdit::KEY, $bad);
            $this->assertSame(15, MessageEdit::windowMinutes(), "[{$bad}]");
        }
    }

    public function test_a_message_removed_for_everyone_or_by_its_writer_cannot_be_edited(): void
    {
        $forAll = $this->say('gone', ['user_1_deleted' => now(), 'user_2_deleted' => now()]);
        $forMe = $this->say('hidden by me', ['user_1_deleted' => now()]);

        $this->edit($this->a, $forAll, 'back')->assertStatus(404);
        $this->edit($this->a, $forMe, 'back')->assertStatus(404);

        $this->assertSame('gone', $forAll->fresh()->message);
        $this->assertSame('hidden by me', $forMe->fresh()->message);
    }

    public function test_what_is_not_words_is_refused(): void
    {
        $photo = $this->say('caption', ['type' => 'img']);
        $system = $this->say('someone joined', ['kind' => 'system']);

        foreach ([$photo, $system] as $row) {
            $this->edit($this->a, $row, 'changed')->assertStatus(422);
            $this->assertNull($row->fresh()->edited_at);
        }
    }

    public function test_a_shared_card_is_not_words_and_is_never_edited_as_text(): void
    {
        $this->registerTheShareCard();
        try {
            $card = $this->say('share_card:A room:12:Card');
            $this->assertTrue(\Modules\Chat\Support\ShareWire::looksLikeShare($card->message), 'the body is the card of a kind that is registered');

            $this->edit($this->a, $card, 'changed')->assertStatus(422);

            $this->assertSame('share_card:A room:12:Card', $card->fresh()->message);
            $this->assertNull($card->fresh()->edited_at);
        } finally {
            $this->forgetTheShareCard();
        }
    }

    /**
     * A card is judged by how the body begins, not by whether the rest of it is whole. The app's MessageEditRule test holds the same list of bodies, so "Edit" is never
     * offered where this answers 422, and is offered where it answers 200.
     */
    public function test_a_body_that_begins_as_a_card_is_a_card_even_when_its_shape_is_broken_and_words_that_only_mention_it_are_words(): void
    {
        $this->registerTheShareCard();
        try {
            foreach (['share_card:A room:12:Card', 'share_card:', 'share_card:SECRETKEY:A room:twelve:Card', 'share_card:SECRETKEY:A room:12:Reel', 'share_card:SECRETKEY:A room:12:Card'] as $body) {
                $card = $this->say($body);
                $this->assertTrue(\Modules\Chat\Support\ShareWire::looksLikeShare($body), $body);

                $this->edit($this->a, $card, 'changed')->assertStatus(422);

                $this->assertSame($body, $card->fresh()->message, $body);
                $this->assertNull($card->fresh()->edited_at, $body);
            }

            $mention = $this->say('look at share_card:SECRETKEY:A room:12:Card');
            $this->assertFalse(\Modules\Chat\Support\ShareWire::looksLikeShare($mention->message));

            $this->edit($this->a, $mention, 'changed')->assertOk();

            $this->assertSame('changed', $mention->fresh()->message);
        } finally {
            $this->forgetTheShareCard();
        }
    }

    public function test_an_empty_text_is_refused(): void
    {
        $message = $this->say();

        foreach (['', '   '] as $blank) {
            $this->edit($this->a, $message, $blank)->assertStatus(422);
        }
        $this->assertSame('first words', $message->fresh()->message);
    }

    public function test_a_message_of_a_room_that_is_not_one_to_one_is_not_edited_here(): void
    {
        $group = ChatRoom::create(['user_id' => null, 'user_id2' => null, 'type' => 'group']);
        $row = $this->say('group words', [], null, $group);

        $this->edit($this->a, $row, 'changed')->assertStatus(422);

        $this->assertSame('group words', $row->fresh()->message);
    }

    public function test_the_route_carries_the_write_ban_and_a_throttle_and_a_banned_writer_is_refused(): void
    {
        $this->assertRouteCarriesRestriction('PUT', 'api/Chat-Message/1', 'write');
        $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create('api/Chat-Message/1', 'PUT'));
        $this->assertNotEmpty(preg_grep('/^throttle:/', $route->gatherMiddleware()));

        $writer = $this->appUser();
        $other = $this->appUser();
        $room = ChatRoom::create(['user_id' => $writer->id, 'user_id2' => $other->id, 'type' => 'friends']);
        $row = $this->say('mine', [], $writer, $room);
        $this->applyPanelBan($writer, ['duration' => 'permanent', 'restrictions' => ['write']]);

        $this->assertRefusedByRestriction($writer, 'PUT', 'api/Chat-Message/' . $row->id, ['message_id' => $row->id, 'message' => 'changed']);
        $this->assertSame('mine', $row->fresh()->message);
    }

    public function test_after_a_block_the_edit_does_not_reach_the_one_who_blocked(): void
    {
        $message = $this->say();
        \App\Support\AccessGates::register('profile', 'dm.open', fn (int $caller, int $other): bool => $other === $this->b->id || $caller === $this->b->id);
        try {
            $this->edit($this->a, $message, 'changed')->assertStatus(403);
        } finally {
            \App\Support\AccessGates::flush();
        }

        $this->assertSame('first words', $message->fresh()->message);
    }

    public function test_a_phone_that_was_offline_gets_the_edit_in_the_sync(): void
    {
        $message = $this->say();
        $since = now()->subSecond()->timestamp;
        $this->edit($this->a, $message, 'second words')->assertOk();

        Sanctum::actingAs($this->b);
        $body = $this->getJson("api/v1/rooms/{$this->room->id}/messages?since_seq={$message->server_seq}&edited_since={$since}")->assertOk()->json();

        $this->assertSame([], $body['data']);
        $this->assertCount(1, $body['edits']);
        $this->assertSame($message->id, $body['edits'][0]['id']);
        $this->assertSame('second words', $body['edits'][0]['message']);
        $this->assertNotNull($body['edits'][0]['edited_at']);
    }

    public function test_edits_in_the_same_second_are_never_skipped_by_the_cursor(): void
    {
        $rows = [$this->say('one'), $this->say('two'), $this->say('three')];
        $at = now()->startOfSecond();
        Carbon::setTestNow($at);
        foreach ($rows as $row) {
            $this->edit($this->a, $row, $row->message . ' changed')->assertOk();
        }
        Carbon::setTestNow();

        Sanctum::actingAs($this->b);
        $from = $at->timestamp;
        $seq = $rows[2]->server_seq;
        $all = $this->getJson("api/v1/rooms/{$this->room->id}/messages?since_seq={$seq}&edited_since={$from}")->json('edits');
        $this->assertSame(array_column($rows, 'id'), array_column($all, 'id'), 'the three edited in one second, in order');

        $rest = $this->getJson("api/v1/rooms/{$this->room->id}/messages?since_seq={$seq}&edited_since={$from}&edited_after_id={$rows[0]->id}")->json('edits');
        $this->assertSame([$rows[1]->id, $rows[2]->id], array_column($rest, 'id'), 'after the first, the other two of the same second');
    }

    public function test_two_edits_in_the_same_second_both_land_and_the_last_words_stay(): void
    {
        $spy = $this->recordPusher();
        $message = $this->say();
        Carbon::setTestNow(now()->startOfSecond());

        $this->edit($this->a, $message, 'second words')->assertOk();
        $this->edit($this->a, $message, 'third words')->assertOk();

        $this->assertSame('third words', $message->fresh()->message);
        $words = array_column(array_column(array_filter($spy->published(), fn ($e) => $e['name'] === 'message-edited' && $e['channel'] === $this->pairChannel()), 'data'), 'message');
        $this->assertSame(['second words', 'third words'], array_values($words), 'the other side is told of each, in order');
    }

    public function test_the_card_a_link_brings_reaches_the_phones_behind_the_edit_event_that_says_there_is_no_card_yet_never_before_it(): void
    {
        config(['queue.default' => 'sync']);
        \Modules\Chat\Tests\Support\FakeWeb::install()->page('https://news.example.com/story', '<head><meta property="og:title" content="Big story"></head>');
        try {
            $spy = $this->recordPusher();
            $message = $this->say('no link yet');

            $this->edit($this->a, $message, 'read https://news.example.com/story')->assertOk();

            $names = [];
            foreach ($spy->batches as $batch) {
                foreach ($batch as $event) {
                    $names[] = $event['name'];
                }
            }
            $edited = array_search('message-edited', $names, true);
            $card = array_search('link-preview', $names, true);
            $this->assertNotFalse($edited, 'the edit event went out');
            $this->assertNotFalse($card, 'the card went out');
            $this->assertLessThan($card, $edited, 'the card comes after the event that says there is no card yet: ' . implode(', ', $names));
        } finally {
            \Modules\Chat\Tests\Support\FakeWeb::uninstall();
        }
    }

    public function test_words_longer_than_the_limit_by_letters_or_by_bytes_are_refused_and_the_message_keeps_its_words(): void
    {
        $message = $this->say('first words');

        foreach ([str_repeat('a', 20001), str_repeat('😀', 16384)] as $long) {
            $this->edit($this->a, $message, $long)->assertStatus(422);
        }
        $this->assertSame('first words', $message->fresh()->message);

        $this->edit($this->a, $message, str_repeat('😀', 16383))->assertOk();
    }

    public function test_a_link_in_the_new_words_brings_its_card_and_words_without_a_link_drop_it(): void
    {
        \Modules\Chat\Tests\Support\FakeWeb::install()->page('https://news.example.com/story', '<head><meta property="og:title" content="Big story"></head>');
        try {
            $spy = $this->recordPusher();
            $message = $this->say('no link yet');

            $this->edit($this->a, $message, 'read https://news.example.com/story')->assertOk();
            $this->assertSame('Big story', $message->fresh()->link_preview['title'] ?? null);

            $this->edit($this->a, $message, 'no link any more')->assertOk();
            $this->assertNull($message->fresh()->link_preview);
            $last = array_values(array_filter($spy->published(), fn ($e) => $e['name'] === 'message-edited' && $e['channel'] === $this->pairChannel()));
            $this->assertNull(end($last)['data']['link_preview'], 'the event says there is no card now');
        } finally {
            \Modules\Chat\Tests\Support\FakeWeb::uninstall();
        }
    }
}
