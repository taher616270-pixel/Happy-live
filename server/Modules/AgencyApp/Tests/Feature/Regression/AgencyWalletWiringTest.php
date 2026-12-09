<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\AgencyApp\Entities\AgencyWalletLog;
use Modules\Wallet\Entities\Charge;
use App\Models\User;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Helpers\WalletHelper;

/**
 * AWW - Agency wallet WIRING (owner 2026-08-31: "صاحب الوكالة عنده محفظتين،
 * محفظة الوكالة ومحفظته الشخصية. ده مكان وده مكان تاني خالص... تتصرف بنفس
 * طرق السحب الموجودة... مباشرة من محفظة الوكالة، بلا أي تحويل لمحفظته
 * الشخصية").
 *
 * AgencyWalletLedgerTest proves the standalone agency_wallets/agency_wallet_logs
 * primitives in isolation. This suite proves every caller that used to move
 * an agency's commission through the OWNER's personal users_wallets row now
 * moves it through the agency's OWN wallet instead — and that the owner's
 * personal wallet is provably untouched throughout:
 *
 *   - Modules\Wallet\Helpers\WalletHelper::addAllBalancesByDiffs
 *       (target-commission credit; the host's OWN share still lands in the
 *       host's personal wallet, unaffected)
 *   - Modules\PaymentGateways\Services\ChargeRepoService::chargeDollarForOwner
 *       (an agency spending its own commission — same withdraw primitive,
 *       AgencyWalletHelper::adjustPaid, now targeting the agency wallet)
 *   - Modules\AgencyApp\Entities\Agency::getSalaryAttribute (the single read point)
 *   - the balance-split migration (2026_08_31_210000_...)
 *
 * Modules\AgencyApp\Actions\PayEarningsAction / EarningsAction and the
 * SalaryTransaction agent-request flow (AcceptAgentRequestAction /
 * RejectedAgentRequestAction / AgentSalaryTransactionController) were
 * rewired with the exact same call shape (adjustPaid/reserve/settleReservation
 * now keyed on $agency->id instead of $agency->app_owner_id) onto primitives
 * AgencyWalletLedgerTest already covers exhaustively; they are not
 * re-exercised here because instantiating Encore\Admin\Actions\Action outside
 * a real admin HTTP/form context is impractical and has no precedent
 * elsewhere in this suite — verified instead by direct code reading (see the
 * task report).
 */
