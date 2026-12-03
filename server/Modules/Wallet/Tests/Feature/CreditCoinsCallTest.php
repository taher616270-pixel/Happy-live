<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * `wallet.credit_coins` (user, amount, reason[, key]): the ranking feature pays its coin prizes through it. Whole positive amounts only,
 * a closed list of reasons, one atomic credit with a ledger line a person can read, and a key that stops a retried payout paying twice.
 */
class CreditCoinsCallTest extends TestCase
{
    use DatabaseTransactions;

    private function user(int $coins = 100): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'ccc-' . uniqid(), 'uid' => 'CCC' . random_int(100000, 999999), 'coin_balance' => $coins, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    public function test_the_wallet_answers_the_call(): void
    {
        $this->assertSame('wallet', FeatureCalls::registered()['wallet.credit_coins'] ?? null);
    }

    public function test_it_adds_the_coins_and_writes_a_readable_ledger_line(): void
    {
        $u = $this->user(100);

        $after = FeatureCalls::call('wallet.credit_coins', 'not registered', $u, 250, 'gift-ranking');

        $this->assertEquals(350, $after);
        $this->assertSame(350, $this->balance($u));
        $line = DB::table('user_coin_logs')->where('user_id', $u->id)->first();
        $this->assertNotNull($line, 'no ledger line');
        $this->assertEquals(250, $line->amount);
        $this->assertEquals(100, $line->amount_before);
        $this->assertSame('gift-ranking', $line->item_name);
        $this->assertSame('gift-ranking', $line->sub_type);
    }

    public function test_a_user_id_is_accepted_as_well_as_a_model(): void
    {
        $u = $this->user(5);

        FeatureCalls::call('wallet.credit_coins', null, $u->id, 7, 'gift-ranking');

        $this->assertSame(12, $this->balance($u));
    }

    /** @dataProvider badAmounts */
    public function test_only_whole_positive_numbers_are_credited(mixed $amount): void
    {
        $u = $this->user(100);

        try {
            FeatureCalls::call('wallet.credit_coins', null, $u, $amount, 'gift-ranking');
            $this->fail('a bad amount was credited');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame(100, $this->balance($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    /** @dataProvider levelReasons */
    public function test_the_levels_reasons_are_credited(string $reason): void
    {
        $u = $this->user(100);

        FeatureCalls::call('wallet.credit_coins', null, $u, 10, $reason);

        $this->assertSame(110, $this->balance($u));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    public static function levelReasons(): array
    {
        return [['level_interval']];
    }

    public static function badAmounts(): array
    {
        return [[0], [-5], [1.5], [10.0], ['10'], [null], [true], [PHP_INT_MAX]];
    }

    /** @dataProvider badReasons */
    public function test_only_the_listed_reasons_are_accepted(mixed $reason): void
    {
        $u = $this->user(100);

        try {
            FeatureCalls::call('wallet.credit_coins', null, $u, 10, $reason);
            $this->fail('a reason outside the list was accepted');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame(100, $this->balance($u));
    }

    public static function badReasons(): array
    {
        return [['admin_charge'], ['admin_adjustment'], ['payment'], ['nonsense'], [''], [null], [3]];
    }

    public function test_a_missing_user_is_an_error_not_a_silent_no_op(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        FeatureCalls::call('wallet.credit_coins', null, 999999999, 10, 'gift-ranking');
    }

    public function test_the_same_key_pays_once(): void
    {
        $u = $this->user(100);

        FeatureCalls::call('wallet.credit_coins', null, $u, 40, 'gift-ranking', 'rank:2026-10:u' . $u->id);
        $second = FeatureCalls::call('wallet.credit_coins', null, $u, 40, 'gift-ranking', 'rank:2026-10:u' . $u->id);

        $this->assertSame(140, $this->balance($u));
        $this->assertEquals(140, $second, 'a replay answers the balance the first credit made');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    public function test_a_bad_key_is_refused(): void
    {
        $u = $this->user(100);

        $this->expectException(\InvalidArgumentException::class);
        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'gift-ranking', 'a key with spaces');
    }
}
