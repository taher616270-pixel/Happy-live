<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\VoiceRooms\Gifts\Http\Controllers\RoomGiftController;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\VoiceRooms\Tests\Concerns\GiftFrameOutboxRows;

/**
 * THE GIFT FRAME IS THE SERVER'S, AND IT COMES AFTER THE MONEY.
 *
 * The room used to see a gift because the SENDER'S PHONE said so. On a
 * successful send the app animated the gift locally and published its own
 * `showGifts` frame on the room data channel, and every client rendered that
 * one; the backend published a frame of its own for the same send and every
 * client threw it away. One paid event, two paths, and the path the room
 * actually watched belonged to a client.
 *
 * Owner, 2026-09-04: «المرسِل يشوف هديته فورًا — ده غلط، ده مرفوض. حتى المرسِل
 * ما ينفعش يشوف هديته غير لما تتخصم.»
 *
 * The client no longer publishes anything. What is asserted here is the other
 * half of that: the ONE frame the room now renders is built by this service
 * after the debit, dispatched only after the transaction commits, and complete
 * enough that a client can draw the whole gift from it and nothing else.
 *
 * Every assertion below fails on the code before the change:
 *
 *   * the frame had no `frame_id`, so a client could not de-duplicate it, the
 *     sender could not tell it from the charisma-only `showGifts` frames, and
 *     nothing tied a lost render in `failed_jobs` back to the send;
 *   * it had no `receiver_id` and no `userGiftTP`, so the PK bars and the live
 *     per-guest counter had nothing to credit;
 *   * `coins` was `coins_string` — "9.5K" — which the app parses with
 *     int.tryParse and reads as ZERO, locking the sender out of every further
 *     send;
 *   * `gift_price` was this gift's price rather than the room's running total,
 *     which is what the same key means on every other path;
 *   * and the endpoint answered with no frame id at all, so the sender had
 *     nothing to wait on and no way to tell that its gift never arrived.
 *
 * @see Modules/Gifts/Services/GiftLogService.php
 * @see app/lib/src/features/gift/presentation/send/gift_send_bloc.dart
 */