class AgencyWalletWiringTest extends AgencyRegressionTestCase
{
    private const MIGRATION_PATH = 'Modules/AgencyApp/Database/Migrations/2026_08_31_210000_migrate_agency_wallet_balances_from_owner_wallets.php';
    private const BACKUP_TABLE = 'agency_wallet_balance_backup_2026_08_31';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['agency_wallets', 'agency_wallet_logs', 'agencies', 'users_wallets', 'wallet_logs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB; run `php artisan migrate --force` first.");
            }
        }
        if (!Schema::hasColumn('agency_wallet_logs', 'source_user_id')) {
            $this->markTestSkipped('agency_wallet_logs.source_user_id not provisioned; run `php artisan migrate --force` first.');
        }
    }

    // ---- fixtures -----------------------------------------------------

    private function hostAgency(array $overrides = []): int
    {
        return $this->insertAgency(array_merge(['type' => 1], $overrides));
    }

    private function agencyWallet(int $agencyId): ?AgencyWallet
    {
        return AgencyWallet::where('agency_id', $agencyId)->first();
    }

    private function available(int $agencyId): float
    {
        $wallet = $this->agencyWallet($agencyId);

        return $wallet ? AgencyWalletHelper::available($wallet) : 0.0;
    }

    private function seedUserWallet(int $userId, float $balance, float $cut = 0, float $pending = 0): void
    {
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $userId],
            ['balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => $pending, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    private function userWallet(int $userId): ?object
    {
        return DB::table('users_wallets')->where('user_id', $userId)->first();
    }

    // ==================================================================
    // (1) WalletHelper::addAllBalancesByDiffs: agency share -> agency wallet,
    //     host's own share -> host's personal wallet, owner's personal wallet
    //     untouched.
    // ==================================================================

    public function test_target_commission_credits_agency_wallet_and_records_source_host(): void
    {
        $owner = $this->makeUser();
        $host = $this->makeUser();
        $agencyId = $this->hostAgency(['app_owner_id' => $owner->id]);
        $this->seedUserWallet($owner->id, 500.00); // owner's unrelated personal balance
        $targetId = 4242;

        WalletHelper::addAllBalancesByDiffs(
            $host->id,
            ['user_target_earning' => 30.00, 'agency_target_earning' => 12.50, 'bd_commission' => 0],
            ['user_target_earning' => 0, 'agency_target_earning' => 0, 'bd_commission' => 0],
            $agencyId,
            'sallary_update',
            $targetId
        );

        // Host's own share lands in the host's personal wallet, unaffected.
        $this->assertSame('30.00', (string) $this->userWallet($host->id)->balance);

        // Agency's commission lands in the AGENCY wallet.
        $this->assertSame(12.50, $this->available($agencyId));

        // The owner's personal wallet — a DIFFERENT place entirely — is untouched.
        $this->assertSame('500.00', (string) $this->userWallet($owner->id)->balance);
        $this->assertSame(0, DB::table('wallet_logs')->where('user_id', $owner->id)->where('type', 'agency_owner')->count(),
            'The agency credit must not write a wallet_logs row against the owner.');

        // The agency's own ledger names its source: which host, which target.
        $log = AgencyWalletLog::where('agency_id', $agencyId)->where('type', 'agency_owner')->where('operation', 'add')->first();
        $this->assertNotNull($log);
        $this->assertSame($targetId, (int) $log->related_id, 'related_id must point at the achieved target.');
        $this->assertSame($host->id, (int) $log->source_user_id, 'source_user_id must point at the host who earned it.');
    }

    public function test_agency_diff_of_zero_does_not_touch_agency_wallet(): void
    {
        $owner = $this->makeUser();
        $host = $this->makeUser();
        $agencyId = $this->hostAgency(['app_owner_id' => $owner->id]);

        WalletHelper::addAllBalancesByDiffs(
            $host->id,
            ['user_target_earning' => 10.00, 'agency_target_earning' => 0, 'bd_commission' => 0],
            ['user_target_earning' => 0, 'agency_target_earning' => 0, 'bd_commission' => 0],
            $agencyId,
            'sallary_update',
            1
        );

        $this->assertNull($this->agencyWallet($agencyId), 'No agency_wallets row is created when the agency diff is zero.');
    }

    public function test_shipping_agency_id_is_silently_ignored_by_diff_credit(): void
    {
        $host = $this->makeUser();
        $shippingId = $this->insertAgency(['type' => 2]);

        // Agency::find scopes to type=1 (HostAgencyScope), so a shipping agency
        // id resolves to no agency and the credit must not throw or leak
        // anywhere.
        WalletHelper::addAllBalancesByDiffs(
            $host->id,
            ['user_target_earning' => 5.00, 'agency_target_earning' => 9.00, 'bd_commission' => 0],
            ['user_target_earning' => 0, 'agency_target_earning' => 0, 'bd_commission' => 0],
            $shippingId,
            'sallary_update',
            1
        );

        $this->assertSame('5.00', (string) $this->userWallet($host->id)->balance);
        $this->assertNull(AgencyWallet::where('agency_id', $shippingId)->first());
        $this->assertSame(0, AgencyWalletLog::where('agency_id', $shippingId)->count());
    }

    // ==================================================================
    // (2) Agency::salary reads the agency wallet, not the owner's.
    // ==================================================================

    public function test_agency_salary_accessor_returns_agency_wallet_available_not_owner_wallet(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->hostAgency(['app_owner_id' => $owner->id]);
        $this->seedUserWallet($owner->id, 999.00); // owner's own, unrelated

        AgencyWalletHelper::addBalance($agencyId, '77.00', 'agency_commission');
        AgencyWalletHelper::adjustPaid($agencyId, 20.00, 'agency_owner');

        $agency = Agency::find($agencyId);
        $this->assertSame(57.0, (float) $agency->salary, 'Agency::salary must equal the AGENCY wallet\'s available balance.');
        $this->assertNotSame((float) $agency->salary, (float) wallet_available_by_user($owner->id),
            'Agency::salary must not coincide with the owner\'s personal wallet.');
    }

    public function test_shipping_agency_salary_is_zero_and_never_queries_a_wallet(): void
    {
        $agency = new Agency(['type' => 2, 'app_owner_id' => 1]);
        $agency->id = 999999; // never persisted, never queried — type=2 short-circuits first

        $this->assertSame(0, $agency->salary);
    }

    public function test_host_agency_with_no_wallet_yet_has_zero_salary(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->hostAgency(['app_owner_id' => $owner->id]);

        $agency = Agency::find($agencyId);
        $this->assertSame(0.0, (float) $agency->salary);
        $this->assertNull($this->agencyWallet($agencyId));
    }

    // ==================================================================
    // (3) ChargeRepoService::chargeDollarForOwner spends the AGENCY wallet
    //     through the same withdraw primitive (adjustPaid) — never the
    //     owner's personal wallet.
    // ==================================================================

    private function makeOwnerWithAgencyWallet(float $balance): array
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);

        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id,
            'type'         => 1,
            'status'       => 1, // AgencyRepository::findByStatus requires status = 1
            'is_frozen'    => 0,
            'country_id'   => $this->sharedCountryId(),
        ]);

        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);

        if ($balance > 0) {
            AgencyWalletHelper::addBalance($agencyId, (string) $balance, 'agency_commission');
        } else {
            AgencyWallet::firstOrCreate(['agency_id' => $agencyId]);
        }

        // The owner's OWN personal wallet holds unrelated money — proves
        // isolation.
        $this->seedUserWallet($owner->id, 321.00, 4.00, 1.00);

        return [$owner->fresh(), $agencyId];
    }

    /**
     * 50 coins per dollar to another user. Since payment_gateways 1.10.55 (ca75b161d9, 11-12) a dollar charge is priced by the coin's
     * price x the destination's conversion percent (ConvertRates), and no percent set means refused; the old withdrawal_rate_user_to_user
     * key prices nothing any more. N = 50 at 100% gives the same 50.
     */
    protected function pinChargeRate(): void
    {
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int { return 50; }
        });
        \Modules\Wallet\Support\ConvertRates::set(\Modules\Wallet\Support\ConvertRates::USER, \Modules\Wallet\Support\ConvertRates::MAX_BP);
    }

    public function test_charge_dollar_for_owner_debits_agency_wallet_never_owner_personal_wallet(): void
    {
        foreach (['charges', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
        $this->pinChargeRate();

        $x = 40.00;
        [$owner, $agencyId] = $this->makeOwnerWithAgencyWallet($x);
        $receiver = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        Auth::login($owner);

        $this->assertSame($x, $this->available($agencyId));

        $service = app(ChargeRepoService::class);
        $service->chargeDollarForOwner($owner, $receiver->id, (int) $x);

        // Agency wallet drained by exactly X.
        $this->assertSame(0.00, $this->available($agencyId));
        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('40.00', (string) $wallet->cut_amount);
        $this->assertSame('40.00', (string) $wallet->balance);

        // The owner's OWN personal wallet is completely untouched.
        $ownerWallet = $this->userWallet($owner->id);
        $this->assertSame('321.00', (string) $ownerWallet->balance);
        $this->assertSame('4.00', (string) $ownerWallet->cut_amount);
        $this->assertSame('1.00', (string) $ownerWallet->pending_amount);
        $this->assertSame(0, DB::table('wallet_logs')->where('user_id', $owner->id)->where('type', 'host_agency_charge')->count());

        // Receiver credited; one payout row on the AGENCY ledger naming the receiver.
        $this->assertSame(50 * (int) $x, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));
        $log = AgencyWalletLog::where('agency_id', $agencyId)->where('operation', 'payout')->first();
        $this->assertNotNull($log);
        $this->assertSame('host_agency_charge', $log->type);
        $this->assertSame($receiver->id, (int) $log->related_id);

        $charge = Charge::where('user_id', $receiver->id)->where('charger_type', 'host_agency')->first();
        $this->assertNotNull($charge);
    }

    public function test_charge_dollar_for_owner_over_agency_balance_is_refused_untouched(): void
    {
        foreach (['charges', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
        $this->pinChargeRate();

        $x = 10.00;
        [$owner, $agencyId] = $this->makeOwnerWithAgencyWallet($x);
        $receiver = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        Auth::login($owner);

        $service = app(ChargeRepoService::class);

        $threw = false;
        try {
            $service->chargeDollarForOwner($owner, $receiver->id, 11);
        } catch (\Throwable $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'A charge above the agency\'s available balance must be refused.');
        $this->assertSame($x, $this->available($agencyId), 'A refused charge must leave the agency wallet fully intact.');
        $this->assertSame(0, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));
    }

    // ==================================================================
    // (4) The balance-split migration formula (computeAgencyShare): the hard,
    //     high-risk part. Pure DML against wallet_logs, no DDL — safely
    //     covered by DatabaseTransactions.
    // ==================================================================

    private function loadMigration(): object
    {
        return require base_path(self::MIGRATION_PATH);
    }

    private function insertLog(int $ownerId, string $type, string $operation, string $amount, string $before, string $after): void
    {
        DB::table('wallet_logs')->insert([
            'wallet_id' => 0,
            'user_id' => $ownerId,
            'amount' => $amount,
            'operation' => $operation,
            'type' => $type,
            'before_amount' => $before,
            'after_amount' => $after,
            'related_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Every recognized wallet_logs shape at once: the 'add' balance credit,
     * a direct payout (ledgerAdjustPaid), a reversed payout, a
     * settle-approved payout (the ambiguous 'payout' collision, resolved by
     * the before/after delta sign), a reservation and its release, and the
     * RecalculateWalletsSeeder's non-standard 'subtract' convention. Hand-
     * computed expected split below.
     */
    public function test_migration_formula_splits_every_recognized_operation_category_correctly(): void
    {
        $owner = $this->makeUser();

        $this->insertLog($owner->id, 'agency_owner', 'add', '100.00', '0.00', '100.00');
        $this->insertLog($owner->id, 'agency_owner', 'payout', '30.00', '0.00', '30.00');           // direct: after-before=+amount
        $this->insertLog($owner->id, 'agency_owner', 'payout_reversed', '-5.00', '30.00', '25.00');
        $this->insertLog($owner->id, 'agency_owner', 'payout', '10.00', '20.00', '10.00');           // settle-approved: after-before=-amount (pending)
        $this->insertLog($owner->id, 'agency_owner', 'withdrawal_pending', '20.00', '0.00', '20.00');
        $this->insertLog($owner->id, 'agency_owner', 'withdrawal_released', '5.00', '20.00', '15.00');
        $this->insertLog($owner->id, 'agency_owner', 'subtract', '-8.00', '999.00', '991.00');       // seeder convention

        // A same-owner personal row must be ignored entirely.
        $this->insertLog($owner->id, 'user', 'add', '1000.00', '0.00', '1000.00');

        $migration = $this->loadMigration();
        $method = new \ReflectionMethod($migration, 'computeAgencyShare');
        $method->setAccessible(true);
        [$balance, $cut, $pending] = $method->invoke($migration, $owner->id);

        // balance = 100 (add only)
        $this->assertSame('100.00', $balance);
        // cut = direct(30) + reversed(-5) + settleApproved(10) + -(subtract(-8)) = 30-5+10+8 = 43
        $this->assertSame('43.00', $cut);
        // pending = pendingAdd(20) - pendingReleased(5) - settleApproved(10) = 5
        $this->assertSame('5.00', $pending);
    }

    public function test_migration_formula_refuses_to_guess_at_an_unrecognized_operation(): void
    {
        $owner = $this->makeUser();

        $this->insertLog($owner->id, 'agency_owner', 'add', '50.00', '0.00', '50.00');
        $this->insertLog($owner->id, 'agency_owner', 'mystery_op', '5.00', '0.00', '5.00');

        $migration = $this->loadMigration();
        $method = new \ReflectionMethod($migration, 'computeAgencyShare');
        $method->setAccessible(true);
        $result = $method->invoke($migration, $owner->id);

        $this->assertNull($result, 'An owner with any row this replay cannot classify must be skipped, not guessed at.');
    }

    // ==================================================================
    // (5) End-to-end migration: DDL (Schema::create on the backup table),
    // so DatabaseTransactions cannot roll this one back — every row this
    // test creates is deleted explicitly in a finally block, and the
    // one-shot backup table is reset to a clean, correctly-migrated state
    // for whatever real host agencies exist in this schema before the test
    // returns control.
    // ==================================================================

    public function test_migration_end_to_end_checksum_holds_skips_negatives_and_is_reversible(): void
    {
        if (Schema::hasTable(self::BACKUP_TABLE)) {
            Schema::drop(self::BACKUP_TABLE);
        }

        $ownerIds = [];
        $agencyIds = [];

        try {
            // Agency A: realistic mixed wallet, must split exactly and leave
            // the owner's OWN slice behind.
            $ownerA = $this->makeUser();
            $agencyA = $this->hostAgency(['app_owner_id' => $ownerA->id]);
            $ownerIds[] = $ownerA->id;
            $agencyIds[] = $agencyA;
            // agency share (see formula test above): balance=100, cut=43, pending=5
            $this->insertLog($ownerA->id, 'agency_owner', 'add', '100.00', '0.00', '100.00');
            $this->insertLog($ownerA->id, 'agency_owner', 'payout', '30.00', '0.00', '30.00');
            $this->insertLog($ownerA->id, 'agency_owner', 'payout_reversed', '-5.00', '30.00', '25.00');
            $this->insertLog($ownerA->id, 'agency_owner', 'payout', '10.00', '20.00', '10.00');
            $this->insertLog($ownerA->id, 'agency_owner', 'withdrawal_pending', '20.00', '0.00', '20.00');
            $this->insertLog($ownerA->id, 'agency_owner', 'withdrawal_released', '5.00', '20.00', '15.00');
            $this->insertLog($ownerA->id, 'agency_owner', 'subtract', '-8.00', '999.00', '991.00');
            // owner's OWN unrelated portion on top: +20 balance, +7 cut, +3 pending
            $this->seedUserWallet($ownerA->id, 120.00, 50.00, 8.00);

            // Agency B: owner's CURRENT wallet can't cover the computed share
            // (already spent elsewhere) -> must skip, nothing moves.
            $ownerB = $this->makeUser();
            $agencyB = $this->hostAgency(['app_owner_id' => $ownerB->id]);
            $ownerIds[] = $ownerB->id;
            $agencyIds[] = $agencyB;
            $this->insertLog($ownerB->id, 'agency_owner', 'add', '45.00', '0.00', '45.00');
            $this->seedUserWallet($ownerB->id, 10.00); // less than the computed 45

            // Agency C: internally-inconsistent history (cut exceeds balance) ->
            // the agency's OWN resulting available would be negative -> skip,
            // even though no single component is itself negative.
            $ownerC = $this->makeUser();
            $agencyC = $this->hostAgency(['app_owner_id' => $ownerC->id]);
            $ownerIds[] = $ownerC->id;
            $agencyIds[] = $agencyC;
            $this->insertLog($ownerC->id, 'agency_owner', 'add', '20.00', '0.00', '20.00');
            $this->insertLog($ownerC->id, 'agency_owner', 'payout', '30.00', '0.00', '30.00');
            $this->seedUserWallet($ownerC->id, 70.00, 30.00);

            // Agency D: unrecognized operation -> skip, not guessed at.
            $ownerD = $this->makeUser();
            $agencyD = $this->hostAgency(['app_owner_id' => $ownerD->id]);
            $ownerIds[] = $ownerD->id;
            $agencyIds[] = $agencyD;
            $this->insertLog($ownerD->id, 'agency_owner', 'add', '15.00', '0.00', '15.00');
            $this->insertLog($ownerD->id, 'agency_owner', 'a_shape_nobody_documented', '3.00', '0.00', '3.00');
            $this->seedUserWallet($ownerD->id, 15.00);

            $before = bcadd(
                sprintf('%.2f', DB::table('users_wallets')->sum('balance')),
                sprintf('%.2f', DB::table('agency_wallets')->sum('balance') ?: 0),
                2
            );

            $migration = $this->loadMigration();
            $migration->up();

            // --- Agency A: split correctly, owner keeps only their own slice.
            $walletA = $this->agencyWallet($agencyA);
            $this->assertNotNull($walletA);
            $this->assertSame('100.00', (string) $walletA->balance);
            $this->assertSame('43.00', (string) $walletA->cut_amount);
            $this->assertSame('5.00', (string) $walletA->pending_amount);
            $ownerAWallet = $this->userWallet($ownerA->id);
            $this->assertSame('20.00', (string) $ownerAWallet->balance);
            $this->assertSame('7.00', (string) $ownerAWallet->cut_amount);
            $this->assertSame('3.00', (string) $ownerAWallet->pending_amount);

            // --- Agency B: skipped, nothing moved.
            $this->assertNull($this->agencyWallet($agencyB));
            $this->assertSame('10.00', (string) $this->userWallet($ownerB->id)->balance);
            $this->assertSame(true, (bool) DB::table(self::BACKUP_TABLE)->where('agency_id', $agencyB)->value('skipped'));

            // --- Agency C: skipped (agency-side available would be negative).
            $this->assertNull($this->agencyWallet($agencyC));
            $this->assertSame('70.00', (string) $this->userWallet($ownerC->id)->balance);
            $this->assertSame(true, (bool) DB::table(self::BACKUP_TABLE)->where('agency_id', $agencyC)->value('skipped'));

            // --- Agency D: skipped (unrecognized operation).
            $this->assertNull($this->agencyWallet($agencyD));
            $this->assertSame('15.00', (string) $this->userWallet($ownerD->id)->balance);
            $this->assertSame(true, (bool) DB::table(self::BACKUP_TABLE)->where('agency_id', $agencyD)->value('skipped'));

            // --- Checksum: total balance identical before/after, to the cent.
            $after = bcadd(
                sprintf('%.2f', DB::table('users_wallets')->sum('balance')),
                sprintf('%.2f', DB::table('agency_wallets')->sum('balance') ?: 0),
                2
            );
            $this->assertSame($before, $after, 'SUM(users_wallets.balance) + SUM(agency_wallets.balance) must be identical before/after.');

            // --- Idempotency: running up() again is a full no-op (gated on the backup table).
            $migration->up();
            $this->assertSame('100.00', (string) $this->agencyWallet($agencyA)->balance, 'A second up() call must not double-credit.');
            $this->assertSame(1, DB::table(self::BACKUP_TABLE)->where('agency_id', $agencyA)->count());

            // --- down(): agency A's split is fully reversed (decremented back
            // to zero — down() does not delete the agency_wallets row itself).
            $migration->down();
            $revertedWalletA = $this->agencyWallet($agencyA);
            $this->assertSame('0.00', (string) $revertedWalletA->balance);
            $this->assertSame('0.00', (string) $revertedWalletA->cut_amount);
            $this->assertSame('0.00', (string) $revertedWalletA->pending_amount);
            $reversedOwnerA = $this->userWallet($ownerA->id);
            $this->assertSame('120.00', (string) $reversedOwnerA->balance);
            $this->assertSame('50.00', (string) $reversedOwnerA->cut_amount);
            $this->assertSame('8.00', (string) $reversedOwnerA->pending_amount);
            $this->assertFalse(Schema::hasTable(self::BACKUP_TABLE), 'down() must drop the backup table.');
        } finally {
            DB::table('agency_wallet_logs')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('agency_wallets')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('wallet_logs')->whereIn('user_id', $ownerIds)->delete();
            DB::table('users_wallets')->whereIn('user_id', $ownerIds)->delete();
            DB::table('agencies')->whereIn('id', $agencyIds)->delete();
            DB::table('users')->whereIn('id', $ownerIds)->delete();
            if (Schema::hasTable(self::BACKUP_TABLE)) {
                Schema::drop(self::BACKUP_TABLE);
            }
            // Leave the schema fully, correctly migrated for whichever real
            // host agencies remain, exactly as a normal deploy would.
            $this->loadMigration()->up();
        }
    }
}
