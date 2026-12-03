<?php

namespace Modules\Events\Tests\Feature;


use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Illuminate\Support\Fluent;
use Modules\Events\Support\GiftBoards;

/**
 * What the gift events build on the ledger (GiftBoards): the rows dressed with their users under the side's own name, the totals as the
 * ledger sums them, and where a user stands (total, rank, the gap to the user ahead). Real gift_logs rows and real users in a window of
 * their own, worked out by hand; the weekly star's and the PK's pages and winners commands read exactly these.
 */
class GiftBoardsOverTheLedgerTest extends EventsQaTestCase
{
    private const FROM = '2033-05-02 00:00:00';

    private const TO = '2033-05-09 00:00:00';

    /** @var array<string, int> */
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['top', 'mid', 'low', 'rcv', 'owner'] as $name) {
            $this->u[$name] = $this->makeUser(['name' => 'gb-' . $name])->id;
        }
        $in = '2033-05-03 10:00:00';
        // sender top: 500 + 100 of the event gift, mid: 300, low: 120 (PK) ; one gift of another kind and one outside the window do not count
        $this->insertGiftLog(['giftId' => 983001, 'sender_id' => $this->u['top'], 'receiver_id' => $this->u['rcv'], 'roomowner_id' => $this->u['owner'], 'giftPrice' => 500, 'created_at' => $in]);
        $this->insertGiftLog(['giftId' => 983001, 'sender_id' => $this->u['top'], 'receiver_id' => $this->u['rcv'], 'roomowner_id' => $this->u['owner'], 'giftPrice' => 100, 'created_at' => $in]);
        $this->insertGiftLog(['giftId' => 983001, 'sender_id' => $this->u['mid'], 'receiver_id' => $this->u['rcv'], 'roomowner_id' => 0, 'giftPrice' => 300, 'created_at' => $in]);
        $this->insertGiftLog(['giftId' => 983001, 'sender_id' => $this->u['low'], 'receiver_id' => $this->u['rcv'], 'roomowner_id' => $this->u['owner'], 'giftPrice' => 120, 'pk' => 1, 'created_at' => $in]);
        $this->insertGiftLog(['giftId' => 983002, 'sender_id' => $this->u['low'], 'receiver_id' => $this->u['rcv'], 'roomowner_id' => $this->u['owner'], 'giftPrice' => 9999, 'created_at' => $in]);
        $this->insertGiftLog(['giftId' => 983001, 'sender_id' => $this->u['low'], 'receiver_id' => $this->u['rcv'], 'roomowner_id' => $this->u['owner'], 'giftPrice' => 9999, 'created_at' => '2033-05-20 10:00:00']);
    }

    public function test_the_top_rows_carry_the_id_the_total_and_the_user_under_the_sides_own_names(): void
    {
        $top = GiftBoards::top(GiftLedger::SIDE_SENDER, self::FROM, self::TO, [983001], false, 2, ['profile']);

        $this->assertCount(2, $top, 'the limit keeps the top rows');
        $this->assertContainsOnlyInstancesOf(Fluent::class, $top);
        $this->assertSame([$this->u['top'], $this->u['mid']], $top->pluck('sender_id')->all());
        $this->assertSame(['600', '300'], $top->map(fn ($row) => (string) (int) $row->totalGiftNum)->all(), 'the sum, as the ledger gives it');
        $this->assertSame(['gb-top', 'gb-mid'], $top->map(fn ($row) => $row->sender->name)->all());
        $this->assertTrue($top->first()->sender->relationLoaded('profile'), 'the users come with what the page asked to load');

        $receivers = GiftBoards::top(GiftLedger::SIDE_RECEIVER, self::FROM, self::TO, [983001], false, 10);
        $this->assertSame([$this->u['rcv']], $receivers->pluck('receiver_id')->all());
        $this->assertSame('gb-rcv', $receivers->first()->receiver->name);
    }

    public function test_the_room_owner_board_is_pk_only_when_asked_and_never_ranks_owner_zero(): void
    {
        $owners = GiftBoards::top(GiftLedger::SIDE_PLACE_OWNER, self::FROM, self::TO, null, true, 10);

        $this->assertSame([$this->u['owner']], $owners->pluck('roomowner_id')->all(), 'only PK gifts, and room owner 0 is not a room');
        $this->assertSame(120, (int) $owners->first()->totalGiftNum);
        $this->assertSame('gb-owner', $owners->first()->roomOwner->name);

        $any = GiftBoards::top(GiftLedger::SIDE_PLACE_OWNER, self::FROM, self::TO, [983001], false, 10);
        $this->assertNotContains(0, $any->pluck('roomowner_id')->all());
    }

    public function test_a_user_total_is_whole_units_of_the_event_gifts_inside_the_window(): void
    {
        $this->assertSame(600, GiftBoards::totalOf(GiftLedger::SIDE_SENDER, $this->u['top'], self::FROM, self::TO, [983001]));
        $this->assertSame(120, GiftBoards::totalOf(GiftLedger::SIDE_SENDER, $this->u['low'], self::FROM, self::TO, [983001]), 'the other gift and the late one are not his total');
        $this->assertSame(0, GiftBoards::totalOf(GiftLedger::SIDE_SENDER, $this->u['rcv'], self::FROM, self::TO, [983001]));
    }

    public function test_standing_is_the_total_the_rank_and_the_gap_to_the_user_ahead(): void
    {
        $this->assertSame(['total' => 600, 'rank' => 1, 'gap' => null], GiftBoards::standing(GiftLedger::SIDE_SENDER, $this->u['top'], self::FROM, self::TO, [983001]));
        $this->assertSame(['total' => 300, 'rank' => 2, 'gap' => 300], GiftBoards::standing(GiftLedger::SIDE_SENDER, $this->u['mid'], self::FROM, self::TO, [983001]), 'the user ahead has 600: 300 more');
        $this->assertSame(['total' => 120, 'rank' => 3, 'gap' => 180], GiftBoards::standing(GiftLedger::SIDE_SENDER, $this->u['low'], self::FROM, self::TO, [983001]), 'the next one up is mid, with 300');
        $this->assertSame(['total' => 0, 'rank' => null, 'gap' => null], GiftBoards::standing(GiftLedger::SIDE_SENDER, $this->u['rcv'], self::FROM, self::TO, [983001]));
        $this->assertSame(['total' => 120, 'rank' => 1, 'gap' => null], GiftBoards::standing(GiftLedger::SIDE_SENDER, $this->u['low'], self::FROM, self::TO, null, true), 'among the PK gifts he is first');
    }
}
