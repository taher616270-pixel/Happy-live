<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\Gifts\Services\GiftContext;
use Modules\Gifts\Services\SendGiftService;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Enums\GiftSourceType;
use App\Facades\CustomNotification;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\Ranking\Services\RankingScoreService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;

/**
 * The money contract of the gift ledger, pinned row by row.
 *
 * Every send in the product ends as one `gift_logs` row per receiver, and that
 * row is what the salary engine, the agency targets, the family ranks, the
 * leaderboards and the diamond reconciliation all read. This guard states what
 * each surface writes into that row TODAY, so the four-copies-of-sendGift
 * unification can be proven to move code without moving money.
 *
 * The three surfaces that exist today:
 *   room (audio/live)  -> Modules\Gifts\Services\SendGiftService
 *   lucky-gift payout  -> Modules\Gifts\Services\SendGiftService (host-percentage payout)
 *   moment             -> Modules\Moment\Http\Controllers\MomentUserGiftsController
 *
 * The two differences that are REAL money and must survive untouched:
 *   1. the room path clamps an inflated totalPrice back to gift->price * number;
 *      the lucky payout must NOT be clamped, because it deliberately pays a
 *      configured host percentage of the list price.
 *   2. the moment row carries no owner cut, no agency, no family and no `total`,
 *      so moment gifts are absent from agency revenue, family ranks, the
 *      leaderboards and the total_diamond_send reconciliation.
 */
class GiftLedgerRowContractTest extends AgencyRegressionTestCase
{
    /** @var array<int, array<string, array<int|string, float>>> */
    private array $rankingBatches = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rankingBatches = [];

