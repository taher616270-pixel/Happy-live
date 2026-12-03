<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\DollarReconciliation;
use Modules\Wallet\Services\Ledger\UsdToCoinLedger;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * The coins of a charge paid from dollars: `wallet.credit_coins` with the reason `usd-charge` writes the user's line as `app_charge` exactly as the direct credit did,
 * and the ledger's line as `mint_dollar` against `mint:dollar`; it is accepted only for the coins of a conversion the ledger holds, under that conversion's key.
 */
class UsdChargeCreditTest extends TestCase
{
    use DatabaseTransactions;

    private function user(int $coins = 100): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'uc-' . uniqid(), 'uid' => 'UC' . random_int(1000000, 9999999), 'type_user' => 0, 'coin_balance' => $coins, ...NewGiftFlag::zero(), 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    /** the conversion of 1 dollar into 9000 coins for `$receiver`, paid by a user with a dollar wallet; returns the key of its coins */
    private function conversion(string $ref, ?User $receiver): string
    {
        $payer = $this->user(0);
        DB::table('users_wallets')->insert(['user_id' => $payer->id, 'balance' => 50, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        UsdToCoinLedger::record('user', (int) $payer->id, '1', 9000, '10000', 9000, 'user', 'charge', $ref, null, $receiver === null ? null : (int) $receiver->id);

        return 'usd_to_coin:user:charge:' . $ref . ':coin';
    }

    /** @return array<string,mixed> */
    private function lines(User $u): array
    {
        $log = DB::table('user_coin_logs')->where('user_id', $u->id)->first();
        $legs = DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->where('unit', 'coin')->get();
        $opposite = $legs->isEmpty() ? null : DB::table(CoinLedger::TABLE)->where('txn_id', $legs[0]->txn_id)->where('leg_no', 2)->first();

        return [
            'log' => $log === null ? null : [$log->type, $log->sub_type, $log->item_name, (int) $log->amount],
            'legs' => $legs->count(),
            'class' => $legs->isEmpty() ? null : $legs[0]->class,
            'opposite' => $opposite === null ? null : [$opposite->account_kind, $opposite->account_ref, (int) $opposite->amount],
        ];
    }

    public function test_the_user_sees_the_same_app_charge_line_as_the_direct_credit_and_the_ledger_mints_dollar_coins(): void
    {
        $viaCall = $this->user(100);
        $key = $this->conversion('c1', $viaCall);
        $direct = $this->user(100);

        $after = FeatureCalls::call('wallet.credit_coins', null, $viaCall, 9000, 'usd-charge', $key);
        CoinCredit::credit($direct, 9000, UserCoinLogType::APP_CHARGE);

        $this->assertEquals(9100, $after);
        $mine = $this->lines($viaCall);
        $this->assertSame($this->lines($direct)['log'], $mine['log'], 'the coin log the host sees is the one the direct credit wrote');
        $this->assertSame('app_charge', $mine['log'][0]);
        $this->assertSame(['mint_dollar', 1, ['mint', 'dollar', -9000]], [$mine['class'], $mine['legs'], $mine['opposite']]);
        $this->assertSame('transfer', $this->lines($direct)['class'], 'a plain app_charge credit stays what it was');
        $this->assertSame(9100, (int) DB::table('users')->where('id', $viaCall->id)->value('coin_balance'));
    }

    public function test_the_coins_arrive_under_the_key_the_reconciliation_looks_for_and_the_conversion_is_tied(): void
    {
        $u = $this->user();
        $key = $this->conversion('c2', $u);

        $untied = fn (): array => array_column(DollarReconciliation::report()['usd_to_coin_untied'], 'ref');
        $this->assertContains('usd_to_coin:user:charge:c2', $untied(), 'before its coins arrive the conversion is listed as untied');

        FeatureCalls::call('wallet.credit_coins', null, $u, 9000, 'usd-charge', $key);

        $line = DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->where('unit', 'coin')->first();
        $this->assertSame($key, $line->idempotency_key);
        $this->assertNotContains('usd_to_coin:user:charge:c2', $untied(), 'once they arrive under the key it is tied');
    }

    public function test_a_retry_of_the_same_key_credits_once(): void
    {
        $u = $this->user(0);
        $key = $this->conversion('c3', $u);

        FeatureCalls::call('wallet.credit_coins', null, $u, 9000, 'usd-charge', $key);
        FeatureCalls::call('wallet.credit_coins', null, $u, 9000, 'usd-charge', $key);

        $this->assertSame(9000, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
        $this->assertSame(1, $this->lines($u)['legs']);
    }

    public function test_the_same_key_never_pays_another_user_and_a_conversion_that_named_nobody_pays_nobody(): void
    {
        $receiver = $this->user(100);
        $other = $this->user(100);
        $key = $this->conversion('c5', $receiver);
        $unnamed = $this->conversion('c6', null);

        foreach ([[$other, $key], [$receiver, $unnamed], [$other, $unnamed]] as [$user, $k]) {
            try {
                FeatureCalls::call('wallet.credit_coins', null, $user, 9000, 'usd-charge', $k);
                $this->fail('coins were given to a user the conversion does not name');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(100, (int) DB::table('users')->where('id', $other->id)->value('coin_balance'));
        $this->assertSame(100, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->whereIn('user_id', [$receiver->id, $other->id])->where('unit', 'coin')->count());

        FeatureCalls::call('wallet.credit_coins', null, $receiver, 9000, 'usd-charge', $key);
        $this->assertSame(9100, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'), 'the named receiver is paid');
    }

    public function test_a_reference_with_a_colon_is_refused_so_it_cannot_collide_with_the_key_of_the_coins_of_another_conversion(): void
    {
        config(['wallet.ledger_mode' => 'strict']);
        $payer = $this->user(0);
        DB::table('users_wallets')->insert(['user_id' => $payer->id, 'balance' => 50, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $before = DB::table(CoinLedger::TABLE)->count();

        foreach (['c1:coin', 'a:b', ':'] as $ref) {
            try {
                UsdToCoinLedger::record('user', (int) $payer->id, '1', 9000, '10000', 9000, 'user', 'charge', $ref, null, (int) $payer->id);
                $this->fail("the reference '{$ref}' was taken");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count(), 'nothing written');
        $this->assertNotNull(UsdToCoinLedger::record('user', (int) $payer->id, '1', 9000, '10000', 9000, 'user', 'charge', 'c1.coin-2_x', null, (int) $payer->id), 'dots, dashes and underscores stay fine');
    }

    public function test_the_same_reference_for_another_receiver_is_another_conversion_and_a_refusal(): void
    {
        config(['wallet.ledger_mode' => 'strict']);
        $a = $this->user();
        $b = $this->user();
        $payer = $this->user(0);
        DB::table('users_wallets')->insert(['user_id' => $payer->id, 'balance' => 50, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        UsdToCoinLedger::record('user', (int) $payer->id, '1', 9000, '10000', 9000, 'user', 'charge', 'c7', null, (int) $a->id);

        $this->assertNotNull(UsdToCoinLedger::record('user', (int) $payer->id, '1', 9000, '10000', 9000, 'user', 'charge', 'c7', null, (int) $a->id), 'the same operation again answers the first');
        $this->expectException(\Modules\Wallet\Services\Ledger\IdempotencyKeyConflict::class);
        UsdToCoinLedger::record('user', (int) $payer->id, '1', 9000, '10000', 9000, 'user', 'charge', 'c7', null, (int) $b->id);
    }

    /** @dataProvider refusals */
    public function test_no_conversion_no_coins(string $case): void
    {
        $u = $this->user(100);
        $this->conversion('c4', $u);
        $amount = 9000;
        $key = match ($case) {
            'no conversion under the key' => 'usd_to_coin:user:charge:nobody:coin',
            'other coins than the conversion says' => ($amount = 9001) ? 'usd_to_coin:user:charge:c4:coin' : '',
            'no key' => '',
            'a key that is not a conversion key' => 'charge:c4',
            'not the coin key of the conversion' => 'usd_to_coin:user:charge:c4',
        };

        try {
            FeatureCalls::call('wallet.credit_coins', null, $u, $amount, 'usd-charge', $key === '' ? null : $key);
            $this->fail("coins were given: {$case}");
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(100, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->count());
    }

    public static function refusals(): array
    {
        return [['no conversion under the key'], ['other coins than the conversion says'], ['no key'], ['a key that is not a conversion key'], ['not the coin key of the conversion']];
    }
}
