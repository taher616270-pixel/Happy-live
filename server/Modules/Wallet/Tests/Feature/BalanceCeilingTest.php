<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Enum\UserDiamondLogType;
use Modules\Wallet\Exceptions\BalanceCeilingExceeded;
use Modules\Wallet\Services\Diamonds\UserDiamondCredit;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * Owner 11-16: no balance passes 9e15 (a screen or a script counts it exactly only up to 2^53). The limit is on the BALANCE a grant or a
 * correction would leave, not only on the amount: a refused credit writes nothing (no line, no half move).
 */
class BalanceCeilingTest extends TestCase
{
    use DatabaseTransactions;

    private const CEILING = 9_000_000_000_000_000;

    private function user(array $columns = []): User
    {
        $id = DB::table('users')->insertGetId($columns + [
            'name' => 'ceil-' . uniqid(), 'uid' => 'CE' . random_int(1000000, 9999999), 'coin_balance' => 0, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function coins(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    public function test_a_coin_credit_that_would_pass_nine_quadrillion_is_refused_and_writes_nothing(): void
    {
        $u = $this->user(['coin_balance' => self::CEILING - 1]);

        try {
            CoinCredit::credit($u, 2, UserCoinLogType::ADMIN_REWARD);
            $this->fail('a balance past 9e15 was accepted');
        } catch (BalanceCeilingExceeded) {
            $this->assertTrue(true);
        }
        $this->assertSame(self::CEILING - 1, $this->coins($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count(), 'the log line went with the refused credit');

        $this->assertSame(self::CEILING, (int) CoinCredit::credit($u, 1, UserCoinLogType::ADMIN_REWARD), 'exactly 9e15 is allowed');
        $this->expectException(BalanceCeilingExceeded::class);
        CoinCredit::credit($u, 1, UserCoinLogType::ADMIN_REWARD);
    }

    public function test_a_keyed_credit_through_the_port_is_refused_the_same_way_and_the_key_stays_free(): void
    {
        $u = $this->user(['coin_balance' => self::CEILING - 10]);

        try {
            FeatureCalls::call('wallet.credit_coins', null, $u, 11, 'gift-ranking', 'ceiling-key-1');
            $this->fail('a balance past 9e15 was accepted');
        } catch (BalanceCeilingExceeded) {
            $this->assertTrue(true);
        }
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count(), 'no line, so the key was not spent');

        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'gift-ranking', 'ceiling-key-1');
        $this->assertSame(self::CEILING, $this->coins($u));
    }

    public function test_a_diamond_credit_that_would_pass_nine_quadrillion_is_refused_and_a_replay_is_not(): void
    {
        $u = $this->user(['exchange_diamonds' => self::CEILING - 5]);

        try {
            UserDiamondCredit::credit([$u->id], 6, UserDiamondLogType::GIFT_AUDIO, 'ceiling-d-1');
            $this->fail('a balance past 9e15 was accepted');
        } catch (BalanceCeilingExceeded) {
            $this->assertTrue(true);
        }
        $this->assertSame(0, DB::table('f_wallet__diamond_logs')->where('user_id', $u->id)->count());

        UserDiamondCredit::credit([$u->id], 5, UserDiamondLogType::GIFT_AUDIO, 'ceiling-d-2');
        $this->assertSame(self::CEILING, (int) DB::table('users')->where('id', $u->id)->value('exchange_diamonds'));
        // the same operation again is a replay: it credits nothing and is not a ceiling refusal
        $this->assertSame([$u->id => false], UserDiamondCredit::credit([$u->id], 5, UserDiamondLogType::GIFT_AUDIO, 'ceiling-d-2'));
    }

    public function test_an_admin_correction_is_judged_on_the_balance_it_leaves_for_coins_diamonds_and_points(): void
    {
        foreach (['coin_balance', 'exchange_diamonds', 'points'] as $column) {
            $this->assertFalse(AdminBalanceAdjustment::exceedsColumn($column, self::CEILING), $column . ' at 9e15 is allowed');
            $this->assertTrue(AdminBalanceAdjustment::exceedsColumn($column, self::CEILING + 1), $column . ' at 9e15 + 1 is refused');
        }
        // total_points is bigint since Tasks 1.7.1: the 32-bit guard is gone, the one ceiling stays
        $this->assertFalse(AdminBalanceAdjustment::exceedsColumn('total_points', self::CEILING));
        $this->assertTrue(AdminBalanceAdjustment::exceedsColumn('total_points', self::CEILING + 1));
    }
}