        // recordGiftRankings() pushes to Redis and swallows every failure, so a
        // missing Redis would make "did it feed the leaderboard?" silently true.
        // Capture the call instead of talking to Redis.
        $sink = new RankingBatchSink();
        $this->app->instance(RankingScoreService::class, $sink);
        $this->sink = $sink;
    }

    private RankingBatchSink $sink;

    private function rankingBatches(): array
    {
        return $this->sink->batches;
    }

    // ───────────────────────────── fixtures ─────────────────────────────

    private function gift(float $price = 100, array $o = []): Gift
    {
        return Gift::factory()->create(array_merge([
            'name'  => 'QA-CONTRACT-GIFT',
            'price' => $price,
            'type'  => 2,
        ], $o));
    }

    private function room(User $owner, string $type = 'audio'): Room
    {
        $id = DB::table('rooms')->insertGetId([
            'numid'      => (string) random_int(100000, 999999),
            'uid'        => $owner->id,
            'room_name'  => 'QA-ROOM',
            'type'       => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Room::withoutGlobalScopes()->findOrFail($id);
    }

    private function momentOwnedBy(User $owner): int
    {
        return DB::table('moment')->insertGetId([
            'user_id'     => $owner->id,
            'description' => 'QA-MOMENT',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    /** a column a send fills only where its place asks for it: NULL on a ledger carried over, 0 on one built from the migrations (a default 0, 2026_11_07_130000) - either way nothing was written */
    private function assertNoValue(mixed $value, string $message = ''): void
    {
        $this->assertTrue($value === null || (float) $value === 0.0, $message !== '' ? $message : 'expected no value (NULL or 0), got ' . var_export($value, true));
    }

    /** @return array<int, array<string, mixed>> */
    private function rowsFor(int $senderId): array
    {
        return DB::table('gift_logs')
            ->where('sender_id', $senderId)
            ->orderBy('id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    // ─────────────── room surface: the full attribution row ───────────────

    /**
     * One audio-room send of 3 x 100 to two receivers. Both rows carry the
     * per-receiver total (300), the 3% owner cut, the receiver's agency and both
     * family ids — this is the row every downstream money report aggregates.
     */
    public function test_room_audio_send_writes_one_fully_attributed_row_per_receiver(): void
    {
        $owner    = $this->makeUser();
        $sender   = $this->makeUser(['family_id' => 11]);
        $agencyId = $this->insertAgency();
        $r1       = $this->makeUser(['agency_id' => $agencyId, 'family_id' => 22]);
        $r2       = $this->makeUser(['agency_id' => $agencyId, 'family_id' => 33]);

        $gift = $this->gift(100);
        $room = $this->room($owner, 'audio');

        $uid = (new SendGiftService())->send(
            RoomGiftContext::room($room),
            $gift,
            3,
            $sender,
            new EloquentCollection([$r1, $r2]),
            totalPrice: 300,
        );

        $rows = $this->rowsFor($sender->id);
        $this->assertCount(2, $rows, 'A two-receiver send writes exactly one row per receiver.');

        foreach ($rows as $i => $row) {
            $receiver = [$r1, $r2][$i];

            $this->assertSame((int) $gift->id, (int) $row['giftId']);
            $this->assertSame((int) $owner->id, (int) $row['roomowner_id'], 'roomowner_id must be the room uid.');
            $this->assertSame(3, (int) $row['giftNum']);
            $this->assertSame('QA-CONTRACT-GIFT', $row['giftName']);
            $this->assertSame('300.00', (string) $row['giftPrice'], 'giftPrice is the per-receiver TOTAL (unit x qty).');
            $this->assertSame(300, (int) $row['app_profit_coins']);
            $this->assertSame((int) $sender->id, (int) $row['sender_id']);
            $this->assertSame((int) $receiver->id, (int) $row['receiver_id']);
            $this->assertSame(1, (int) $row['is_play']);
            $this->assertSame(2, (int) $row['type']);
            $this->assertSame('300.00', (string) $row['receiver_obtain']);
            $this->assertNoValue($row['roomowner_obtain'], 'Owner 2026-09-04: the 3% owner cut was never paid to anyone (no wallet/diamond/transaction read it) — the column is left NULL rather than promising money that never moves.');
            $this->assertSame($agencyId, (int) $row['agency_id'], 'the RECEIVER agency owns the row.');
            $this->assertSame((int) $receiver->family_id, (int) $row['receiver_family_id']);
            $this->assertSame(11, (int) $row['sender_family_id']);
            $this->assertSame(0, (int) $row['pk']);
            $this->assertNull($row['cp_id']);
            $this->assertSame((int) $room->id, (int) $row['room_id']);
            $this->assertSame('coins', $row['source_type']);
            $this->assertSame(100, (int) $row['total'], 'total is the UNIT price; the reconciler sums total*giftNum.');
            $this->assertSame($uid, $row['room_boom_key'], 'every row of one send shares the batch uid.');
        }

        // Deadlock-safe insert order: rows land sorted by receiver_id.
        $this->assertSame(
            [(int) $r1->id, (int) $r2->id],
            [(int) $rows[0]['receiver_id'], (int) $rows[1]['receiver_id']],
            'Rows must be inserted ordered by receiver_id (lock ordering).'
        );

        // Diamond ledger: one row per receiver, in the audio-room bucket.
        $diamond = DB::table('user_diamond_logs')
            ->whereIn('user_id', [$r1->id, $r2->id])
            ->where('get_by_id', $sender->id)
            ->get();
        $this->assertCount(2, $diamond);
        $this->assertSame(['gift_room_audio'], $diamond->pluck('type')->unique()->values()->all());
        $this->assertSame([300], $diamond->pluck('amount')->map(fn ($a) => (int) $a)->unique()->values()->all());
        // A ledger row with no date cannot be filtered by month, and the
        // all_user_logs view hands created_at straight to the caller.
        $this->assertEmpty(
            $diamond->whereNull('created_at')->all(),
            'Every diamond-ledger row a gift writes must be dated.'
        );

        // Leaderboard feed: wealth = sender total, charm = per receiver,
        // room = owner total, agency = receiver agency total.
        $batches = $this->rankingBatches();
        $this->assertCount(1, $batches, 'One send flushes exactly one ranking batch.');
        $batch = $batches[0];
        $this->assertSame(600.0, $batch['wealth'][(int) $sender->id]);
        $this->assertSame(300.0, $batch['charm'][(int) $r1->id]);
        $this->assertSame(300.0, $batch['charm'][(int) $r2->id]);
        $this->assertSame(600.0, $batch['room'][(int) $owner->id]);
        $this->assertSame(600.0, $batch['agency'][$agencyId]);
    }

    /** A live room books the diamonds in the live bucket, not the audio one. */
    public function test_live_room_send_books_diamonds_in_the_live_bucket(): void
    {
        $owner    = $this->makeUser();
        $sender   = $this->makeUser();
        $receiver = $this->makeUser();

        (new SendGiftService())->send(
            RoomGiftContext::room($this->room($owner, 'live')),
            $this->gift(50),
            1,
            $sender,
            new EloquentCollection([$receiver]),
            totalPrice: 50,
        );

        $this->assertSame(
            'gift_room_live',
            DB::table('user_diamond_logs')->where('get_by_id', $sender->id)->value('type')
        );
    }

    /**
     * A bag gift ("type=bag") is paid from an owned gift, not from coins: the
     * row is stamped source_type=gift and NO diamond-ledger row is written.
     */
    public function test_bag_gift_marks_source_type_and_skips_the_diamond_ledger(): void
    {
        $owner    = $this->makeUser();
        $sender   = $this->makeUser();
        $receiver = $this->makeUser();

        (new SendGiftService())->send(
            RoomGiftContext::room($this->room($owner), coinSource: GiftSourceType::GIFT),
            $this->gift(70),
            2,
            $sender,
            new EloquentCollection([$receiver]),
            totalPrice: 140,
        );

        $rows = $this->rowsFor($sender->id);
        $this->assertSame('gift', $rows[0]['source_type']);
        $this->assertSame(
            0,
            DB::table('user_diamond_logs')->where('get_by_id', $sender->id)->count(),
            'A bag gift must not write a diamond-ledger row.'
        );
    }

    /** PK flag and per-receiver CP id are carried through to the row. */
    public function test_pk_flag_and_per_receiver_cp_id_reach_the_row(): void
    {
        $owner  = $this->makeUser();
        $sender = $this->makeUser();
        $r1     = $this->makeUser();
        $r2     = $this->makeUser();

        (new SendGiftService())->send(
            RoomGiftContext::room($this->room($owner), isPk: true, cpIds: [$r1->id => 4242]),
            $this->gift(10),
            1,
            $sender,
            new EloquentCollection([$r1, $r2]),
            totalPrice: 10,
        );

        $rows = collect($this->rowsFor($sender->id))->keyBy('receiver_id');
        $this->assertSame(1, (int) $rows[$r1->id]['pk'], 'pk must be stamped on the row.');
        $this->assertSame(4242, (int) $rows[$r1->id]['cp_id'], 'cp_id is per receiver, not per send.');
        $this->assertNull($rows[$r2->id]['cp_id'], 'a receiver without a CP keeps cp_id NULL.');
    }

    // ───────────── the list-price clamp: room YES, lucky NO ─────────────

    /**
     * MONEY GUARD. A caller that hands the room path a total that does not match
     * gift->price * number is not trusted: the row is rewritten to the list
     * price. Without this, a drifted or tampered price is paid out verbatim.
     */
    public function test_room_path_clamps_an_inflated_total_back_to_the_list_price(): void
    {
        $owner    = $this->makeUser();
        $sender   = $this->makeUser();
        $receiver = $this->makeUser();

        (new SendGiftService())->send(
            RoomGiftContext::room($this->room($owner)),
            $this->gift(100),
            2,
            $sender,
            new EloquentCollection([$receiver]),
            totalPrice: 999999,
        );

        $rows = $this->rowsFor($sender->id);
        $this->assertSame('200.00', (string) $rows[0]['giftPrice'], 'An inflated total must be clamped to 2 x 100.');
        $this->assertSame('200.00', (string) $rows[0]['receiver_obtain'], 'The receiver is credited the clamped total.');
        $this->assertNoValue($rows[0]['roomowner_obtain'], 'Owner 2026-09-04: the owner cut is no longer computed for anyone.');
    }

    /**
     * MONEY GUARD, the mirror image. The lucky-gift payout deliberately credits
     * a CONFIGURED HOST PERCENTAGE of the list price (see
     * Modules\LuckyGifts\Jobs\UpdateUserDataWhenSendGift: price = number * gift->price *
     * hostPercentage). Clamping it to the list price would pay every lucky
     * receiver the full gift price instead of the configured share.
     */
    public function test_lucky_payout_is_not_clamped_to_the_list_price(): void
    {
        $owner    = $this->makeUser();
        $sender   = $this->makeUser();
        $receiver = $this->makeUser();

        // 10 x 100 list = 1000; the engine pays a 10% host share = 100.
        (new SendGiftService())->send(
            RoomGiftContext::luckyRoom($this->room($owner), 'qa-nonce-' . uniqid()),
            $this->gift(100),
            10,
            $sender,
            new EloquentCollection([$receiver]),
            totalPrice: 100,
        );

        $rows = $this->rowsFor($sender->id);
        $this->assertCount(1, $rows);
        $this->assertSame('100.00', (string) $rows[0]['giftPrice'], 'The host-percentage payout must survive verbatim (NOT 1000).');
        $this->assertSame('100.00', (string) $rows[0]['receiver_obtain']);
        $this->assertNoValue($rows[0]['roomowner_obtain'], 'Owner 2026-09-04: the owner cut is no longer computed for anyone.');

        // The lucky payout still books diamonds like any other room gift, for the
        // PAYOUT amount and in the room's bucket.
        $diamond = DB::table('user_diamond_logs')->where('get_by_id', $sender->id)->get();
        $this->assertCount(1, $diamond);
        $this->assertSame('gift_room_audio', $diamond[0]->type);
        $this->assertSame(100, (int) $diamond[0]->amount);
    }

    /**
     * The lucky post-job is retried and re-dispatched; the batch nonce plus the
     * unique (room_boom_key, receiver_id) index makes a re-run write nothing.
     */
    public function test_lucky_payout_is_idempotent_on_the_batch_nonce(): void
    {
        $owner    = $this->makeUser();
        $sender   = $this->makeUser();
        $receiver = $this->makeUser();
        $gift     = $this->gift(100);
        $room     = $this->room($owner);
        $nonce    = 'qa-nonce-' . uniqid();

        $service = new SendGiftService();
        for ($i = 0; $i < 3; $i++) {
            $service->send(
                RoomGiftContext::luckyRoom($room, $nonce),
                $gift,
                10,
                $sender,
                new EloquentCollection([$receiver]),
                totalPrice: 100,
            );
        }

        $this->assertCount(1, $this->rowsFor($sender->id), 'Three runs of the same lucky batch write ONE row.');
    }

    /**
     * Owner decision, recorded in SendGiftService::recordGiftRankings: lucky
     * spending lives in its own ranking section and must never move wealth or
     * charm through the normal-gift feed.
     */
    public function test_lucky_payout_does_not_feed_the_normal_leaderboards(): void
    {
        $owner    = $this->makeUser();
        $sender   = $this->makeUser();
        $receiver = $this->makeUser();

        (new SendGiftService())->send(
            RoomGiftContext::luckyRoom($this->room($owner), 'qa-nonce-' . uniqid()),
            $this->gift(100),
            10,
            $sender,
            new EloquentCollection([$receiver]),
            totalPrice: 100,
        );

        $this->assertSame([], $this->rankingBatches(), 'The lucky payout must not push wealth/charm/room/agency scores.');
    }

    // ───────────────────────── moment surface ─────────────────────────

    /**
     * The moment row is deliberately narrower than the room row today: no room,
     * no owner cut, no agency, no family, no `total`, no source_type. Every one
     * of those NULLs removes moment gifts from a money report, so they are
     * pinned here rather than quietly filled in during the unification.
     */
    public function test_moment_gift_row_carries_no_room_agency_or_family_attribution(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 100000, 'family_id' => 11]);
        $owner  = $this->makeUser(['agency_id' => $this->insertAgency(), 'family_id' => 22]);
        $gift   = $this->gift(100, ['vip_level' => 0]);
        $momentId = $this->momentOwnedBy($owner);

        $request = Request::create('/', 'POST', [
            'gift_id' => $gift->id,
            'num'     => 3,
            'toUid'   => (string) $owner->id,
        ]);
        $request->setUserResolver(fn () => $sender);

        (new MomentUserGiftsController())->store($request, $momentId, new UpdateUserWhenSendGift());

        $rows = $this->rowsFor($sender->id);
        $this->assertCount(1, $rows);
        $row = $rows[0];

        $this->assertSame('300.00', (string) $row['giftPrice'], 'giftPrice is the row total, as in a room.');
        $this->assertSame(300, (int) $row['app_profit_coins']);
        $this->assertSame((int) $owner->id, (int) $row['receiver_id']);
        $this->assertSame($momentId, (int) $row['moent_id']);
        $this->assertSame(0, (int) $row['roomowner_id'], 'A moment has no room owner; the column is 0, not the receiver.');

        $this->assertNull($row['room_id']);
        $this->assertNoValue($row['receiver_obtain']);
        $this->assertNoValue($row['roomowner_obtain']);
        $this->assertNoValue($row['agency_id'], 'Moment gifts are absent from agency revenue today.');
        $this->assertNoValue($row['sender_family_id']);
        $this->assertNoValue($row['receiver_family_id']);
        $this->assertNull($row['source_type']);
        $this->assertNoValue($row['total'], 'total NULL keeps moment gifts out of the total_diamond_send reconciliation.');
        $this->assertNull($row['cp_id']);
        $this->assertNull($row['room_boom_key'], 'room_boom_key is a room concept; a moment row must not claim one.');
        $this->assertSame(0, (int) $row['pk']);

        $this->assertSame([], $this->rankingBatches(), 'Moment gifts do not feed the leaderboards today.');

        $diamond = DB::table('user_diamond_logs')->where('get_by_id', $sender->id)->get();
        $this->assertCount(1, $diamond);
        $this->assertSame('moment', $diamond[0]->type);
        $this->assertSame(300, (int) $diamond[0]->amount);
        $this->assertSame(
            0,
            (int) $diamond[0]->diamond_before,
            'diamond_before is the receiver total BEFORE this gift, so it cannot already contain it.'
        );
        $this->assertNotNull($diamond[0]->created_at, 'Every diamond-ledger row a gift writes must be dated.');
    }

    /**
     * What a moment send takes from the sender is what the ledger books.
     *
     * The endpoint used to price the send at gift->price * num *
     * count(explode(',', toUid)) while the recipient stayed what it has always
     * been: $moment->user, the one author. toUid is not how this surface finds
     * its receiver, so every extra id in it multiplied what the sender paid
     * without adding anybody to pay it to. The difference was not credited, not
     * logged and not owed to anyone - it left the balance and stopped existing.
     *
     * The room does multiply by the receiver count, and is right to: there the
     * count and the receivers are the same list, so every multiple is somebody's
     * credit. This is that same invariant read on a surface whose list has one
     * name in it.
     */
    public function test_a_moment_send_debits_exactly_what_it_credits(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $owner  = $this->makeUser();
        $other  = $this->makeUser();
        $gift   = $this->gift(100, ['vip_level' => 0]);
        $momentId = $this->momentOwnedBy($owner);

        // Three ids, one of them not even on this moment. The shipped app sends
        // no toUid at all - this is the hand-written request the field was
        // reachable by.
        $request = Request::create('/', 'POST', [
            'gift_id' => $gift->id,
            'num'     => 2,
            'toUid'   => $owner->id . ',' . $other->id . ',' . $sender->id,
        ]);
        $request->setUserResolver(fn () => $sender);

        (new MomentUserGiftsController())->store($request, $momentId, new UpdateUserWhenSendGift());

        $debited = 100000 - (int) DB::table('users')->where('id', $sender->id)->value('coin_balance');

        $this->assertSame(
            200,
            $debited,
            'A moment seats one author, so the send costs 2 x 100 however many ids the client lists.'
        );

        $rows = $this->rowsFor($sender->id);
        $this->assertCount(1, $rows, 'One author, one row.');
        $this->assertSame((int) $owner->id, (int) $rows[0]['receiver_id']);

        $this->assertSame(
            $debited,
            (int) array_sum(array_map(fn ($r) => (float) $r['giftPrice'], $rows)),
            'Nothing leaves the sender without a ledger row carrying it.'
        );

        $this->assertSame(
            $debited,
            (int) DB::table('users')->where('id', $owner->id)->value('total_diamond_received'),
            'And the author is credited all of it.'
        );

        $this->assertSame(
            0,
            (int) DB::table('users')->where('id', $other->id)->value('total_diamond_received'),
            'toUid names no receivers here: a stranger listed in it is credited nothing.'
        );
    }

    /**
     * The same count, on the same line, is how many units a bag send consumes.
     *
     * Once the moment learned to pay out of the bag, the multiplied count went
     * straight to GiftPayment::charge() as `units` - so the ids in toUid
     * destroyed owned gifts at the same rate they used to burn coins, and the
     * gift_logs row still said giftNum = num.
     */
    public function test_a_moment_bag_send_consumes_only_the_units_it_books(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 0]);
        $owner  = $this->makeUser();
        $other  = $this->makeUser();
        $gift   = $this->gift(100, ['vip_level' => 0]);
        $momentId = $this->momentOwnedBy($owner);

        DB::table('user_gifts')->insert([
            'user_id'    => $sender->id,
            'gift_id'    => $gift->id,
            'quantity'   => 10,
            'expire'     => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create('/', 'POST', [
            'gift_id' => $gift->id,
            'num'     => 2,
            'type'    => 'bag',
            'toUid'   => $owner->id . ',' . $other->id . ',' . $sender->id,
        ]);
        $request->setUserResolver(fn () => $sender);

        (new MomentUserGiftsController())->store($request, $momentId, new UpdateUserWhenSendGift());

        $this->assertSame(
            8,
            (int) DB::table('user_gifts')
                ->where('user_id', $sender->id)
                ->where('gift_id', $gift->id)
                ->value('quantity'),
            'Two gifts were sent, so two leave the bag - not two per id in toUid.'
        );

        $rows = $this->rowsFor($sender->id);
        $this->assertCount(1, $rows);
        $this->assertSame(2, (int) $rows[0]['giftNum'], 'And the row says the same two.');
    }
}

/**
 * Records what recordGiftRankings() would have pushed to Redis.
 */
class RankingBatchSink extends RankingScoreService
{
    /** @var array<int, array<string, array<int|string, float>>> */
    public array $batches = [];

    public function addBatch(array $bySection): void
    {
        $this->batches[] = $bySection;
    }

    public function add(string $section, int|string $member, $points): void
    {
        $this->batches[] = [$section => [$member => $points]];
    }
}
