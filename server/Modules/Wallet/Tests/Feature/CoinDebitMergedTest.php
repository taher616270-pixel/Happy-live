<?php

namespace Modules\Wallet\Tests\Feature;

use App\Exceptions\NotInfMoneyException;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * chargeMerged: the debit of a merged ledger type (coin_game). The coins and the one coin ledger line leave together; no key; a balance that does
 * not cover it throws and writes nothing; a type that is not merged is refused (charge() with a key is its door).
 */
class CoinDebitMergedTest extends TestCase
{
    use DatabaseTransactions;

    private function user(?int $coins): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'cdm', 'uid' => 'CDM' . random_int(100000, 999999), 'coin_balance' => $coins, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function lines(User $u): array
    {
        return DB::table('f_wallet__coin_ledger')->where('user_id', $u->id)->get(['amount', 'balance_after', 'legacy_type'])->all();
    }

    public function test_it_takes_the_coins_and_writes_one_ledger_line(): void
    {
        $u = $this->user(1000);

        $this->assertSame(700, CoinDebit::chargeMerged($u, 300, UserCoinLogType::COIN_GAME));

        $this->assertSame(700, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
        $lines = $this->lines($u);
        $this->assertCount(1, $lines);
        $this->assertSame(-300, (int) $lines[0]->amount);
        $this->assertSame(700, (int) $lines[0]->balance_after);
        $this->assertSame('coin_game', $lines[0]->legacy_type);
    }

    public function test_a_balance_that_does_not_cover_it_throws_and_changes_nothing(): void
    {
        $u = $this->user(299);

        try {
            CoinDebit::chargeMerged($u, 300, UserCoinLogType::COIN_GAME);
            $this->fail('expected NotInfMoneyException');
        } catch (NotInfMoneyException) {
        }

        $this->assertSame(299, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
        $this->assertSame([], $this->lines($u));
    }

    public function test_the_exact_balance_is_covered_and_a_null_balance_is_not(): void
    {
        $this->assertSame(0, CoinDebit::chargeMerged($this->user(50), 50, UserCoinLogType::COIN_GAME));

        $this->expectException(NotInfMoneyException::class);
        CoinDebit::chargeMerged($this->user(null), 1, UserCoinLogType::COIN_GAME);
    }

    public function test_a_type_that_is_not_merged_and_a_non_positive_amount_are_refused(): void
    {
        $u = $this->user(100);
        foreach ([[10, UserCoinLogType::LUCK_BOX], [0, UserCoinLogType::COIN_GAME]] as [$amount, $type]) {
            try {
                CoinDebit::chargeMerged($u, $amount, $type);
                $this->fail('expected InvalidArgumentException');
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame(100, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
        $this->assertSame([], $this->lines($u));
    }
}
