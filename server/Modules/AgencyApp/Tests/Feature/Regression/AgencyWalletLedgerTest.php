<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\AgencyApp\Entities\AgencyWalletLog;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Helpers\WalletHelper;

/**
 * AW - Agency wallet ledger (owner 2026-08-31: "صاحب الوكالة عنده محفظتين،
 * محفظة الوكالة ومحفظته الشخصية. ده مكان وده مكان تاني خالص").
 *
 * Target: Modules\AgencyApp\Services\AgencyWalletHelper, backed by the same locking /
 * idempotency / logging primitives as Modules\Wallet\Helpers\WalletHelper
 * (Modules\Wallet\Concerns\ManagesLedgerWallet), on the new agency_wallets / agency_wallet_logs
 * tables.
 *
 * Scope: this guard proves the standalone agency wallet primitives in
 * isolation. Agency::getSalaryAttribute() and every write path (ChargeRepoService,
 * PayEarningsAction, EarningsAction, WalletHelper::addAllBalancesByDiffs, the
 * SalaryTransaction agent-request flow) are now wired to these same
 * primitives (2026-08-31) — see AgencyWalletWiringTest for that wiring.
 */
class AgencyWalletLedgerTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['agency_wallets', 'agency_wallet_logs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB; run `php artisan migrate --force` first.");
            }
        }
    }

    // ---- fixtures -----------------------------------------------------

    private function hostAgency(array $overrides = []): int
    {
        return $this->insertAgency(array_merge(['type' => 1], $overrides));
    }

    private function shippingAgency(array $overrides = []): int
    {
        return $this->insertAgency(array_merge(['type' => 2], $overrides));
    }

    private function agencyWallet(int $agencyId): ?AgencyWallet
    {
        return AgencyWallet::where('agency_id', $agencyId)->first();
    }

    private function available(int $agencyId): float
    {
        return AgencyWalletHelper::available($this->agencyWallet($agencyId));
    }

    private function seedUserWallet(int $userId, float $balance): void
    {
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $userId],
            ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    /** Invoke WalletHelper's private addBalance, exactly as the existing wallet tests do. */
    private function creditUserWallet(int $userId, string $amount, string $type = 'user', ?string $opId = null): void
    {
        $m = new \ReflectionMethod(WalletHelper::class, 'addBalance');
        $m->setAccessible(true);
        $m->invoke(null, $userId, $amount, $type, null, $opId);
    }

    // ---- (1) atomic credit + before/after log --------------------------

    public function test_add_balance_credits_atomically_and_logs_before_after(): void
    {
        $agencyId = $this->hostAgency();

        AgencyWalletHelper::addBalance($agencyId, '40.00', 'agency_commission', null, 'aw-credit-1');
        AgencyWalletHelper::addBalance($agencyId, '10.50', 'agency_commission', null, 'aw-credit-2');

        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('50.50', number_format((float) $wallet->balance, 2, '.', ''));

        $logs = AgencyWalletLog::where('agency_id', $agencyId)->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame('0.00', number_format((float) $logs[0]->before_amount, 2, '.', ''));
        $this->assertSame('40.00', number_format((float) $logs[0]->after_amount, 2, '.', ''));
        $this->assertSame('40.00', number_format((float) $logs[1]->before_amount, 2, '.', ''));
        $this->assertSame('50.50', number_format((float) $logs[1]->after_amount, 2, '.', ''));
        $this->assertSame($wallet->id, $logs[0]->wallet_id);
        $this->assertSame('add', $logs[0]->operation);
    }

    // ---- (2) payout rejects insufficient available ---------------------

    public function test_adjust_paid_rejects_insufficient_available_and_changes_nothing(): void
    {
        $agencyId = $this->hostAgency();
        AgencyWalletHelper::addBalance($agencyId, '30.00', 'agency_commission');

        $this->expectException(NotInfMoneyException::class);
        try {
            AgencyWalletHelper::adjustPaid($agencyId, 30.01, 'payout_test');
        } finally {
            $wallet = $this->agencyWallet($agencyId);
            $this->assertSame('0.00', number_format((float) $wallet->cut_amount, 2, '.', ''), 'A refused payout must not move cut_amount.');
            $this->assertSame(30.00, $this->available($agencyId));
            $this->assertSame(0, AgencyWalletLog::where('agency_id', $agencyId)->where('operation', 'payout')->count());
        }
    }

    // ---- (3) race guard: N identical full-balance payouts, exactly one success ----

    public function test_repeated_full_balance_payouts_yield_exactly_one_success(): void
    {
        $agencyId = $this->hostAgency();
        $x = 30.00;
        $attempts = 5;
        AgencyWalletHelper::addBalance($agencyId, (string) $x, 'agency_commission');

        $successes = 0;
        for ($i = 0; $i < $attempts; $i++) {
            try {
                AgencyWalletHelper::adjustPaid($agencyId, $x, 'payout_race');
                $successes++;
            } catch (\Throwable $e) {
                // expected for every attempt after the first
            }
            $this->assertGreaterThanOrEqual(0.00, $this->available($agencyId),
                "available went negative on attempt {$i} — money was minted.");
        }

        $this->assertSame(1, $successes, "Exactly one of {$attempts} full-balance payouts may succeed.");
        $this->assertSame(0.00, $this->available($agencyId));
        $this->assertSame('30.00', number_format((float) $this->agencyWallet($agencyId)->cut_amount, 2, '.', ''));
        $this->assertSame(1, AgencyWalletLog::where('agency_id', $agencyId)->where('operation', 'payout')->count());
    }

    // ---- (4) idempotency ------------------------------------------------

    public function test_same_operation_id_credits_once(): void
    {
        $agencyId = $this->hostAgency();

        AgencyWalletHelper::addBalance($agencyId, '20.00', 'agency_commission', null, 'aw-op-A');
        AgencyWalletHelper::addBalance($agencyId, '20.00', 'agency_commission', null, 'aw-op-A'); // replay

        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('20.00', number_format((float) $wallet->balance, 2, '.', ''), 'A replayed op must not double-credit.');
        $this->assertSame(1, AgencyWalletLog::where('agency_id', $agencyId)->where('operation_key', 'aw-op-A')->count());
    }

    public function test_same_operation_id_different_type_is_a_distinct_credit(): void
    {
        $agencyId = $this->hostAgency();

        AgencyWalletHelper::addBalance($agencyId, '10.00', 'agency_commission', null, 'aw-op-B');
        AgencyWalletHelper::addBalance($agencyId, '7.00', 'admin_adjustment', null, 'aw-op-B');

        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('17.00', number_format((float) $wallet->balance, 2, '.', ''));
        $this->assertSame(2, AgencyWalletLog::where('agency_id', $agencyId)->where('operation_key', 'aw-op-B')->count(),
            'Same op id under two types must be two distinct credits (key is operation_key + type).');
    }

    // ---- (5) reserve / settleReservation ---------------------------------

    public function test_reserve_then_settle_approved_moves_hold_to_cut_amount(): void
    {
        $agencyId = $this->hostAgency();
        AgencyWalletHelper::addBalance($agencyId, '100.00', 'agency_commission');

        AgencyWalletHelper::reserve($agencyId, 40.00, 'withdraw_request');
        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('40.00', number_format((float) $wallet->pending_amount, 2, '.', ''));
        $this->assertSame(60.00, $this->available($agencyId), 'A hold lowers available.');

        AgencyWalletHelper::settleReservation($agencyId, 40.00, true, 'withdraw_approved');
        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('0.00', number_format((float) $wallet->pending_amount, 2, '.', ''));
        $this->assertSame('40.00', number_format((float) $wallet->cut_amount, 2, '.', ''), 'Approved settlement moves the hold to cut_amount permanently.');
        $this->assertSame(60.00, $this->available($agencyId));
    }

    public function test_reserve_then_settle_refused_releases_the_hold(): void
    {
        $agencyId = $this->hostAgency();
        AgencyWalletHelper::addBalance($agencyId, '100.00', 'agency_commission');

        AgencyWalletHelper::reserve($agencyId, 40.00, 'withdraw_request');
        AgencyWalletHelper::settleReservation($agencyId, 40.00, false, 'withdraw_refused');

        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('0.00', number_format((float) $wallet->pending_amount, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $wallet->cut_amount, 2, '.', ''), 'A refused settlement must not touch cut_amount.');
        $this->assertSame(100.00, $this->available($agencyId), 'A dropped hold is fully spendable again.');
    }

    public function test_reserve_rejects_amount_over_available(): void
    {
        $agencyId = $this->hostAgency();
        AgencyWalletHelper::addBalance($agencyId, '20.00', 'agency_commission');

        $this->expectException(NotInfMoneyException::class);
        AgencyWalletHelper::reserve($agencyId, 20.01, 'withdraw_request');
    }

    // ---- (6) isolation: agency wallet <-> owner's personal wallet ---------

    public function test_agency_wallet_credit_never_touches_owner_personal_wallet(): void
    {
        $owner = $this->makeUser();
        $this->seedUserWallet($owner->id, 50.00);
        $agencyId = $this->hostAgency(['app_owner_id' => $owner->id]);

        AgencyWalletHelper::addBalance($agencyId, '100.00', 'agency_commission');

        $userWallet = DB::table('users_wallets')->where('user_id', $owner->id)->first();
        $this->assertSame('50.00', (string) $userWallet->balance, "The owner's personal wallet must be untouched by an agency-wallet credit.");
        $this->assertSame(
            0,
            DB::table('wallet_logs')->where('user_id', $owner->id)->count(),
            'An agency-wallet credit must write no row to wallet_logs.'
        );
    }

    public function test_owner_personal_wallet_credit_never_touches_agency_wallet(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->hostAgency(['app_owner_id' => $owner->id]);
        AgencyWalletHelper::addBalance($agencyId, '100.00', 'agency_commission');

        $this->creditUserWallet($owner->id, '75.00', 'user');

        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('100.00', number_format((float) $wallet->balance, 2, '.', ''), 'The agency wallet must be untouched by a credit to the owner\'s personal wallet.');
        $this->assertSame(1, AgencyWalletLog::where('agency_id', $agencyId)->count(), 'No extra agency_wallet_logs row from a personal-wallet credit.');
    }

    // ---- (7) a shipping agency (type=2) may never get a dollar wallet -----

    public function test_shipping_agency_is_rejected_for_every_entry_point(): void
    {
        $agencyId = $this->shippingAgency();

        foreach ([
            fn () => AgencyWalletHelper::addBalance($agencyId, '10.00', 'agency_commission'),
            fn () => AgencyWalletHelper::adjustPaid($agencyId, 5.00, 'payout'),
            fn () => AgencyWalletHelper::reserve($agencyId, 5.00, 'withdraw_request'),
            fn () => AgencyWalletHelper::settleReservation($agencyId, 5.00, true, 'withdraw_approved'),
        ] as $call) {
            try {
                $call();
                $this->fail('A shipping agency (type=2) must never be granted a dollar wallet.');
            } catch (\RuntimeException $e) {
                // expected
            }
        }

        $this->assertNull($this->agencyWallet($agencyId), 'No agency_wallets row may be created for a shipping agency.');
        $this->assertSame(0, AgencyWalletLog::where('agency_id', $agencyId)->count());
    }
}
