<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/** An admin's deduction goes on the ledger line with who took the coins and why; a call without them writes the line as before. */
class CoinDebitActorTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'cd-' . uniqid(), 'uid' => 'CD' . random_int(1000000, 9999999), 'type_user' => 0, 'coin_balance' => 100, ...NewGiftFlag::zero(), 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function legs(User $u): array
    {
        $line = DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->orderByDesc('id')->first();

        return DB::table(CoinLedger::TABLE)->where('txn_id', $line->txn_id)->orderBy('leg_no')->get()->all();
    }

    public function test_the_admin_and_the_reason_are_on_both_legs_of_the_deduction(): void
    {
        $u = $this->user();
        $admin = (int) DB::table('admin_users')->insertGetId(['email' => 'cd-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);

        DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'cd-actor-1', null, $admin, 'fraud refund'));

        $legs = $this->legs($u);
        $this->assertCount(2, $legs);
        $this->assertSame([$admin, $admin], array_map(fn ($l) => (int) $l->actor_admin_id, $legs));
        $this->assertSame(['fraud refund', 'fraud refund'], array_map(fn ($l) => $l->reason, $legs));
        $this->assertSame(70, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
    }

    public function test_the_old_call_without_them_writes_no_admin_and_the_reason_it_always_had(): void
    {
        $u = $this->user();
        $other = $this->user();
        DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'cd-actor-2'));
        DB::transaction(fn () => CoinDebit::charge($other, 30, UserCoinLogType::FAMILY, 'cd-actor-3', null, 7, 'x'));

        $legs = $this->legs($u);
        $this->assertSame([null, null], array_map(fn ($l) => $l->actor_admin_id, $legs));
        $this->assertNotContains('x', array_map(fn ($l) => $l->reason, $legs));
        $this->assertSame(70, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
    }

    public function test_the_debit_writes_a_negative_line_in_the_coin_log_and_a_negative_user_leg_balanced_by_a_positive_one(): void
    {
        $u = $this->user();
        DB::transaction(fn () => CoinDebit::charge($u, 30, UserCoinLogType::FAMILY, 'cd-sign-1'));

        $log = DB::table('user_coin_logs')->where('user_id', $u->id)->where('idempotency_key', 'cd-sign-1')->first();
        $this->assertSame(-30.0, (float) $log->amount, 'the coin log line of a debit is negative');
        $this->assertSame(100.0, (float) $log->amount_before);
        $legs = $this->legs($u);
        $this->assertSame([-30, 30], array_map(fn ($l) => (int) $l->amount, $legs), 'the user leg is negative, the other leg is the same amount with the opposite sign');
        $this->assertSame(0, array_sum(array_map(fn ($l) => (int) $l->amount, $legs)));
    }
}
