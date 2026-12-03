<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\Gifts\Repositories\GiftLogRepository;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use Modules\Gifts\Providers\GiftsServiceProvider;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #1270 (W6 U1): the room board (RoomGiftLedger::senders) and "gifts.supporters" (a
 * receiver top senders) through FeatureCalls. These run the REAL registrations of GiftsServiceProvider (no fakes, no flush)
 * on real gift_logs rows and compare with what UserService::roomRanking / supporter used to compute inline.
 */
final class RoomGiftLedgerRealRowsTest extends TestCase
{
    use DatabaseTransactions;

    private Gift $gift;
    private User $s1;
    private User $s2;
    private User $s3;
    private User $receiver;
    private int $room;
    private int $otherRoom;

    protected function setUp(): void
    {
        parent::setUp();
        // the provider's own registration (same owner re-registers freely): no fakes, no flush
        GiftsServiceProvider::registerFeatureCalls();
        [$this->s1, $this->s2, $this->s3, $this->receiver] = User::factory()->count(4)->create()->all();
        $this->gift = Gift::create(['name' => 'rs', 'e_name' => 'rs', 'price' => 10, 'type' => 1]);
        $this->room = $this->makeRoom();
        $this->otherRoom = $this->makeRoom();
    }

    private function makeRoom(): int
    {
        return (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999) . random_int(10, 99), 'uid' => $this->s1->id, 'room_name' => 'RS',
            'type' => 'audio', 'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function log(array $o): void
    {
        GiftLog::create($o + [
            'giftId' => $this->gift->id, 'giftName' => 'rs', 'giftNum' => 1, 'giftPrice' => 10, 'sender_id' => $this->s1->id, 'receiver_id' => $this->receiver->id,
            'roomowner_id' => 900, 'room_id' => $this->room, 'agency_id' => null, 'app_profit_coins' => 0,
            'created_at' => '2026-03-10 10:00:00', 'updated_at' => '2026-03-10 10:00:00',
        ]);
    }

    /** the board as UserService::roomRanking built it before the port */
    private function legacyBoard(int $roomId, ?Carbon $from, ?Carbon $to, int $limit): array
    {
        $query = GiftLog::query()->where('room_id', $roomId);
        if ($from !== null) {
            $query = $query->whereBetween('created_at', [$from, $to]);
        }

        return $query->selectRaw('SUM(giftPrice) as exp, sender_id')->groupBy('sender_id')->orderByRaw('exp desc')->limit($limit)->get()
            ->reject(fn ($q) => $q->exp == 0)->map(fn ($r) => ['sender_id' => $r->sender_id, 'exp' => $r->exp])->values()->all();
    }

    private function board(int $roomId, $from, $to, int $limit): array
    {
        return array_map(
            fn ($r) => ['sender_id' => $r->sender_id, 'exp' => $r->exp],
            \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::senders($roomId, $from, $to, $limit)
        );
    }

    private function seedBoard(): void
    {
        $this->log(['giftPrice' => 10, 'sender_id' => $this->s1->id, 'created_at' => '2026-03-01 08:00:00']);
        $this->log(['giftPrice' => 15, 'sender_id' => $this->s1->id, 'created_at' => '2026-03-10 09:00:00']);
        $this->log(['giftPrice' => 20, 'sender_id' => $this->s2->id, 'created_at' => '2026-03-10 23:59:59']);
        $this->log(['giftPrice' => 5, 'sender_id' => $this->s3->id, 'created_at' => '2026-03-10 00:00:00']);
        $this->log(['giftPrice' => 99, 'sender_id' => $this->s3->id, 'room_id' => $this->otherRoom, 'created_at' => '2026-03-10 12:00:00']);
    }

    public function test_room_board_all_time_biggest_first_one_room_only(): void
    {
        $this->seedBoard();

        $rows = $this->board($this->room, null, null, 30);

        $this->assertSame([$this->s1->id, $this->s2->id, $this->s3->id], array_column($rows, 'sender_id'));
        $this->assertEquals([25, 20, 5], array_column($rows, 'exp'));
        $this->assertEquals($this->legacyBoard($this->room, null, null, 30), $rows);
        $this->assertSame([], $this->board(987654321, null, null, 30), 'a room without gifts: an empty board');
    }

    public function test_room_board_zero_totals_are_left_out(): void
    {
        $this->seedBoard();
        $this->log(['giftPrice' => 0, 'sender_id' => $this->s2->id, 'created_at' => '2026-03-02 08:00:00']);
        $zeroOnly = $this->makeRoom();
        $this->log(['giftPrice' => 0, 'sender_id' => $this->s3->id, 'room_id' => $zeroOnly]);

        $this->assertSame([], $this->board($zeroOnly, null, null, 30));
        $rows = $this->board($this->room, null, null, 30);
        $this->assertSame([$this->s1->id, $this->s2->id, $this->s3->id], array_column($rows, 'sender_id'));
        $this->assertEquals($this->legacyBoard($this->room, null, null, 30), $rows);
    }

    public function test_room_board_limit_cuts_before_the_zero_rule_like_the_old_query(): void
    {
        $this->seedBoard();

        $this->assertSame([$this->s1->id], array_column($this->board($this->room, null, null, 1), 'sender_id'));
        $this->assertSame([$this->s1->id, $this->s2->id], array_column($this->board($this->room, null, null, 2), 'sender_id'));
        $this->assertEquals($this->legacyBoard($this->room, null, null, 2), $this->board($this->room, null, null, 2));

        // a zero-total sender who fits inside the limit is dropped AFTER the limit (the board can come back shorter)
        $zeroRoom = $this->makeRoom();
        $this->log(['giftPrice' => 1, 'sender_id' => $this->s2->id, 'room_id' => $zeroRoom]);
        $this->log(['giftPrice' => 0, 'sender_id' => $this->s1->id, 'room_id' => $zeroRoom]);
        $this->assertSame([$this->s2->id], array_column($this->board($zeroRoom, null, null, 2), 'sender_id'));
        $this->assertEquals($this->legacyBoard($zeroRoom, null, null, 2), $this->board($zeroRoom, null, null, 2));
    }

    public function test_room_board_today_window_is_inclusive_at_both_ends(): void
    {
        $this->seedBoard();
        $from = Carbon::parse('2026-03-10 00:00:00');
        $to = Carbon::parse('2026-03-10 23:59:59');

        $rows = $this->board($this->room, $from, $to, 30);

        // s1: only the 09:00 gift; s2: the 23:59:59 edge; s3: the 00:00:00 edge; the 03-01 gift and the other room are out
        $this->assertSame([$this->s2->id, $this->s1->id, $this->s3->id], array_column($rows, 'sender_id'));
        $this->assertEquals([20, 15, 5], array_column($rows, 'exp'));
        $this->assertEquals($this->legacyBoard($this->room, $from, $to, 30), $rows);
    }

    public function test_room_board_window_applies_only_when_both_ends_are_given(): void
    {
        $this->seedBoard();
        $from = Carbon::parse('2026-03-10 00:00:00');
        $to = Carbon::parse('2026-03-10 23:59:59');
        $all = $this->board($this->room, null, null, 30);

        $this->assertEquals($all, $this->board($this->room, $from, null, 30));
        $this->assertEquals($all, $this->board($this->room, null, $to, 30));
        $this->assertNotEquals($all, $this->board($this->room, $from, $to, 30));
    }

    public function test_room_board_rows_carry_only_sender_id_and_exp(): void
    {
        $this->seedBoard();

        $row = \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::senders($this->room, null, null, 30)[0];

        $this->assertEqualsCanonicalizing(['sender_id', 'exp'], array_keys((array) $row));
    }

}
