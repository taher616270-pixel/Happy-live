<?php

namespace Modules\AgencyApp\Tests\Feature\Phase4Money;

use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\Bd\Services\BdEarningsLedger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Helpers\WalletHelper;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Support\EarningNames;
use Modules\AgencyApp\Tests\Support\SeedsEarningsWorld;

/**
 * Phase 4 money pin 2 of 4 - PAYOUT, TRANSFER and WITHDRAWAL. Same rule as EarningsEngineMoneyPinTest: written with the OLD names, run
 * unchanged before and after the rename, every number a hand-computed literal.
 *
 * Model of the wallets (ManagesLedgerWallet): available = balance - cut_amount - pending_amount.
 *   payout   -> cut_amount += x            (refused when available < x; a negative x gives it back, never below 0)
 *   reserve  -> pending_amount += x        (a withdrawal waiting for approval)
 *   settle   -> pending_amount -= x; approved: cut_amount += x   (refused: the hold is dropped)
 * A BD has no wallet row: his money is the SUM over his monthly earnings rows, distributed in ascending-id order (BdEarningsLedger).
 */
class PayoutTransferWithdrawalMoneyPinTest extends AgencyRegressionTestCase
{
    use SeedsEarningsWorld;

    private function wallet(string $table, string $keyColumn, int $id, float $balance, float $cut = 0, float $pending = 0): void
    {
        DB::table($table)->updateOrInsert(
            [$keyColumn => $id],
            ['balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => $pending, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    /** "balance/cut/pending" of a wallet row, 2 decimals, so one assertion reads the whole state. */
    private function state(string $table, string $keyColumn, int $id): string
    {
        $w = DB::table($table)->where($keyColumn, $id)->first();

        return sprintf('%.2f/%.2f/%.2f', $w->balance, $w->cut_amount, $w->pending_amount);
    }

    // ---------------------------------------------------------------- payout (user wallet)

    public function test_a_payout_raises_cut_and_writes_one_ledger_line(): void
    {
        $user = $this->makeUser();
        $this->wallet('users_wallets', 'user_id', $user->id, 100);

        WalletHelper::adjustPaid($user->id, 30, 'qa-payout', 7);

        $this->assertSame('100.00/30.00/0.00', $this->state('users_wallets', 'user_id', $user->id));
        $log = DB::table('wallet_logs')->where('user_id', $user->id)->first();
        $this->assertSame('-30.00', (string) $log->amount);
        $this->assertSame('payout', $log->operation);
        $this->assertSame('100.00', (string) $log->before_amount);
        $this->assertSame('70.00', (string) $log->after_amount);
    }

    public function test_a_payout_beyond_the_available_is_refused_and_moves_nothing(): void
    {
        $user = $this->makeUser();
        $this->wallet('users_wallets', 'user_id', $user->id, 100, 30, 50);   // available 20

        try {
            WalletHelper::adjustPaid($user->id, 25, 'qa-over');
            $this->fail('a payout of 25 against 20 available must be refused');
        } catch (NotInfMoneyException $e) {
            $this->assertTrue(true);
        }

        $this->assertSame('100.00/30.00/50.00', $this->state('users_wallets', 'user_id', $user->id));
        $this->assertSame(0, DB::table('wallet_logs')->where('user_id', $user->id)->count());
    }

    public function test_giving_a_payout_back_never_takes_cut_below_zero(): void
    {
        $user = $this->makeUser();
        $this->wallet('users_wallets', 'user_id', $user->id, 100, 20, 0);

        WalletHelper::adjustPaid($user->id, -5, 'qa-back');
        $this->assertSame('100.00/15.00/0.00', $this->state('users_wallets', 'user_id', $user->id));

        WalletHelper::adjustPaid($user->id, -100, 'qa-back-all');
        $this->assertSame('100.00/0.00/0.00', $this->state('users_wallets', 'user_id', $user->id), 'clamped at what had been paid');
    }

    // ---------------------------------------------------------------- withdrawal (reserve / settle)

    public function test_a_withdrawal_hold_then_approval_turns_pending_into_cut(): void
    {
        $user = $this->makeUser();
        $this->wallet('users_wallets', 'user_id', $user->id, 100);

        WalletHelper::reserve($user->id, 40, 'qa-hold', 9);
        $this->assertSame('100.00/0.00/40.00', $this->state('users_wallets', 'user_id', $user->id));

        WalletHelper::settleReservation($user->id, 40, true, 'qa-approve', 9);
        $this->assertSame('100.00/40.00/0.00', $this->state('users_wallets', 'user_id', $user->id));
        $this->assertSame(['withdrawal_pending', 'payout'], DB::table('wallet_logs')->where('user_id', $user->id)->orderBy('id')->pluck('operation')->all());
    }

    public function test_a_refused_withdrawal_gives_the_money_back_and_an_over_settle_is_clamped_to_the_hold(): void
    {
        $user = $this->makeUser();
        $this->wallet('users_wallets', 'user_id', $user->id, 100);

        WalletHelper::reserve($user->id, 40, 'qa-hold');
        WalletHelper::settleReservation($user->id, 90, false, 'qa-refuse');   // asks for 90, only 40 is held

        $this->assertSame('100.00/0.00/0.00', $this->state('users_wallets', 'user_id', $user->id));
    }

    public function test_a_hold_beyond_the_available_is_refused(): void
    {
        $user = $this->makeUser();
        $this->wallet('users_wallets', 'user_id', $user->id, 100, 0, 70);   // available 30

        $this->expectException(NotInfMoneyException::class);
        try {
            WalletHelper::reserve($user->id, 31, 'qa-too-much');
        } finally {
            $this->assertSame('100.00/0.00/70.00', $this->state('users_wallets', 'user_id', $user->id));
        }
    }

    // ---------------------------------------------------------------- the agency's own wallet

    public function test_the_agency_wallet_follows_the_same_arithmetic(): void
    {
        $agencyId = $this->insertAgency();
        $this->wallet('agency_wallets', 'agency_id', $agencyId, 200);

        AgencyWalletHelper::reserve($agencyId, 50, 'qa-hold');
        AgencyWalletHelper::settleReservation($agencyId, 50, true, 'qa-approve');
        AgencyWalletHelper::adjustPaid($agencyId, 25, 'qa-payout');

        $this->assertSame('200.00/75.00/0.00', $this->state('agency_wallets', 'agency_id', $agencyId));
    }

    // ---------------------------------------------------------------- the BD's money: SUM over his monthly earnings rows

    private function bdRows(int $bdId): array
    {
        $table = EarningNames::table('bd_salaries'); // legacy-alias
        $earning = EarningNames::col('bd_salaries', 'salary'); // legacy-alias
        $first = DB::table($table)->insertGetId([
            'bd_id' => $bdId, $earning => 100, 'cut_amount' => 30, 'pending_amount' => 10, 'month' => 8, 'year' => 2026, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $second = DB::table($table)->insertGetId([
            'bd_id' => $bdId, $earning => 50, 'cut_amount' => 0, 'pending_amount' => 0, 'month' => 9, 'year' => 2026, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$first, $second];
    }

    /** "cut/pending" of the two rows, e.g. "30.0000/10.0000 | 0.0000/0.0000" */
    private function bdState(array $ids): string
    {
        $table = EarningNames::table('bd_salaries'); // legacy-alias

        return implode(' | ', array_map(function ($id) use ($table) {
            $row = DB::table($table)->where('id', $id)->first();

            return $row->cut_amount . '/' . $row->pending_amount;
        }, $ids));
    }

    public function test_a_bd_available_is_the_sum_over_his_rows_of_earning_minus_cut_minus_pending(): void
    {
        $this->bdRows(971001);

        $this->assertSame('110.0000', BdEarningsLedger::available(971001), '(100-30-10) + (50-0-0)');
    }

    public function test_a_bd_hold_fills_the_oldest_row_first_then_the_next(): void
    {
        [$a, $b] = $this->bdRows(971002);

        BdEarningsLedger::reserve(971002, 70);

        $this->assertSame('30.0000/70.0000 | 0.0000/10.0000', $this->bdState([$a, $b]), 'row 1 had 60 spendable, the other 10 lands on row 2');
        $this->assertSame('40.0000', BdEarningsLedger::available(971002));
    }

    public function test_a_bd_hold_beyond_the_available_is_refused_and_moves_nothing(): void
    {
        [$a, $b] = $this->bdRows(971003);

        try {
            BdEarningsLedger::reserve(971003, 111);
            $this->fail('111 against 110 available must be refused');
        } catch (NotInfMoneyException $e) {
            $this->assertTrue(true);
        }

        $this->assertSame('30.0000/10.0000 | 0.0000/0.0000', $this->bdState([$a, $b]));
    }

    public function test_a_bd_approval_turns_pending_into_cut_oldest_first_and_a_refusal_only_drops_the_hold(): void
    {
        [$a, $b] = $this->bdRows(971004);
        BdEarningsLedger::reserve(971004, 70);                       // 30/70 | 0/10

        BdEarningsLedger::settle(971004, 75, true);                  // 80 held: 75 settles, row 1 first (70), then 5 of row 2
        $this->assertSame('100.0000/0.0000 | 5.0000/5.0000', $this->bdState([$a, $b]));

        BdEarningsLedger::settle(971004, 5, false);                  // the last 5 are refused: pending drops, cut stays
        $this->assertSame('100.0000/0.0000 | 5.0000/0.0000', $this->bdState([$a, $b]));
    }

    public function test_a_bd_commission_from_the_engine_lands_in_the_bd_rows_and_follows_a_raise_by_the_difference(): void
    {
        Cache::put('host_agency', true);
        $this->seedEarningsSettings();
        // a real BD: the BD's line is written for a BD that is there (bd 1.2.107, 630a304d87: an id with no admin_users row is one that is
        // gone, his line is the app's profit, never written as his); the fixture's bare id 971005 got no line from then on
        $bdId = (int) DB::table('admin_users')->insertGetId([
            'password' => bcrypt('x'), 'name' => 'QA pin BD', 'type' => 'bd', 'app_id' => null, 'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $agencyId = $this->insertAgency(['bd_id' => $bdId]);
        $this->makeEarningLadder();
        $host = $this->seedEarningHost($agencyId, 500000);

        $lineTable = EarningNames::table('bd_agency_host_sallaries'); // legacy-alias
        $lines = fn () => DB::table($lineTable)->where('bd_id', $bdId)->orderBy('id')->get()
            ->map(fn ($l) => $l->amount . '/' . EarningNames::get($l, 'bd_agency_host_sallaries', 'salary'))->all(); // legacy-alias

        $this->runEarningEngine($host);
        $this->assertSame(['9.7500/9.7500'], $lines(), 'the first pass: 9.75 earned, running total 9.75');
        $this->assertSame('9.7500', BdEarningsLedger::available($bdId));

        // CHARACTERIZED, not endorsed: the unchanged second pass also writes a line, of amount 0 (the dedup compares the amount with the
        // new-minus-old difference, which is 0, and the last line holds 9.75). Money does not move: the running total stays 9.75.
        $this->runEarningEngine($host);
        $this->assertSame(['9.7500/9.7500', '0.0000/9.7500'], $lines());
        $this->assertSame('9.7500', BdEarningsLedger::available($bdId));

        $this->setHostDiamonds($host, 900000);
        $this->runEarningEngine($host);
        $this->assertSame(['9.7500/9.7500', '0.0000/9.7500', '7.8000/17.5500'], $lines(), '17.55 - 9.75 = 7.80 more, running total 17.55');
        $this->assertSame('17.5500', BdEarningsLedger::available($bdId), 'the BD month row holds the sum of the amounts');
    }

    // ---------------------------------------------------------------- transfer and withdraw through the API (the gates read the renamed user flag)

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget($key);
    }

    private function openTheDoors(): void
    {
        $this->setting('stop_charge', '0');
        $this->setting('withdraw_from_day', '1');
        $this->setting('withdraw_to_day', '31');
        $this->setting('limit_daily_withdrawal', '1000');
    }

    private function asUser($user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_a_transfer_between_two_users_moves_exactly_the_amount(): void
    {
        $this->openTheDoors();
        $flag = EarningNames::col('users', 'transfer_salary'); // legacy-alias
        $from = $this->makeUser([$flag => 0]);
        $to = $this->makeUser([$flag => 0]);
        $this->wallet('users_wallets', 'user_id', $from->id, 5000);
        $this->wallet('users_wallets', 'user_id', $to->id, 0);

        $this->asUser($from)->postJson('/api/wallets/transfer', ['user_id' => $to->id, 'amount' => 1000])->assertStatus(200);

        // the sender is DEBITED through cut_amount (the balance column stays), the receiver is credited through balance
        $this->assertSame('5000.00/1000.00/0.00', $this->state('users_wallets', 'user_id', $from->id));
        $this->assertSame('1000.00/0.00/0.00', $this->state('users_wallets', 'user_id', $to->id));
    }

    public function test_a_transfer_from_or_to_an_account_with_transfers_switched_off_moves_nothing(): void
    {
        $this->openTheDoors();
        $flag = EarningNames::col('users', 'transfer_salary'); // legacy-alias
        $frozen = $this->makeUser([$flag => 1]);
        $open = $this->makeUser([$flag => 0]);
        $this->wallet('users_wallets', 'user_id', $frozen->id, 5000);
        $this->wallet('users_wallets', 'user_id', $open->id, 5000);

        $this->asUser($frozen)->postJson('/api/wallets/transfer', ['user_id' => $open->id, 'amount' => 1000])->assertStatus(404);
        $this->asUser($open)->postJson('/api/wallets/transfer', ['user_id' => $frozen->id, 'amount' => 1000])->assertStatus(404);

        $this->assertSame('5000.00/0.00/0.00', $this->state('users_wallets', 'user_id', $frozen->id));
        $this->assertSame('5000.00/0.00/0.00', $this->state('users_wallets', 'user_id', $open->id));
    }

    public function test_a_withdrawal_request_holds_exactly_the_amount_as_pending(): void
    {
        $this->openTheDoors();
        $type = DB::table('payment_withdraw_types')->insertGetId([
            'name' => 'QA-METHOD', 'name_en' => 'QA-METHOD', 'min_value' => 1, 'exchange_rate' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = $this->makeUser();
        $this->wallet('users_wallets', 'user_id', $user->id, 5000);

        \Modules\Wallet\Helpers\WalletHelper::createWithdrawal($user->id, 1000, $type, []);

        $this->assertSame('5000.00/0.00/1000.00', $this->state('users_wallets', 'user_id', $user->id));
        $this->assertSame(1, DB::table('user_withdrawals')->where('user_id', $user->id)->where('status', 'pending')->count());
        $this->assertSame('1000.00', (string) DB::table('user_withdrawals')->where('user_id', $user->id)->value('amount'));
    }
}
