<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\VoiceRooms\Tests\Concerns\GiftFrameOutboxRows;

/**
 * THE GIFT LINE IN THE COMMENTS IS THE SERVER'S TOO — AND ITS NUMBER IS THE
 * ONE THAT LEFT THE WALLET.
 *
 * The line ("N x ارسل هدية قيمتها P الى X") used to be published by the CLIENT
 * on the ordinary chat wire. Three things followed:
 *
 *   * any client could publish one without paying anything — the text is the
 *     whole protocol, and the chat wire is peer-to-peer (the kit itself calls
 *     `text` "UNTRUSTED, peer-supplied input relayed verbatim");
 *   * the live room composed its own numbers as `count` and
 *     `unitPrice x count`, dropping the receiver multiplier the backend
 *     charges: 100 coins x2 to 3 guests debited 600 and announced "2 x ... 200"
 *     (live_gift_transport.dart, GiftSendRequest.totalCost);
 *   * a sender whose app died between the 200 and the chat publish paid for a
 *     gift the room never read about.
 *
 * All three close the same way: the server builds the sentence from the same
 * `$numberOfGift` / `$totalPrice` it charged, and ships it on the after-commit
 * frame job next to the animation.
 *
 * The rollout is what the first test guards. A backend that writes the line
 * for a client that ALSO writes it shows two lines per gift, so the line is
 * published only for a send that asked for it (`server_gift_line`) — one send,
 * one author, in any mix of app versions.
 *
 * @see Modules/Gifts/Services/GiftChatLine.php
 * @see Modules/Gifts/Services/GiftLogService.php
 * @see app/lib/src/features/room/presentation/component/messages/gift_chat_line.dart
 */
