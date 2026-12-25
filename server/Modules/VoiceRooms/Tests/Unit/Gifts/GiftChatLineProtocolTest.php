<?php

namespace Modules\VoiceRooms\Tests\Unit\Gifts;

use Modules\VoiceRooms\Gifts\Services\GiftChatLine;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * The gift line is a PROTOCOL the client parses (gift_chat_line.dart), not
 * display text. These are the things about it that were actually broken on the
 * live path, plus the parse contract itself.
 */
class GiftChatLineProtocolTest extends TestCase
{
    /**
     * Verbatim from the app: gift_chat_line.dart, GiftChatLine._arabic.
     * If this ever has to change here, every client already in a room is
     * reading the old one.
     */
    private const CLIENT_ARABIC_PATTERN = '/^(\d+)\s*x\s*ارسل هدية\s*قيمتها\s*(\d+)\s*الى\s*(.+)$/u';

    private function parseLikeTheClient(string $text): array
    {
        $this->assertMatchesRegularExpression(
            self::CLIENT_ARABIC_PATTERN,
            trim($text),
            'The client parses this sentence; a line it cannot parse is shown raw in every language.',
        );

        preg_match(self::CLIENT_ARABIC_PATTERN, trim($text), $m);

        return ['count' => (int) $m[1], 'price' => (int) $m[2], 'to' => $m[3]];
    }

    /**
     * The live room's own line announced `count` and `unitPrice x count` and
     * left out the receiver multiplier: a 100-coin gift x2 to 3 receivers
     * debited 600 and announced "2 x ... 200".
     */
    public function test_multi_receiver_line_announces_units_times_receivers_and_the_full_debit(): void
    {
        $unitPrice = 100;
        $number = 2;
        $receivers = ['11', '22', '33'];

        // Exactly how GiftLogService::sendGift prices the send.
        $numberOfGift = $number * count($receivers);
        $totalPrice = $unitPrice * $numberOfGift;

        $parsed = $this->parseLikeTheClient(GiftChatLine::text($numberOfGift, $totalPrice, 'a , b , c'));

        $this->assertSame(6, $parsed['count']);
        $this->assertSame(600, $parsed['price']);
        $this->assertSame('a , b , c', $parsed['to']);
    }

    public function test_single_receiver_line_carries_the_receiver_name(): void
    {
        $parsed = $this->parseLikeTheClient(GiftChatLine::text(2, 200, 'Guest 8'));

        $this->assertSame(2, $parsed['count']);
        $this->assertSame(200, $parsed['price']);
        $this->assertSame('Guest 8', $parsed['to']);
    }

    /**
     * The sentence is translated by the READER. Built in the SENDER's locale
     * (__('gifts::api.sendGift')), a Turkish sender put Turkish words on a wire whose
     * only readers know Arabic and English.
     */
    public function test_the_sentence_does_not_change_with_the_senders_locale(): void
    {
        $first = null;

        foreach (['ar', 'en', 'tr', 'id', 'zh-CN'] as $locale) {
            App::setLocale($locale);
            $line = GiftChatLine::text(6, 600, 'Guest 8');
            $this->parseLikeTheClient($line);

            $first ??= $line;
            $this->assertSame($first, $line, "The wire changed shape in locale {$locale}.");
        }
    }

    public function test_an_audio_multi_receiver_send_uses_the_whole_room_sentinel(): void
    {
        $slot = GiftChatLine::recipientSlot('audio', ['11', '22'], collect([
            (object) ['name' => 'a'],
            (object) ['name' => 'b'],
        ]));

        $this->assertSame(GiftChatLine::WHOLE_ROOM, $slot);
        $this->assertSame(GiftChatLine::WHOLE_ROOM, $this->parseLikeTheClient(
            GiftChatLine::text(4, 400, $slot),
        )['to']);
    }

    public function test_a_live_multi_receiver_send_lists_the_picked_guests(): void
    {
        $slot = GiftChatLine::recipientSlot('live', ['11', '22'], collect([
            (object) ['name' => 'a'],
            (object) ['name' => 'b'],
        ]));

        $this->assertSame('a , b', $slot);
    }

    /**
     * `(.+)` — an empty recipient slot makes the whole line unparseable, so a
     * nameless receiver falls back to the sentinel instead of poisoning it.
     */
    public function test_an_empty_recipient_slot_still_parses(): void
    {
        $this->assertSame(
            GiftChatLine::WHOLE_ROOM,
            $this->parseLikeTheClient(GiftChatLine::text(1, 100, ''))['to'],
        );
    }

    /** The chat kits render `data['roomChat']` and nothing else. */
    public function test_the_frame_is_a_roomchat_message_the_kit_renders(): void
    {
        $sender = new User(['name' => 'Sender']);
        $sender->id = 77;

        $frame = json_decode(
            GiftChatLine::frame('gift-abc', $sender, GiftChatLine::text(6, 600, 'Guest 8'), ['type' => 'gift']),
            true,
        );

        $this->assertArrayHasKey('roomChat', $frame);
        $this->assertSame('chatMessage', $frame['roomChat']['message']);
        $this->assertSame('77', $frame['roomChat']['senderUserId']);
        $this->assertSame('gift-abc', $frame['roomChat']['messageID']);
        $this->assertSame('6 x ارسل هدية قيمتها 600 الى Guest 8', $frame['roomChat']['text']);
        $this->assertSame('gift', $frame['roomChat']['userData']['type']);
    }
}
