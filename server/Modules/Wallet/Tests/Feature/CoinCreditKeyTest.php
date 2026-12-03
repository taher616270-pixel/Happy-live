<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Tests\Support\NewGiftFlag;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Events\CoinsRecharged;
use App\Models\User;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CreditReceipt;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * WLT-2: CoinCredit with a per-operation key (replay credits nothing), the receipt, and CoinsRecharged: dispatched once,
 * after the commit, for recharge types only, with the id of the ledger line even when the caller sent no key.
 */
class CoinCreditKeyTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    private function user(array $attrs = []): User
    {
        $id = DB::table('users')->insertGetId($attrs + [
            'name' => 'wlt2c-' . ++$this->seq, 'uid' => 'WLT2C' . random_int(100000, 999999) . $this->seq, 'coin_balance' => 100, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function coinBalance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    public function test_a_keyed_credit_lands_once_and_a_replay_adds_nothing(): void
    {
        $u = $this->user();

        $first = CoinCredit::creditWithReceipt($u, 25, UserCoinLogType::ADMIN_REWARD, null, 'prize:1');
        $again = CoinCredit::creditWithReceipt($u, 25, UserCoinLogType::ADMIN_REWARD, null, 'prize:1');

        $this->assertInstanceOf(CreditReceipt::class, $first);
        $this->assertFalse($first->replayed);
        $this->assertEquals(125, $first->balanceAfter);
        $this->assertTrue($again->replayed);
        $this->assertEquals(125, $again->balanceAfter, 'a replay reports the balance the original left');
        $this->assertSame($first->ledgerId, $again->ledgerId);
        $this->assertSame(125, $this->coinBalance($u));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->where('idempotency_key', 'prize:1')->count());
        $line = DB::table('user_coin_logs')->where('id', $first->ledgerId)->first();
        $this->assertEquals(100, (float) $line->amount_before);
        $this->assertEquals(25, (float) $line->amount);
    }

    public function test_the_same_key_for_two_users_is_two_credits(): void
    {
        $a = $this->user();
        $b = $this->user();

        CoinCredit::credit($a, 10, UserCoinLogType::ADMIN_REWARD, null, 'same');
        $r = CoinCredit::creditWithReceipt($b, 10, UserCoinLogType::ADMIN_REWARD, null, 'same');

        $this->assertFalse($r->replayed);
        $this->assertSame(110, $this->coinBalance($b));
    }

    public function test_a_credit_without_a_key_works_as_before_and_returns_the_balance(): void
    {
        $u = $this->user();

        $this->assertEquals(110, CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD));
        $this->assertEquals(120, CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD));
    }

    public function test_a_key_needs_a_real_type_and_a_sane_length_and_never_rides_a_merged_type(): void
    {
        $u = $this->user();

        foreach ([['', UserCoinLogType::ADMIN_REWARD], [str_repeat('k', 192), UserCoinLogType::ADMIN_REWARD], ['k', UserCoinLogType::GIFT]] as [$key, $type]) {
            try {
                CoinCredit::credit($u, 10, $type, null, $key);
                $this->fail('accepted key length ' . strlen($key) . ' on ' . $type->value);
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame(100, $this->coinBalance($u), 'a refused key still moved coins');
    }

    public function test_a_failure_after_a_keyed_credit_rolls_the_coins_and_the_key_back(): void
    {
        $u = $this->user();

        try {
            DB::transaction(function () use ($u) {
                CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD, null, 'rb');
                throw new \RuntimeException('the rest of the grant failed');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(100, $this->coinBalance($u));
        $retry = CoinCredit::creditWithReceipt($u, 10, UserCoinLogType::ADMIN_REWARD, null, 'rb');
        $this->assertFalse($retry->replayed, 'a key whose parent transaction rolled back was read as spent');
    }

    public function test_a_recharge_dispatches_coins_recharged_with_the_ledger_line_id_keyed_or_not(): void
    {
        Event::fake([CoinsRecharged::class]);
        $u = $this->user();

        $keyless = CoinCredit::creditWithReceipt($u, 40, UserCoinLogType::APP_CHARGE);
        $keyed = CoinCredit::creditWithReceipt($u, 60, UserCoinLogType::PAYMENT, null, 'pay:9');

        Event::assertDispatchedTimes(CoinsRecharged::class, 2);
        Event::assertDispatched(CoinsRecharged::class, fn ($e) => $e->userId === $u->id && $e->ledgerId === $keyless->ledgerId
            && $e->source === 'agent' && $e->amount == 40 && $e->idempotencyKey === null && $e->type === 'app_charge' && $e->balanceAfter == 140);
        Event::assertDispatched(CoinsRecharged::class, fn ($e) => $e->ledgerId === $keyed->ledgerId
            && $e->source === 'gateway' && $e->idempotencyKey === 'pay:9' && $e->balanceAfter == 200);
        $this->assertNotNull($keyless->ledgerId);
    }

    public function test_each_recharge_type_names_its_source_and_a_prize_dispatches_nothing(): void
    {
        $this->assertSame('gateway', UserCoinLogType::GOOGLE_PAY->rechargeSource());
        $this->assertSame('gateway', UserCoinLogType::GOOGLE_PAY->rechargeSource());
        $this->assertSame('gateway', UserCoinLogType::PAYMENT->rechargeSource());
        $this->assertSame('agent', UserCoinLogType::APP_CHARGE->rechargeSource());
        $this->assertSame('admin', UserCoinLogType::ADMIN_CHARGES->rechargeSource());
        $this->assertSame('bd', UserCoinLogType::BD_CHARGES->rechargeSource());
        $this->assertSame('region', UserCoinLogType::REGION_CHARGES->rechargeSource());
        $this->assertNull(UserCoinLogType::RETURN_CHAGE->rechargeSource(), 'a chargeback is not a recharge');

        Event::fake([CoinsRecharged::class]);
        CoinCredit::credit($this->user(), 10, UserCoinLogType::ADMIN_REWARD);
        CoinCredit::credit($this->user(), 10, UserCoinLogType::DAILY_GIFT);
        Event::assertNotDispatched(CoinsRecharged::class);
    }

    public function test_a_replayed_recharge_dispatches_nothing_the_second_time(): void
    {
        Event::fake([CoinsRecharged::class]);
        $u = $this->user();

        CoinCredit::credit($u, 30, UserCoinLogType::PAYMENT, null, 'pay:1');
        CoinCredit::credit($u, 30, UserCoinLogType::PAYMENT, null, 'pay:1');

        Event::assertDispatchedTimes(CoinsRecharged::class, 1);
    }

    public function test_a_recharge_in_a_transaction_that_rolls_back_dispatches_nothing(): void
    {
        Event::fake([CoinsRecharged::class]);
        $u = $this->user();

        try {
            DB::transaction(function () use ($u) {
                CoinCredit::credit($u, 30, UserCoinLogType::PAYMENT, null, 'pay:rb');
                throw new \RuntimeException('the order could not be marked paid');
            });
        } catch (\RuntimeException) {
        }

        Event::assertNotDispatched(CoinsRecharged::class);
    }

    public function test_the_same_key_for_a_different_amount_or_type_is_a_conflict_not_a_replay(): void
    {
        $u = $this->user();
        CoinCredit::credit($u, 100, UserCoinLogType::ADMIN_REWARD, null, 'g1');

        foreach ([[500, UserCoinLogType::ADMIN_REWARD], [100, UserCoinLogType::DAILY_GIFT]] as [$coins, $type]) {
            try {
                CoinCredit::credit($u, $coins, $type, null, 'g1');
                $this->fail('the same key for another operation was answered instead of refused');
            } catch (\Modules\Wallet\Services\Ledger\IdempotencyKeyConflict) {
            }
        }
        $this->assertSame(200, $this->coinBalance($u));
    }

    public function test_the_key_and_the_amount_are_checked_before_the_database(): void
    {
        $u = $this->user();

        foreach (['k ', 'مفتاح', "k
", 'k#'] as $bad) {
            try {
                CoinCredit::credit($u, 1, UserCoinLogType::ADMIN_REWARD, null, $bad);
                $this->fail('accepted the key ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
            }
        }
        foreach ([NAN, INF, \Modules\Wallet\Services\Ledger\LedgerKey::MAX_COINS_PER_CALL + 1] as $badAmount) {
            try {
                CoinCredit::credit($u, $badAmount, UserCoinLogType::ADMIN_REWARD);
                $this->fail('accepted the amount ' . $badAmount);
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame(100, $this->coinBalance($u));
    }

    public function test_the_caches_are_cleared_only_after_the_transaction_commits(): void
    {
        $u = $this->user();
        \Illuminate\Support\Facades\Cache::put("data_user_{$u->id}", 'stale', 600);

        DB::transaction(function () use ($u) {
            CoinCredit::credit($u, 5, UserCoinLogType::ADMIN_REWARD);
            $this->assertSame('stale', \Illuminate\Support\Facades\Cache::get("data_user_{$u->id}"), 'cleared before the commit');
        });

        $this->assertNull(\Illuminate\Support\Facades\Cache::get("data_user_{$u->id}"));
    }
}
