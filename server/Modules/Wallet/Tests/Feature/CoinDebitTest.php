<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Tests\Support\NewGiftFlag;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use App\Models\User;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Modules\Wallet\Services\Ledger\DebitResult;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * WLT-2: the one way a feature takes coins from users.coin_balance. The key is held in the ledger line FIRST, inside the
 * caller's transaction, so a retry with the same key is `replayed` and moves nothing; a refused spend rolls the held
 * key back with it so the same key can be retried after a top-up.
 */
class CoinDebitTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    private function user(array $attrs = []): User
    {
        $id = DB::table('users')->insertGetId($attrs + [
            'name' => 'wlt2-' . ++$this->seq, 'uid' => 'WLT2' . random_int(100000, 999999) . $this->seq, 'coin_balance' => 100, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function coinBalance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function lines(User $u, ?string $key = null)
    {
        return DB::table('user_coin_logs')->where('user_id', $u->id)
            ->when($key !== null, fn ($q) => $q->where('idempotency_key', $key))->get();
    }

    public function test_it_takes_the_coins_and_writes_one_ledger_line_carrying_the_key(): void
    {
        $u = $this->user();

        $r = DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'k-1', 'my family'));

        $this->assertInstanceOf(DebitResult::class, $r);
        $this->assertSame(70, $r->balanceAfter);
        $this->assertFalse($r->replayed);
        $this->assertSame(70, $this->coinBalance($u));
        $lines = $this->lines($u, 'k-1');
        $this->assertCount(1, $lines);
        $this->assertEquals(-30, (float) $lines[0]->amount);
        $this->assertEquals(100, (float) $lines[0]->amount_before);
        $this->assertSame('my family', $lines[0]->item_name);
    }

    public function test_the_same_key_twice_takes_the_coins_once_and_says_replayed(): void
    {
        $u = $this->user();

        DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'k-2'));
        $again = DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'k-2'));

        $this->assertTrue($again->replayed);
        $this->assertSame(70, $again->balanceAfter);
        $this->assertSame(70, $this->coinBalance($u));
        $this->assertCount(1, $this->lines($u, 'k-2'));
    }

    public function test_the_same_key_for_another_user_is_a_different_purchase(): void
    {
        $a = $this->user();
        $b = $this->user();

        DB::transaction(fn () => CoinDebit::charge($a, 10, UserCoinLogType::FAMILY, 'shared'));
        $r = DB::transaction(fn () => CoinDebit::charge($b, 10, UserCoinLogType::FAMILY, 'shared'));

        $this->assertFalse($r->replayed);
        $this->assertSame(90, $this->coinBalance($b));
    }

    public function test_a_refused_spend_throws_with_the_numbers_and_holds_no_key(): void
    {
        $u = $this->user(['coin_balance' => 20]);

        try {
            DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'k-3'));
            $this->fail('a spend over the balance was accepted');
        } catch (NotInfMoneyException $e) {
            $this->assertSame(30, $e->required);
            $this->assertSame(20, $e->available);
        }

        $this->assertSame(20, $this->coinBalance($u));
        $this->assertCount(0, $this->lines($u, 'k-3'), 'the refused spend left its key held');

        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 50]);
        $retry = DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'k-3'));
        $this->assertFalse($retry->replayed, 'the retry after a top-up was read as a replay');
        $this->assertSame(20, $retry->balanceAfter);
    }

    public function test_it_never_drives_the_balance_negative_and_a_null_balance_reads_as_zero(): void
    {
        $u = $this->user(['coin_balance' => null]);

        $this->expectException(NotInfMoneyException::class);
        DB::transaction(fn () => CoinDebit::charge($u, 1, UserCoinLogType::FAMILY, 'k-4'));
    }

    public function test_a_failure_after_the_debit_rolls_the_coins_and_the_key_back(): void
    {
        $u = $this->user();

        try {
            DB::transaction(function () use ($u) {
                CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'k-5');
                throw new \RuntimeException('the goods could not be created');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(100, $this->coinBalance($u));
        $this->assertCount(0, $this->lines($u, 'k-5'));

        $retry = DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'k-5'));
        $this->assertFalse($retry->replayed, 'a key whose parent transaction rolled back was read as spent');
        $this->assertSame(70, $retry->balanceAfter);
    }

    public function test_it_refuses_a_non_positive_amount_an_empty_key_and_a_merged_ledger_type(): void
    {
        $u = $this->user();

        foreach ([[0, 'k'], [-5, 'k'], [10, ''], [10, str_repeat('x', 192)]] as [$amount, $key]) {
            try {
                CoinDebit::charge($u, $amount, UserCoinLogType::FAMILY, $key);
                $this->fail("accepted amount={$amount} key length " . strlen($key));
            } catch (\InvalidArgumentException) {
            }
        }

        // GIFT's ledger line is merged into the previous row by a queued job: a per-row key cannot hold there
        $this->expectException(\InvalidArgumentException::class);
        CoinDebit::charge($u, 10, UserCoinLogType::GIFT, 'k-6');
    }

    public function test_the_caller_model_is_brought_in_line_and_the_caches_are_cleared(): void
    {
        $u = $this->user();
        \Illuminate\Support\Facades\Cache::put("data_user_{$u->id}", 'stale', 600);

        DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'k-7'));

        $this->assertEquals(70, $u->coin_balance);
        $this->assertFalse($u->isDirty('coin_balance'), 'a later save() of the model would write the old balance back');
        $this->assertNull(\Illuminate\Support\Facades\Cache::get("data_user_{$u->id}"));
    }

    public function test_the_same_key_for_a_different_amount_type_or_direction_is_a_conflict_never_a_replay(): void
    {
        $u = $this->user();
        DB::transaction(fn () => CoinDebit::charge($u, 100, UserCoinLogType::FAMILY, 'op'));

        // a bigger spend under the same key
        $this->assertConflict(fn () => CoinDebit::charge($u, 500, UserCoinLogType::FAMILY, 'op'));
        // another type
        $this->assertConflict(fn () => CoinDebit::charge($u, 100, UserCoinLogType::PACK, 'op'));
        // the opposite direction: a grant under a spend's key
        $this->assertConflict(fn () => \Modules\Wallet\Services\Ledger\CoinCredit::credit($u, 100, UserCoinLogType::FAMILY, null, 'op'));

        $this->assertSame(0, $this->coinBalance($u), 'a conflicting call moved coins');
        $this->assertCount(1, $this->lines($u, 'op'));
    }

    public function test_a_grant_key_reused_as_a_spend_is_a_conflict(): void
    {
        $u = $this->user();
        \Modules\Wallet\Services\Ledger\CoinCredit::credit($u, 100, UserCoinLogType::ADMIN_REWARD, null, 'op2');

        $this->assertConflict(fn () => CoinDebit::charge($u, 50, UserCoinLogType::ADMIN_REWARD, 'op2'));
        $this->assertSame(200, $this->coinBalance($u));
    }

    private function assertConflict(\Closure $call): void
    {
        try {
            DB::transaction($call);
            $this->fail('the same key for another operation was answered instead of refused');
        } catch (\Modules\Wallet\Services\Ledger\IdempotencyKeyConflict) {
            $this->assertTrue(true);
        }
    }

    public function test_the_key_is_checked_before_the_database_sees_it(): void
    {
        $u = $this->user();

        foreach (['', "k
", 'Z ', ' Z', 'مفتاح', 'k#1', 'k/1', str_repeat('k', 192)] as $bad) {
            try {
                CoinDebit::charge($u, 1, UserCoinLogType::FAMILY, $bad);
                $this->fail('accepted the key ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
            }
        }
        foreach (['family_create:abc-1.2|x', 'Z', str_repeat('k', 191)] as $good) {
            CoinDebit::charge($u, 1, UserCoinLogType::FAMILY, $good);
        }
        $this->assertSame(97, $this->coinBalance($u));
    }

    public function test_the_amount_must_be_finite_and_within_the_per_call_cap(): void
    {
        $u = $this->user();

        foreach ([PHP_INT_MAX, \Modules\Wallet\Services\Ledger\LedgerKey::MAX_COINS_PER_CALL + 1] as $bad) {
            try {
                CoinDebit::charge($u, $bad, UserCoinLogType::FAMILY, 'cap');
                $this->fail('accepted ' . $bad);
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame(100, $this->coinBalance($u));
    }
}
