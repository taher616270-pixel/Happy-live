<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Tests\Support\NewGiftFlag;
use Modules\Wallet\Enum\UserCoinLogType;
use App\Models\User;
use Modules\Wallet\Entities\UserCoinLog;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * #623 (Ziad's pattern review): one test per thing CoinCredit does besides adding, so none of them can be dropped
 * unnoticed: NULL balance, new_gift in the statement and on the model, the cache clears, the model sync, the ledger
 * line inside the transaction, a missing user, and a bad amount.
 */
class CoinCreditTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    private function user(array $attrs = []): User
    {
        $id = DB::table('users')->insertGetId($attrs + [
            'name' => 'i623c-' . ++$this->seq, 'uid' => 'C623' . random_int(100000, 999999) . $this->seq, 'coin_balance' => 100, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function row(User $u): object
    {
        return DB::table('users')->where('id', $u->id)->first();
    }

    public function test_it_adds_to_the_balance_and_returns_it(): void
    {
        $u = $this->user();

        $this->assertEquals(110, CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD));
        $this->assertEquals(110, $this->row($u)->coin_balance);
    }

    public function test_a_null_balance_becomes_the_amount_not_null(): void
    {
        $u = $this->user(['coin_balance' => null]);

        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD);

        $this->assertNotNull($this->row($u)->coin_balance, 'NULL + n stayed NULL');
        $this->assertEquals(10, $this->row($u)->coin_balance);
    }

    public function test_new_gift_is_raised_in_the_row_and_on_the_model(): void
    {
        NewGiftFlag::skipUnlessThere($this);
        $u = $this->user();

        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD);

        $this->assertEquals(1, $this->row($u)->new_gift, 'the statement did not raise new_gift');
        $this->assertEquals(1, $u->new_gift, 'the caller model did not get new_gift');
    }

    public function test_the_user_caches_are_cleared(): void
    {
        $u = $this->user();
        Cache::put("data_user_{$u->id}", 'stale', 600);

        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD);

        $this->assertNull(Cache::get("data_user_{$u->id}"), 'data_user_ survived');
    }

    private function takeOverAgencyCall(array &$told): void
    {
        $prop = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $saved = $prop->getValue();
        $this->beforeApplicationDestroyed(fn () => $prop->setValue(null, $saved));
        $calls = $saved;
        unset($calls['agency.clear_cache']);
        $prop->setValue(null, $calls);
        \App\Support\FeatureCalls::register('agency.clear_cache', 'qa', function ($agencyId) use (&$told) {
            $told[] = $agencyId;
        });
    }

    public function test_the_agency_is_told_to_clear_its_cache_for_a_user_with_an_agency(): void
    {
        $told = [];
        $this->takeOverAgencyCall($told);
        $u = $this->user();
        $u->agency_id = 77;

        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD);

        $this->assertSame([77], $told);
    }

    public function test_no_agency_call_is_made_for_a_user_without_an_agency(): void
    {
        $told = [];
        $this->takeOverAgencyCall($told);

        CoinCredit::credit($this->user(), 10, UserCoinLogType::ADMIN_REWARD);

        $this->assertSame([], $told);
    }

    public function test_the_caller_model_is_in_line_so_a_later_save_cannot_write_the_old_balance_back(): void
    {
        $u = $this->user();

        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD);
        $this->assertFalse($u->isDirty('coin_balance'), 'the model still thinks coin_balance changed');
        $this->assertEquals(110, $u->coin_balance);

        DB::table('users')->where('id', $u->id)->decrement('coin_balance', 50); // spent elsewhere
        $u->name = 'renamed-' . $u->id;
        $u->save();

        $this->assertEquals(60, $this->row($u)->coin_balance, 'save() wrote the stale balance back');
    }

    public function test_the_ledger_line_is_written_with_the_balance_it_landed_on(): void
    {
        $u = $this->user();

        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD);

        $log = DB::table('user_coin_logs')->where('user_id', $u->id)->first();
        $this->assertNotNull($log);
        $this->assertEquals(100, $log->amount_before);
        $this->assertEquals(10, $log->amount);
    }

    public function test_a_failed_ledger_line_rolls_the_credit_back(): void
    {
        $u = $this->user();
        Event::listen('eloquent.creating: ' . UserCoinLog::class, function () {
            throw new \RuntimeException('log failed');
        });

        try {
            CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD);
            $this->fail('the credit did not fail with its log');
        } catch (\RuntimeException $e) {
            $this->assertSame('log failed', $e->getMessage());
        } finally {
            Event::forget('eloquent.creating: ' . UserCoinLog::class);
        }

        $this->assertEquals(100, $this->row($u)->coin_balance, 'the credit survived its failed log: a retried job would pay twice');
    }

    public function test_a_missing_or_deleted_user_is_an_error_not_a_silent_no_op(): void
    {
        $u = $this->user();
        DB::table('users')->where('id', $u->id)->update(['deleted_at' => now()]);

        $this->expectException(\DomainException::class);
        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD);
    }

    public function test_zero_and_negative_amounts_are_refused_without_touching_the_row(): void
    {
        $u = $this->user();
        $ledgerBefore = DB::table('f_wallet__coin_ledger')->where('user_id', $u->id)->count();
        foreach ([0, -5] as $bad) {
            try {
                CoinCredit::credit($u, $bad, UserCoinLogType::ADMIN_REWARD);
                $this->fail("amount {$bad} was accepted");
            } catch (\InvalidArgumentException) {
            }
        }
        // a charge that is worth nothing (what a payer would have paid for) is refused whole: the balance, the coin history and the ledger stay as they were
        $this->assertEquals(100, $this->row($u)->coin_balance);
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
        $this->assertSame($ledgerBefore, DB::table('f_wallet__coin_ledger')->where('user_id', $u->id)->count());
    }

    public function test_add_credits_without_writing_a_ledger_line(): void
    {
        $u = $this->user(['coin_balance' => null]);

        CoinCredit::add($u, 7);

        $this->assertEquals(7, $this->row($u)->coin_balance);
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }
}
