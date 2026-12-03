<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * `wallet.coin_balance`, `wallet.charge_coins`, `wallet.insufficient_response`: the store and the inventory sell through them.
 * A short balance answers null and writes nothing; a repeated key takes nothing twice; the debit leaves with the caller's transaction.
 */
class ChargeCoinsCallTest extends TestCase
{
    use DatabaseTransactions;

    private function user(int $coins): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'chg-' . uniqid(), 'uid' => 'CHG' . random_int(100000, 999999), 'coin_balance' => $coins, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    public function test_the_wallet_answers_the_three_calls(): void
    {
        foreach (['wallet.coin_balance', 'wallet.charge_coins', 'wallet.insufficient_response'] as $name) {
            $this->assertSame('wallet', FeatureCalls::registered()[$name] ?? null, $name);
        }
    }

    public function test_the_balance_is_the_row_value(): void
    {
        $this->assertSame(120, FeatureCalls::call('wallet.coin_balance', null, $this->user(120)));
    }

    public function test_a_charge_takes_the_coins_and_writes_a_readable_line(): void
    {
        $u = $this->user(100);

        $r = FeatureCalls::call('wallet.charge_coins', null, $u, 30, 'packs', 'store:t1:' . $u->id, 'Frame X');

        $this->assertSame(70, $r['balance']);
        $this->assertFalse($r['replayed']);
        $this->assertSame(70, $this->balance($u));
        $line = DB::table('user_coin_logs')->where('id', $r['ledger_id'])->first();
        $this->assertEquals(-30, $line->amount);
        $this->assertEquals(100, $line->amount_before);
        $this->assertSame('Frame X', $line->item_name);
        $this->assertSame('packs', $line->type);
    }

    public function test_a_short_balance_answers_null_and_writes_nothing(): void
    {
        $u = $this->user(10);

        $this->assertNull(FeatureCalls::call('wallet.charge_coins', 'x', $u, 11, 'packs', 'store:t2:' . $u->id));
        $this->assertSame(10, $this->balance($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    public function test_the_same_key_takes_the_coins_once(): void
    {
        $u = $this->user(100);

        $a = FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'packs', 'store:t3:' . $u->id);
        $b = FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'packs', 'store:t3:' . $u->id);

        $this->assertTrue($b['replayed']);
        $this->assertSame($a['ledger_id'], $b['ledger_id']);
        $this->assertSame(60, $this->balance($u));
    }

    public function test_a_replay_answers_the_balance_now_not_the_one_after_the_first_debit(): void
    {
        $u = $this->user(100);
        $key = 'store:replay-now:' . $u->id;
        FeatureCalls::call('wallet.charge_coins', null, $u, 30, 'packs', $key);
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 120]);

        $again = FeatureCalls::call('wallet.charge_coins', null, $u, 30, 'packs', $key);

        $this->assertTrue($again['replayed']);
        $this->assertSame(120, $again['balance']);
        $this->assertSame(120, $this->balance($u));
    }

    public function test_an_item_name_longer_than_the_column_is_cut_not_a_database_error_after_the_claim(): void
    {
        $u = $this->user(100);
        $name = str_repeat('é', 300);

        $r = FeatureCalls::call('wallet.charge_coins', null, $u, 30, 'packs', 'store:long:' . $u->id, $name);

        $this->assertSame(70, $r['balance']);
        $this->assertSame(mb_substr($name, 0, 255), DB::table('user_coin_logs')->where('id', $r['ledger_id'])->value('item_name'));
    }

    public function test_a_deleted_user_is_not_charged_and_leaves_no_ledger_line(): void
    {
        $u = $this->user(100);
        DB::table('users')->where('id', $u->id)->update(['deleted_at' => now()]);

        $this->assertNull(FeatureCalls::call('wallet.charge_coins', null, $u, 30, 'packs', 'store:gone:' . $u->id));
        $this->assertSame(100, $this->balance($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    public function test_a_special_id_purchase_is_a_reason_with_its_own_ledger_type_and_title(): void
    {
        $u = $this->user(100);

        $r = FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'special_id_purchase', 'sid:' . $u->id, '777');

        $this->assertSame(60, $r['balance']);
        $line = DB::table('user_coin_logs')->where('id', $r['ledger_id'])->first();
        $this->assertSame('special_id_purchase', $line->type);
        $this->assertSame('777', $line->item_name);
        $this->assertNotSame('coin_log_type_special_id_purchase', __('coin_log_type_special_id_purchase'));
    }

    public function test_a_vip_purchase_takes_the_coins_once_and_writes_a_vip_line(): void
    {
        $u = $this->user(100);
        $key = 'vip:' . $u->id;

        $a = FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'vip', $key, 'VIP 2');
        $b = FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'vip', $key, 'VIP 2');

        $this->assertSame(60, $a['balance']);
        $this->assertTrue($b['replayed']);
        $this->assertSame(60, $this->balance($u));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
        $line = DB::table('user_coin_logs')->where('id', $a['ledger_id'])->first();
        $this->assertSame(\Modules\Wallet\Enum\UserCoinLogType::VIP->value, $line->type);
        $this->assertEquals(-40, $line->amount);
    }

    public function test_a_vip_purchase_with_a_short_balance_is_refused_without_a_charge(): void
    {
        $u = $this->user(10);

        $this->assertNull(FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'vip', 'vip:short:' . $u->id));
        $this->assertSame(10, $this->balance($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    public function test_the_balance_never_goes_below_zero_after_a_run_of_charges(): void
    {
        $u = $this->user(25);
        $paid = 0;
        for ($i = 0; $i < 5; $i++) {
            $paid += FeatureCalls::call('wallet.charge_coins', null, $u, 10, 'packs', "store:t4:{$i}:" . $u->id) === null ? 0 : 1;
        }

        $this->assertSame(2, $paid);
        $this->assertSame(5, $this->balance($u));
    }

    public function test_a_bad_amount_reason_or_key_is_refused(): void
    {
        $u = $this->user(100);
        foreach ([[0, 'packs', 'k1'], ['5', 'packs', 'k2'], [5, 'admin_adjustment', 'k3'], [5, 'packs', '']] as [$amount, $reason, $key]) {
            try {
                FeatureCalls::call('wallet.charge_coins', null, $u, $amount, $reason, $key);
                $this->fail("accepted {$amount}/{$reason}/{$key}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(100, $this->balance($u));
    }

    public function test_the_charge_leaves_with_the_callers_transaction(): void
    {
        $u = $this->user(100);

        try {
            DB::transaction(function () use ($u) {
                FeatureCalls::call('wallet.charge_coins', null, $u, 60, 'packs', 'store:t5:' . $u->id);
                throw new \RuntimeException('goods could not be created');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(100, $this->balance($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    public function test_the_insufficient_answer_is_the_407_with_the_numbers(): void
    {
        $r = FeatureCalls::call('wallet.insufficient_response', null, 500, 120);

        $this->assertSame(407, $r->getStatusCode());
        $this->assertSame(500, $r->getData(true)['required']);
        $this->assertSame(120, $r->getData(true)['available']);
    }
}
