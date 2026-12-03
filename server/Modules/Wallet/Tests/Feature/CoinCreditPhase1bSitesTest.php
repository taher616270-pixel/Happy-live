<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Tests\Support\NewGiftFlag;
use Modules\Wallet\Helpers\CoinHelper;
use Modules\Wallet\Entities\CoinLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #638 phase 1b: the OPay credit (the weekly-CP coin reward is paid by the rewards feature now: its own door, not a coin write of its own) (CoinHelper::applyCoinLog) add through CoinCredit. The
 * old `$user->increment('coin_balance', n)` left a NULL balance NULL (the money vanished), raised no new_gift and cleared no cache.
 * Each test builds that shape on purpose.
 */
class CoinCreditPhase1bSitesTest extends TestCase
{
    use DatabaseTransactions;

    private function user(?int $coinBalance): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'i638b-' . uniqid(), 'uid' => 'I638B' . random_int(100000, 999999), 'coin_balance' => $coinBalance, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function row(User $u): object
    {
        return DB::table('users')->where('id', $u->id)->first();
    }

    public function test_the_opay_credit_reaches_a_null_balance_and_still_credits_once(): void
    {
        NewGiftFlag::skipUnlessThere($this);
        $user = $this->user(null);
        $log = CoinLog::create([
            'obtained_coins' => 4000, 'user_id' => $user->id, 'user_type' => User::class, 'method' => 'opay', 'status' => 0,
            'trx' => 'opay-i638b-' . uniqid(),
        ]);

        CoinHelper::applyCoinLog($log);
        CoinHelper::applyCoinLog($log->fresh());

        $this->assertEquals(4000, $this->row($user)->coin_balance, 'a NULL balance swallowed the OPay credit, or the replay paid twice');
        $this->assertEquals(1, $this->row($user)->new_gift);
        $this->assertEquals(1, (int) $log->fresh()->status);
    }

    public function test_an_opay_log_of_zero_coins_is_a_no_op_not_an_error(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('coin_logs')) {
            $this->markTestSkipped('coin_logs is the payment gateways table: this check runs where that feature is installed');
        }
        $user = $this->user(10);
        $log = CoinLog::create([
            'obtained_coins' => 0, 'user_id' => $user->id, 'user_type' => User::class, 'method' => 'opay', 'status' => 0,
            'trx' => 'opay-i638b-' . uniqid(),
        ]);

        CoinHelper::applyCoinLog($log);

        $this->assertEquals(10, $this->row($user)->coin_balance);
        $this->assertEquals(1, (int) $log->fresh()->status);
    }
}
