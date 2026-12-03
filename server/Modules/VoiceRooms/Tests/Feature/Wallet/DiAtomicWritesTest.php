<?php

namespace Modules\VoiceRooms\Tests\Feature\Wallet;

use Modules\VoiceRooms\Domain\Services\RoomPrivateComments;
use App\Models\Config;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\Wallet\Entities\UserCoinLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\DailyPrize\Http\Controllers\Api\DailyGiftController;
use Modules\SpecialMessage\Http\Services\SpecialMessageService;
use Tests\TestCase;

/**
 * `users.coin_balance` is written by around twenty code paths. Most of them read the
 * column into a PHP model, do the arithmetic in PHP, and write the RESULT back
 * as an absolute value with save(). An absolute write does not say "take 50",
 * it says "the balance is now 950" - and it says it based on a number that was
 * read some milliseconds earlier, outside any lock.
 *
 * That is only safe while no one else writes the column in between. Everyone
 * else does: the gift send path debits with `coin_balance - n`, the host/room/family
 * shares credit with `coin_balance + n`, the redemption path debits under a row lock.
 * Those are all atomic and all correct on their own - and every one of them is
 * erased if an absolute write lands on top of it.
 *
 * The loss is silent in both directions, and which direction depends only on
 * which side of the absolute write the other transaction committed:
 *
 *   absolute DEBIT over a concurrent CREDIT  -> the credit disappears
 *                                               (the user paid for nothing)
 *   absolute CREDIT over a concurrent DEBIT  -> the debit disappears
 *                                               (coins are created)
 *
 * Every ledger row still says the operation succeeded, because each writer
 * logged its own intent and no one ever compares the log to the column.
 *
 * The concurrency below is real: the competing write runs on a second, separate
 * PDO handle and COMMITS before the path under test saves, exactly as a second
 * PHP-FPM worker would. The model the path is handed is the one the auth
 * middleware resolved at the top of the request - deliberately stale by then,
 * which is the whole point.
 */
class DiAtomicWritesTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('DailyPrize', 'Family');

        // The three paths dispatch room frames, zego pushes and notifications.
        // None of them touch users.coin_balance; letting them run would only add network.
        Queue::fake();

        Cache::flush();

        // A genuinely separate PDO handle - same server, same database, its own
        // session and its own transaction. Identical to ExchangeRaceTest.
        config(['database.connections.race' => config('database.connections.mysql')]);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection('mysql');
        DB::purge('race');

        parent::tearDown();
    }

    private function holder(int $balance): User
    {
        return User::factory()->create([
            'type_user' => 0,
            'agency_id' => 0,
            'is_host'   => 0,
            'coin_balance'        => $balance,
        ]);
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    /**
     * A gift credit landing on another connection, committed. This is the exact
     * statement GiftLogController::addHostCoins/addRoomCoins/addFamilyCoins
     * issue - `coin_balance + n`, no lock, correct on its own.
     */
    private function concurrentCredit(int $userId, int $amount): void
    {
        DB::setDefaultConnection('race');

        try {
            DB::table('users')->where('id', $userId)->update(['coin_balance' => DB::raw('coin_balance + ' . $amount)]);
        } finally {
            DB::setDefaultConnection('mysql');
        }
    }

    /**
     * A gift send debiting on another connection, committed. The statement
     * UpdateUserWhenSendGift::send() issues - `coin_balance - n` gated by `coin_balance >= n`.
     */
    private function concurrentDebit(int $userId, int $amount): void
    {
        DB::setDefaultConnection('race');

        try {
            DB::table('users')
                ->where('id', $userId)
                ->where('coin_balance', '>=', $amount)
                ->update(['coin_balance' => DB::raw('coin_balance - ' . $amount)]);
        } finally {
            DB::setDefaultConnection('mysql');
        }
    }

    private function setConfig(string $name, $value): void
    {
        Config::query()->updateOrCreate(['name' => $name], ['value' => $value]);
        Cache::forget('all_configs');
    }

    // ------------------------------------------------------------------
    // 1. Room comments - the most frequently executed coin_balance writer there is.
    //    Every paid comment in every open room runs it.
    // ------------------------------------------------------------------

    private function sendComment(User $user, int $roomId): void
    {
        app(SpecialMessageService::class)->send($user, [
            'room_id' => $roomId,
            'message' => 'adam-coin_balance-audit',
        ]);
    }

    private function roomFor(User $owner): Room
    {
        $id = DB::table('rooms')->insertGetId([
            'numid'       => (string) random_int(100000, 999999),
            'uid'         => $owner->id,
            'room_name'   => 'adam-coin_balance-audit',
            'type'        => 'audio',
            'room_status' => 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return Room::findOrFail($id);
    }

    public function test_a_paid_comment_does_not_erase_a_gift_that_landed_mid_request(): void
    {
        $this->setConfig('special_message_coin', 50);

        $user = $this->holder(1000);
        $room = $this->roomFor($user);

        // What the auth middleware resolved at the top of the request.
        $inFlight = User::find($user->id);

        // While the request was building its payload, a gift paid the user 500.
        $this->concurrentCredit($user->id, 500);
        $this->assertSame(1500, $this->balance($user->id));

        $this->sendComment($inFlight, $room->id);

        $this->assertSame(
            1450,
            $this->balance($user->id),
            'the comment costs 50; the 500-coin gift that committed mid-request must survive it'
        );
    }

    public function test_two_concurrent_paid_comments_both_charge(): void
    {
        $this->setConfig('special_message_coin', 50);

        $user = $this->holder(1000);
        $room = $this->roomFor($user);

        $first  = User::find($user->id);
        $second = User::find($user->id);

        $this->sendComment($first, $room->id);

        DB::setDefaultConnection('race');
        try {
            $this->sendComment($second, $room->id);
        } finally {
            DB::setDefaultConnection('mysql');
        }

        $this->assertSame(900, $this->balance($user->id), 'two comments at 50 cost 100, not 50');
    }

    public function test_a_single_paid_comment_still_charges_exactly_once(): void
    {
        $this->setConfig('special_message_coin', 50);

        $user = $this->holder(1000);
        $room = $this->roomFor($user);

        $this->sendComment($user, $room->id);

        $this->assertSame(950, $this->balance($user->id));
        $this->assertEquals(950, $user->coin_balance, 'the caller keeps reading the model it passed in');

        $log = DB::table('user_coin_logs')->where('user_id', $user->id)->orderByDesc('id')->first();
        $this->assertNotNull($log);
        $this->assertEquals(1000, (int) $log->amount_before);
    }

    public function test_a_paid_comment_is_refused_when_the_balance_is_short(): void
    {
        $this->setConfig('special_message_coin', 50);

        $user = $this->holder(10);
        $room = $this->roomFor($user);

        $this->expectException(\Modules\Wallet\Exceptions\NotInfMoneyException::class);

        try {
            $this->sendComment($user, $room->id);
        } finally {
            $this->assertSame(10, $this->balance($user->id), 'a refused comment moves nothing');
        }
    }

    // ------------------------------------------------------------------
    // 2. Private room comments - same shape, larger amount (100 by default).
    // ------------------------------------------------------------------

    private function privateComment(User $from, User $to, User $owner): void
    {
        app(RoomPrivateComments::class)->privateComment($to->id, 'adam-coin_balance-audit', $owner->id, $from);
    }

    public function test_a_private_comment_does_not_erase_a_gift_that_landed_mid_request(): void
    {
        $this->setConfig('private_comment_price', 100);

        $sender = $this->holder(1000);
        $owner  = $this->holder(0);
        $target = $this->holder(0);
        $this->roomFor($owner);

        $inFlight = User::find($sender->id);

        $this->concurrentCredit($sender->id, 500);

        $this->privateComment($inFlight, $target, $owner);

        $this->assertSame(
            1400,
            $this->balance($sender->id),
            'the private comment costs 100; the concurrent 500-coin credit must survive'
        );
    }

    public function test_a_single_private_comment_still_charges_exactly_once(): void
    {
        $this->setConfig('private_comment_price', 100);

        $sender = $this->holder(1000);
        $owner  = $this->holder(0);
        $target = $this->holder(0);
        $this->roomFor($owner);

        [$toUser, $price] = app(RoomPrivateComments::class)
            ->privateComment($target->id, 'adam-coin_balance-audit', $owner->id, $sender);

        $this->assertSame(900, $this->balance($sender->id));
        $this->assertEquals(900, $sender->coin_balance);
        $this->assertEquals($target->id, $toUser->id);
        $this->assertEquals(100, $price);
        $this->assertSame(1, DB::table('room_private_messages')->where('from_user_id', $sender->id)->count());
    }

    /**
     * voice-room/meow-live-backend#42: chargeCoins() used to be called with
     * `null` as the ledger type here, so the 100-coin charge moved the
     * balance but left no user_coin_logs row behind - a debit the user could
     * never explain from their own wallet history.
     *
     * RED before the fix: no row at all (this assertion never had anything
     * to find). Not built against the fixed reader/writer pair - it inserts
     * nothing itself; it only calls the real production path and looks for
     * what it left behind, the same as every other test in this file.
     */
    public function test_a_private_comment_writes_a_ledger_row(): void
    {
        $this->setConfig('private_comment_price', 100);

        $sender = $this->holder(1000);
        $owner  = $this->holder(0);
        $target = $this->holder(0);
        $this->roomFor($owner);

        $this->privateComment($sender, $target, $owner);

        $log = DB::table('user_coin_logs')->where('user_id', $sender->id)->latest('id')->first();

        $this->assertNotNull($log, 'the private comment charge left no user_coin_logs row at all');
        $this->assertSame(-100.0, (float) $log->amount);
        $this->assertSame(1000.0, (float) $log->amount_before);
        $this->assertSame(\Modules\Wallet\Enum\UserCoinLogType::PRIVATE_COMMENT->value, $log->type);
    }

    /**
     * voice-room/meow-live-backend#376: chargeCoins()'s debit (a raw,
     * already-committed UPDATE) and its ledger write
     * (UserCoinLogHelper::logByType()) used to be two independent
     * statements with no transaction around either of them. If the ledger
     * write threw AFTER the debit had already committed, the coins were
     * gone with no user_coin_logs row and no way back.
     *
     * A dedicated exception (not \RuntimeException, which
     * PHPUnit\Framework\AssertionFailedError itself extends - a catch on it
     * here would silently swallow $this->fail(), see #364's review) forces
     * the ledger write to fail via a `creating` hook on UserCoinLog, exactly
     * the write chargeCoins() makes for a PRIVATE_COMMENT charge.
     *
     * RED before the fix: the debit commits immediately (raw UPDATE, no
     * transaction), so the balance stays at 900 (and the private message is
     * still created) even though the whole call throws - a charge with no
     * ledger row and no way to undo it. Green after: the debit and the
     * message must both roll back together with the failed ledger write.
     */
    public function test_a_failed_ledger_write_rolls_the_debit_back_too(): void
    {
        $this->setConfig('private_comment_price', 100);

        $sender = $this->holder(1000);
        $owner  = $this->holder(0);
        $target = $this->holder(0);
        $this->roomFor($owner);

        UserCoinLog::creating(function () {
            throw new class ('simulated: user_coin_logs write failed') extends \Exception {};
        });

        $threw = false;
        try {
            $this->privateComment($sender, $target, $owner);
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertSame('simulated: user_coin_logs write failed', $e->getMessage());
        }

        $this->assertTrue($threw, 'the ledger failure must propagate - a swallowed failure would leave the debit uncorrected and silent');
        $this->assertSame(1000, $this->balance($sender->id), 'the debit must roll back when the ledger write fails - the coins cannot be left spent with no record');
        $this->assertSame(
            0,
            DB::table('room_private_messages')->where('from_user_id', $sender->id)->count(),
            'the message must not be created either - the whole charge failed, not just its ledger half'
        );
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $sender->id)->count());
    }

    public function test_a_private_comment_is_refused_when_the_balance_is_short(): void
    {
        $this->setConfig('private_comment_price', 100);

        $sender = $this->holder(10);
        $owner  = $this->holder(0);
        $target = $this->holder(0);
        $this->roomFor($owner);

        $this->expectException(\Exception::class);

        try {
            $this->privateComment($sender, $target, $owner);
        } finally {
            $this->assertSame(10, $this->balance($sender->id), 'a refused private comment moves nothing');
            $this->assertSame(0, DB::table('room_private_messages')->where('from_user_id', $sender->id)->count());
        }
    }

    // ------------------------------------------------------------------
    // 3. The daily gift - an absolute CREDIT, which fails the other way:
    //    it erases a concurrent debit and therefore MINTS coins.
    // ------------------------------------------------------------------

    private function claimDailyCoins(User $user, int $amount): void
    {
        app(DailyGiftController::class)->assignGiftToUser('coins', $user, $amount, 0);
    }

    public function test_the_daily_gift_does_not_mint_coins_by_erasing_a_concurrent_spend(): void
    {
        $user = $this->holder(1000);

        $inFlight = User::find($user->id);

        // The user sent a 200-coin gift while the daily-gift request was in
        // flight. That debit is atomic and correct.
        $this->concurrentDebit($user->id, 200);
        $this->assertSame(800, $this->balance($user->id));

        $this->claimDailyCoins($inFlight, 500);

        $this->assertSame(
            1300,
            $this->balance($user->id),
            '1000 - 200 spent + 500 claimed = 1300; anything higher is coins created out of nothing'
        );
    }

    public function test_the_daily_gift_still_pays_out_once_and_flags_the_gift_badge(): void
    {
        $user = $this->holder(1000);
        DB::table('users')->where('id', $user->id)->update(['new_gift' => 0]);
        $user->refresh();

        $this->claimDailyCoins($user, 500);

        $row = DB::table('users')->where('id', $user->id)->first();

        $this->assertEquals(1500, (int) $row->coin_balance);
        $this->assertEquals(
            1,
            (int) $row->new_gift,
            'User::boot() sets new_gift whenever coin_balance rises - an atomic write must keep doing it'
        );

        $log = DB::table('user_coin_logs')->where('user_id', $user->id)->orderByDesc('id')->first();
        $this->assertNotNull($log);
        $this->assertEquals(1000, (int) $log->amount_before);
    }

    public function test_writing_di_invalidates_the_cached_user_payload(): void
    {
        $user = $this->holder(1000);

        Cache::forever("data_user_{$user->id}", ['coin_balance' => 1000]);

        $this->claimDailyCoins($user, 500);

        $this->assertNull(
            Cache::get("data_user_{$user->id}"),
            'the updated model event busted this cache; a raw statement must bust it explicitly'
        );
    }
}