class GiftLineIsWrittenByTheServerTest extends RegressionTestCase
{
    use GiftFrameOutboxRows;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberFrameRowFloor();
    }

    private function gift(int $price = 100): Gift
    {
        return Gift::factory()->create([
            'name'       => 'QA-GIFT-LINE',
            'price'      => $price,
            'type'       => 1,
            'vip_level'  => 0,
            'img'        => 'files/gift.png',
            'show_img'   => 'files/gift.svga',
            'image_type' => 'svga',
        ]);
    }

    private function roomOwnedBy(User $owner, string $type = 'audio'): int
    {
        return DB::table('rooms')->insertGetId([
            'numid'      => (string) random_int(100000, 999999),
            'uid'        => $owner->id,
            'room_name'  => 'QA-ROOM',
            'type'       => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function sendRequest(
        int $roomId,
        Gift $gift,
        User $sender,
        array $receivers,
        int $num = 1,
        ?bool $serverGiftLine = null,
    ): Request {
        $payload = [
            'place_id' => $roomId,
            'id'      => $gift->id,
            'num'     => $num,
            'toUid'   => implode(',', $receivers),
        ];

        // Absent, not false: that is exactly what an app built before this
        // change sends.
        if ($serverGiftLine !== null) {
            $payload['server_gift_line'] = $serverGiftLine ? '1' : '0';
        }

        $request = Request::create('/', 'POST', $payload);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    private function pinSettings(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
    }

    /** Every frame the room was told to render, decoded. */
    private function publishedFrames(): array
    {
        // the room's frames are an outbox row a worker publishes after the commit; Queue::fake() holds the worker back, so it is run here, in order
        $this->runTheFrameRows();

        $out = [];

        foreach (Queue::pushedJobs()[SendRoomDataJob::class] ?? [] as $pushed) {
            $frames = new \ReflectionProperty($pushed['job'], 'jsonFrames');
            $frames->setAccessible(true);

            foreach ($frames->getValue($pushed['job']) as $json) {
                $out[] = json_decode($json, true);
            }
        }

        return $out;
    }

    private function chatFrames(): array
    {
        return array_values(array_filter(
            $this->publishedFrames(),
            static fn (array $f): bool => isset($f['roomChat']),
        ));
    }

    private function giftFrame(): array
    {
        foreach ($this->publishedFrames() as $frame) {
            if (($frame['messageContent']['message'] ?? null) === 'showGifts') {
                return $frame['messageContent'];
            }
        }

        $this->fail('no showGifts frame was published');
    }

    // ─────────────────────── the rollout: never two lines ───────────────────

    /**
     * An app that still writes its own line must not receive one from the
     * server, or every gift reads twice in the comments for the whole rollout
     * window.
     */
    public function test_a_client_that_did_not_ask_gets_no_line_from_the_server(): void
    {
        $this->pinSettings();
        Queue::fake();

        $sender   = $this->makeUser(['coin_balance' => 9000]);
        $receiver = $this->makeUser();
        $gift     = $this->gift(100);
        $roomId   = $this->roomOwnedBy($this->makeUser());

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id], num: 2),
            new UpdateUserWhenSendGift()
        );

        $this->assertSame([], $this->chatFrames(), 'the old app publishes its own line; a second one is a duplicate');
        $this->assertArrayNotHasKey(
            'chat_line',
            $this->giftFrame(),
            'the gift frame stays byte-identical for clients that never asked'
        );
    }

    // ─────────────────────── the number that was charged ────────────────────

    /**
     * The live bug in the shape it was reported: 3 receivers, 100-coin gift,
     * x2 — 600 leaves the wallet and the comments used to announce "2 x ...
     * 200".
     */
    public function test_the_line_announces_units_times_receivers_and_the_full_debit(): void
    {
        $this->pinSettings();
        Queue::fake();

        $sender = $this->makeUser(['coin_balance' => 9000]);
        $a      = $this->makeUser(['name' => 'Aya']);
        $b      = $this->makeUser(['name' => 'Bara']);
        $c      = $this->makeUser(['name' => 'Cala']);
        $gift   = $this->gift(100);
        $roomId = $this->roomOwnedBy($this->makeUser(), type: 'live');

        $before = (int) DB::table('users')->where('id', $sender->id)->value('coin_balance');

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$a->id, $b->id, $c->id], num: 2, serverGiftLine: true),
            new UpdateUserWhenSendGift()
        );

        $debited = $before - (int) DB::table('users')->where('id', $sender->id)->value('coin_balance');
        $this->assertSame(600, $debited, 'sanity: the send really costs price x num x receivers');

        $chat = $this->chatFrames();
        $this->assertCount(1, $chat, 'one paid send announces itself exactly once');

        $pattern = '/^(\d+)\s*x\s*ارسل هدية\s*قيمتها\s*(\d+)\s*الى\s*(.+)$/u';
        $text    = $chat[0]['roomChat']['text'];

        $this->assertMatchesRegularExpression(
            $pattern,
            $text,
            'the client parses this sentence (gift_chat_line.dart); an unparseable line is shown raw'
        );

        preg_match($pattern, $text, $m);
        $this->assertSame(6, (int) $m[1], 'units x receivers — the client announced 2');
        $this->assertSame($debited, (int) $m[2], 'the announced value IS the debit — the client announced 200');
        $this->assertSame('Aya , Bara , Cala', $m[3]);
    }

    /**
     * The sender's own client drops a roomChat frame it appears to have sent
     * itself, so the line also rides the gift frame the sender is already
     * waiting on — same text, same id, so nothing renders twice.
     */
    public function test_the_sender_can_read_its_own_line_off_the_gift_frame(): void
    {
        $this->pinSettings();
        Queue::fake();

        $sender   = $this->makeUser(['coin_balance' => 9000]);
        $receiver = $this->makeUser(['name' => 'Sara']);
        $gift     = $this->gift(100);
        $roomId   = $this->roomOwnedBy($this->makeUser(), type: 'live');

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id], num: 3, serverGiftLine: true),
            new UpdateUserWhenSendGift()
        );

        $frame = $this->giftFrame();
        $chat  = $this->chatFrames()[0]['roomChat'];

        $this->assertSame('3 x ارسل هدية قيمتها 300 الى Sara', $frame['chat_line']);
        $this->assertSame($chat['text'], $frame['chat_line']);
        $this->assertSame($chat['messageID'], $frame['chat_message_id']);
        $this->assertSame((string) $sender->id, $chat['senderUserId']);
    }

    /**
     * The sentence is translated by the READER (the client renders it through
     * StringManager.chatSendGiftLine). Built in the SENDER's locale it went out
     * in languages no reader can parse — the app knows Arabic and English only.
     */
    public function test_the_line_is_the_same_sentence_whatever_the_sender_speaks(): void
    {
        $this->pinSettings();

        $lines = [];

        foreach (['ar', 'tr', 'id'] as $locale) {
            Queue::fake();
            App::setLocale($locale);

            $sender   = $this->makeUser(['coin_balance' => 9000]);
            $receiver = $this->makeUser(['name' => 'Sara']);
            $gift     = $this->gift(100);
            $roomId   = $this->roomOwnedBy($this->makeUser(), type: 'live');

            app(GiftLogService::class)->sendGift(
                $this->sendRequest($roomId, $gift, $sender, [$receiver->id], num: 1, serverGiftLine: true),
                new UpdateUserWhenSendGift()
            );

            $lines[$locale] = $this->chatFrames()[0]['roomChat']['text'];
        }

        $this->assertSame(
            ['ar' => $lines['ar'], 'tr' => $lines['ar'], 'id' => $lines['ar']],
            $lines,
            'a Turkish sender used to put Turkish words on a wire only Arabic and English parse'
        );
    }

    /**
     * The line rides the same after-commit job as the animation: a send that
     * never commits announces nothing, and a sender whose app dies right after
     * the debit no longer swallows the line.
     */
    public function test_a_send_that_does_not_commit_announces_nothing(): void
    {
        $this->pinSettings();
        Queue::fake();

        $sender   = $this->makeUser(['coin_balance' => 9000]);
        $receiver = $this->makeUser();
        $gift     = $this->gift(100);
        $roomId   = $this->roomOwnedBy($this->makeUser(), type: 'live');

        DB::beginTransaction();
        try {
            app(GiftLogService::class)->sendGift(
                $this->sendRequest($roomId, $gift, $sender, [$receiver->id], serverGiftLine: true),
                new UpdateUserWhenSendGift()
            );
        } finally {
            DB::rollBack();
        }

        $this->assertSame([], $this->chatFrames());
    }
}