class GiftIsPublishedByTheServerAfterTheDebitTest extends RegressionTestCase
{
    use GiftFrameOutboxRows;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberFrameRowFloor();
    }

    // ────────────────────────────── fixtures ──────────────────────────────

    private function gift(int $price = 500): Gift
    {
        return Gift::factory()->create([
            'name'       => 'QA-SERVER-FRAME-GIFT',
            'price'      => $price,
            'type'       => 1,
            'vip_level'  => 0,
            'img'        => 'files/gift.png',
            'show_img'   => 'files/gift.svga',
            'image_type' => 'svga',
        ]);
    }

    /**
     * $earned seeds the room's lifetime diamond total, which is what the header
     * figure reads. It used to seed rooms.session; 39ce29e moved the accessor
     * off that column because it was never backfilled and read 0 for every room
     * that earned anything before it existed.
     */
    private function roomOwnedBy(User $owner, int $earned = 0): int
    {
        $id = DB::table('rooms')->insertGetId([
            'numid'                    => (string) random_int(100000, 999999),
            'uid'                      => $owner->id,
            'room_name'                => 'QA-ROOM',
            'type'                     => 'audio',
            'target_lifetime_diamonds' => $earned,
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);
        // the header figure is Room Rank (this month's counter of the room)
        \Modules\VoiceRooms\Gifts\Support\RoomRank::rebuild($id, $earned);

        return $id;
    }

    private function sendRequest(int $roomId, Gift $gift, User $sender, array $receivers, int $num = 1): Request
    {
        $request = Request::create('/', 'POST', [
            'place_id' => $roomId,
            'id'      => $gift->id,
            'num'     => $num,
            'toUid'   => implode(',', $receivers),
        ]);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    /** Settings the send path reads; pinned so the frame is the only variable. */
    private function pinSettings(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        // Common::stopSwitch() fails closed: with the key in neither store the
        // endpoint refuses every send. This used to pass only because the
        // developer's storage/app/settings.json happened to hold 0.
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        // Above the prices used here, so the expensive-gift BANNER never rides
        // along and `$frames[0]` is unambiguously the gift frame.
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
    }

    /** The `messageContent` of the frame the room was told to render. */
    private function publishedFrames(): array
    {
        // the room's frames are an outbox row a worker publishes after the commit; Queue::fake() holds the worker back, so it is run here, in order
        $this->runTheFrameRows();

        $out = [];

        foreach (Queue::pushedJobs()[SendRoomDataJob::class] ?? [] as $pushed) {
            $job    = $pushed['job'];
            $frames = new \ReflectionProperty($job, 'jsonFrames');
            $frames->setAccessible(true);

            foreach ($frames->getValue($job) as $json) {
                $out[] = json_decode($json, true)['messageContent'];
            }
        }

        return $out;
    }

    // ─────────────────────────── the frame itself ───────────────────────────

    /**
     * The sender draws this frame and nothing else, so anything missing from it
     * is something the sender cannot see about the gift it just paid for.
     */
    public function test_the_frame_carries_everything_a_client_needs_to_draw_the_gift(): void
    {
        $this->pinSettings();
        Queue::fake();

        $owner    = $this->makeUser();
        $sender   = $this->makeUser(['coin_balance' => 9500]);
        $receiver = $this->makeUser();
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner, earned: 12000);

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id], num: 2),
            new UpdateUserWhenSendGift()
        );

        $frames = $this->publishedFrames();
        $this->assertCount(1, $frames, 'one paid send publishes exactly one gift frame');
        $frame = $frames[0];

        $this->assertSame('showGifts', $frame['message']);

        $this->assertArrayHasKey(
            'frame_id',
            $frame,
            'Without a frame id the client cannot de-duplicate a re-delivered '
            . 'frame, the sender cannot match it to the send it is waiting on, '
            . 'and it is indistinguishable from the charisma-only showGifts '
            . 'frames that must never animate.'
        );
        $this->assertNotSame('', (string) $frame['frame_id']);

        $this->assertSame(
            [(string) $receiver->id],
            $frame['receiver_id'],
            'The PK bars and the live per-guest counter credit BY receiver; '
            . 'without this list neither can be credited from the frame.'
        );

        $this->assertSame(
            1000,
            $frame['userGiftTP'],
            'What each receiver is credited: price x number (500 x 2), NOT '
            . 'multiplied by the receiver count — addGiftToPK adds this value '
            . 'once per receiver.'
        );

        $this->assertSame(
            (string) DB::table('users')->where('id', $sender->id)->value('coin_balance'),
            (string) $frame['coins'],
            'the sender renders its own balance from this frame'
        );
        $this->assertTrue(
            is_numeric($frame['coins']),
            'The app parses this with int.tryParse. An abbreviated "8.5K" reads '
            . 'as ZERO, and a zero balance refuses every further send with '
            . '"go recharge" — the old frame shipped coins_string here.'
        );

        $this->assertSame(
            numToString(\Modules\VoiceRooms\Gifts\Support\RoomRank::value($roomId)),
            (string) $frame['gift_price'],
            'gift_price is the ROOM total the client shows in the header, in the '
            . 'same abbreviated shape enter-room ships as giftPrice (12000 + '
            . '1000 = 13000 -> "13K") — not the price of this one gift, which '
            . 'is what the old frame put here.'
        );

        $this->assertSame(
            (string) $frame['gift_price'],
            (string) $frame['room_rank'],
            'the header applies room_rank whatever the animation does: it is the same Room Rank figure as gift_price'
        );

        $this->assertSame('files/gift.svga', $frame['showGift']);
        $this->assertSame('svga', $frame['type']);
        $this->assertSame(2, $frame['num_gift']);
    }

    /**
     * The response is the sender's only way to know which frame is its own.
     */
    public function test_the_endpoint_hands_the_sender_the_id_of_the_frame_it_must_wait_for(): void
    {
        $this->pinSettings();
        Queue::fake();

        $owner    = $this->makeUser();
        $sender   = $this->makeUser(['coin_balance' => 9500]);
        $receiver = $this->makeUser();
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner, earned: 4000);

        $response = app(RoomGiftController::class)->gift_queue_cp(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
            new UpdateUserWhenSendGift()
        );

        $body = json_decode($response->getContent(), true);
        $this->assertTrue($body['success']);

        $this->assertSame(
            $this->publishedFrames()[0]['frame_id'],
            $body['data']['frame_id'] ?? null,
            'The sender arms its "did my gift ever arrive?" watchdog on this id. '
            . 'A response without it leaves the sender unable to tell a lost '
            . 'frame from a slow one — which is a user who paid and sees nothing.'
        );

        $this->assertSame(
            numToString(\Modules\VoiceRooms\Gifts\Support\RoomRank::value($roomId)),
            (string) ($body['data']['room_gift_price'] ?? ''),
            'what the watchdog shows if it has to draw the gift itself'
        );
    }

    // ─────────────────────────── ordering ───────────────────────────

    /**
     * The whole point of moving the render to the server: a gift that was not
     * paid for cannot be drawn, because the only thing that draws it is never
     * published.
     */
    public function test_a_send_that_does_not_commit_publishes_no_frame_at_all(): void
    {
        $this->pinSettings();
        Queue::fake();

        $owner    = $this->makeUser();
        $sender   = $this->makeUser(['coin_balance' => 9500]);
        $receiver = $this->makeUser();
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner);

        // The request dies after the debit and before the ledger row — the
        // shape of a real mid-flight death, and the moment at which a
        // client-driven render would already have happened.
        $fired = false;
        DB::connection()->beforeExecuting(function ($query) use (&$fired) {
            if (!$fired && str_contains($query, 'insert into `gift_logs`')) {
                $fired = true;

                throw new \RuntimeException('QA: died before the gift_logs row');
            }
        });

        try {
            app(GiftLogService::class)->sendGift(
                $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
                new UpdateUserWhenSendGift()
            );
        } catch (\Throwable) {
            // expected
        }

        $this->assertTrue($fired, 'the seam never fired, so this proves nothing');

        $this->assertSame(
            [],
            $this->publishedFrames(),
            'Nothing may be published for a send whose transaction rolled back: '
            . 'the frame is the only thing that draws the gift, so publishing '
            . 'it here would put an unpaid gift on every screen in the room.'
        );
    }

    /**
     * The other half of the discriminator the client relies on: `frame_id` is
     * stamped by the paid send and by nothing else. Three other places publish
     * a `showGifts` frame that carries only charisma totals and no gift, and a
     * client that animated those would draw a gift nobody sent.
     */
    public function test_frame_id_is_stamped_by_the_paid_gift_frame_and_nowhere_else(): void
    {
        $roots = [base_path('app'), base_path('Modules')];
        $stamping = [];

        foreach ($roots as $root) {
            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $source = file_get_contents($file->getPathname());

                // Every place that builds a `showGifts` frame, and only the body
                // of that frame — a file may well mention frame_id elsewhere
                // (the controller copies it into its JSON response) without the
                // frame itself carrying one.
                $pattern = '/[\'"]message[\'"]\s*=>\s*[\'"]showGifts[\'"]/';

                if (!preg_match_all($pattern, $source, $m, PREG_OFFSET_CAPTURE)) {
                    continue;
                }

                foreach ($m[0] as [$match, $offset]) {
                    if (str_contains(substr($source, $offset, 600), 'frame_id')) {
                        $stamping[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname());
                    }
                }
            }
        }

        $this->assertSame(
            ['Modules' . DIRECTORY_SEPARATOR . 'VoiceRooms' . DIRECTORY_SEPARATOR . 'Gifts' . DIRECTORY_SEPARATOR . 'Services' . DIRECTORY_SEPARATOR . 'GiftLogService.php'],
            array_values(array_unique($stamping)),
            'frame_id is what tells the app "this showGifts frame is a gift, '
            . 'draw it" — the charisma reset, the lucky charisma credit and the '
            . 'legacy stream frame all publish showGifts with no gift in them '
            . 'and must stay unstamped. A second producer stamping it would '
            . 'animate a phantom gift on every screen in the room.'
        );
    }
}
