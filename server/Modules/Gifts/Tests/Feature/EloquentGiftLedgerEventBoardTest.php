<?php

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * The gift ledger's board for the gift events (weekly star, period event, PK event): over real gift_logs rows, in a window nobody else
 * writes in (2031), against the numbers worked out by hand. The Null answers nothing, the same way.
 */
final class EloquentGiftLedgerEventBoardTest extends TestCase
{
    use DatabaseTransactions;

    private const FROM = '2031-03-02 00:00:00';

    private const TO = '2031-03-09 00:00:00';

    private function log(int $gift, int $sender, int $receiver, int $placeOwner, string $price, string $at, int $pk = 0): void
    {
        DB::table('gift_logs')->insert([
            'type' => 1, 'giftId' => $gift, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => $sender,
            'receiver_id' => $receiver, LedgerNames::OWNER_COLUMN => $placeOwner, 'pk' => $pk, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function ledger(): GiftLedger
    {
        return app(GiftLedger::class);
    }

    private function seedRows(): void
    {
        // gifts 981001/981002 are the event's; 981003 is not. senders 901, 902, 903; receivers 911, 912; place owners 0, 921, 922.
        $this->log(981001, 901, 911, 921, '100.00', '2031-03-02 00:00:00');            // window start, inclusive
        $this->log(981002, 901, 911, 921, '50.00', '2031-03-05 10:00:00');
        $this->log(981001, 902, 912, 922, '300.00', '2031-03-09 00:00:00');            // window end, inclusive
        $this->log(981001, 903, 911, 0, '120.00', '2031-03-03 10:00:00', 1);           // a PK gift at a place with no owner
        $this->log(981001, 903, 912, 921, '120.00', '2031-03-04 10:00:00', 1);
        $this->log(981003, 902, 911, 922, '9999.00', '2031-03-03 10:00:00');           // not the event's gift
        $this->log(981001, 902, 911, 922, '9999.00', '2031-03-09 00:00:01');           // after the window
        $this->log(981001, 902, 911, 922, '9999.00', '2031-03-01 23:59:59');           // before the window
    }

    public function test_the_sender_board_ranks_the_event_gifts_inside_the_window_most_first(): void
    {
        $this->seedRows();

        $board = $this->ledger()->eventBoard(GiftLedger::SIDE_SENDER, self::FROM, self::TO, [981001, 981002], false, 0);

        $this->assertSame([[902, '300.00'], [903, '240.00'], [901, '150.00']], array_map(fn ($r) => [$r['id'], $r['total']], $board), 'the totals come back as the database sums them, decimal strings');
        $this->assertSame([[902, '300.00']], array_map(fn ($r) => [$r['id'], $r['total']], $this->ledger()->eventBoard(GiftLedger::SIDE_SENDER, self::FROM, self::TO, [981001, 981002], false, 1)), 'a limit keeps the top rows');
    }

    public function test_any_gift_empty_list_and_the_pk_filter(): void
    {
        $this->seedRows();

        $any = $this->ledger()->eventBoard(GiftLedger::SIDE_SENDER, self::FROM, self::TO, null, false, 0);
        $this->assertSame([902, 903, 901], array_column($any, 'id'), 'null = every gift, 981003 counts');
        $this->assertSame([], $this->ledger()->eventBoard(GiftLedger::SIDE_SENDER, self::FROM, self::TO, [], false, 0), 'an empty list of gifts is no rows, not every row');

        $pk = $this->ledger()->eventBoard(GiftLedger::SIDE_SENDER, self::FROM, self::TO, null, true, 0);
        $this->assertSame([[903, '240.00']], array_map(fn ($r) => [$r['id'], $r['total']], $pk), 'only the gifts sent during a PK');
    }

    public function test_the_receiver_and_place_owner_boards_and_the_place_owner_zero_is_left_out(): void
    {
        $this->seedRows();

        $receivers = $this->ledger()->eventBoard(GiftLedger::SIDE_RECEIVER, self::FROM, self::TO, [981001, 981002], false, 0);
        $this->assertSame([[912, '420.00'], [911, '270.00']], array_map(fn ($r) => [$r['id'], $r['total']], $receivers));

        $owners = $this->ledger()->eventBoard(GiftLedger::SIDE_PLACE_OWNER, self::FROM, self::TO, [981001, 981002], true, 0);
        $this->assertSame([[921, '120.00']], array_map(fn ($r) => [$r['id'], $r['total']], $owners), 'the PK gift of place owner 0 never ranks');

        $ownersAny = $this->ledger()->eventBoard(GiftLedger::SIDE_PLACE_OWNER, self::FROM, self::TO, [981001, 981002], false, 0);
        $this->assertNotContains(0, array_column($ownersAny, 'id'));
    }

    public function test_the_owners_side_is_place_owner_and_the_old_word_still_reads_the_same_board(): void
    {
        $this->seedRows();
        $gifts = [981001, 981002];

        $this->assertSame('place_owner', GiftLedger::SIDE_PLACE_OWNER);
        $new = $this->ledger()->eventBoard('place_owner', self::FROM, self::TO, $gifts, false, 0);
        $old = $this->ledger()->eventBoard(LedgerNames::LEGACY_OWNER_SIDE, self::FROM, self::TO, $gifts, false, 0);

        $this->assertNotSame([], $new);
        $this->assertSame($new, $old, 'a caller that has not changed its word yet reads the same board');
        $this->assertSame(
            $this->ledger()->eventTotal('place_owner', 921, self::FROM, self::TO, $gifts, false),
            $this->ledger()->eventTotal(LedgerNames::LEGACY_OWNER_SIDE, 921, self::FROM, self::TO, $gifts, false)
        );
        $this->assertSame(
            $this->ledger()->eventTotalsAbove('place_owner', self::FROM, self::TO, $gifts, false, 100),
            $this->ledger()->eventTotalsAbove(LedgerNames::LEGACY_OWNER_SIDE, self::FROM, self::TO, $gifts, false, 100)
        );
    }

    public function test_a_users_total_and_the_totals_above_him_give_his_rank_and_gap(): void
    {
        $this->seedRows();
        $gifts = [981001, 981002];

        $this->assertSame(150, $this->ledger()->eventTotal(GiftLedger::SIDE_SENDER, 901, self::FROM, self::TO, $gifts, false));
        $this->assertSame(0, $this->ledger()->eventTotal(GiftLedger::SIDE_SENDER, 999999, self::FROM, self::TO, $gifts, false));
        $this->assertSame(240, $this->ledger()->eventTotal(GiftLedger::SIDE_SENDER, 903, self::FROM, self::TO, $gifts, true));

        $above = $this->ledger()->eventTotalsAbove(GiftLedger::SIDE_SENDER, self::FROM, self::TO, $gifts, false, 150);
        $this->assertEqualsCanonicalizing(['300.00', '240.00'], $above, 'strictly more than 150: two senders, so 901 is third');
        $this->assertSame([], $this->ledger()->eventTotalsAbove(GiftLedger::SIDE_SENDER, self::FROM, self::TO, $gifts, false, 300), 'nobody above the leader');
    }

    public function test_an_unknown_side_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->ledger()->eventBoard(GiftLedger::SIDE_AGENCY, self::FROM, self::TO, null, false, 0);
    }

}
