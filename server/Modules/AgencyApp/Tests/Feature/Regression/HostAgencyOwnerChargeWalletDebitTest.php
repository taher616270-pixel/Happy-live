<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\Wallet\Entities\Charge;
use App\Models\User;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C1 - Host-agency owner "money printing" guard.
 *
 * Target:
 *   Modules/PaymentGateways/Services/ChargeRepoService.php::chargeDollarForOwner
 *
 * The bug (pre-2026-08-30)
 * ------------------------
 * A host-agency owner charges an app user with in-app dollars taken from the
 * agency commission. The spendable balance was read from a WALLET, but the
 * DEBIT was written to a DIFFERENT ledger (agency_target_earnings.cut_amount via
 * AgencyEarningsRepository::incrementCutAmount). The wallet therefore never
 * dropped, so the same commission could be spent again and again — every
 * charge succeeded and minted coins into receivers from nothing.
 *
 * The fix, then the fix's home (2026-08-30 -> 2026-08-31)
 * --------------------------------------------------------
 * The debit goes through AgencyWalletHelper::adjustPaid($agency->id, $count, ...),
 * which — under a row lock, inside DB::transaction — re-checks the AVAILABLE
 * balance, increments cut_amount and writes an AgencyWalletLog 'payout' row.
 * Same store that Agency::getSalaryAttribute() reads ⇒ the balance drops by
 * exactly what is spent and a second spend over an empty balance is refused.
 *
 * 2026-08-30: this lived in the OWNER's personal users_wallets row.
 * 2026-08-31 (owner: "صاحب الوكالة عنده محفظتين... ما تربطهمش ببعض"): moved
 * to the AGENCY's own wallet (agency_wallets) — a host agency spends its own
 * commission from its own wallet, never through its owner's personal one.
 * This suite's fixture was updated to match; the guard it proves is unchanged.
 *
 * What these tests prove
 * ----------------------
 *  1. A charge of the full available balance X succeeds and the agency
 *     wallet's available balance drops by EXACTLY X (to 0); cut_amount == X;
 *     a single 'payout' AgencyWalletLog is written; the receiver is credited
 *     once.
 *  2. A second charge after the balance is drained FAILS (Low Balance) — the
 *     money-printing repeat is closed. cut_amount stays X (not 2X), the
 *     receiver is not credited a second time.
 *  3. The N-repeat attack: N identical charges of X yield EXACTLY ONE success;
 *     the agency wallet is never driven negative and the receiver is credited
 *     once. (Pre-fix: all N succeed.)
 *  4. Boundary + backstop: X + epsilon is refused with the wallet untouched,
 *     and adjustPaid itself refuses a positive payout against a drained
 *     wallet (the under-lock re-check is the last line of defence even if the
 *     caller's salary pre-check were bypassed).
 *
 * Runs against real MySQL (see RegressionTestCase): DECIMAL(12,2) arithmetic and the
 * lockForUpdate re-check inside adjustPaid are the behaviour under test.
 */
class HostAgencyOwnerChargeWalletDebitTest extends AgencyRegressionTestCase
{
    use \Modules\PaymentGateways\Tests\Support\PricesByConversion;

    /** coins credited per in-app dollar (the conversion percent of a charge to another user, ConvertRates::USER). */
    private const RATE = 50;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['charges', 'settings', 'agency_wallets', 'agency_wallet_logs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        // the charge is priced by the one coin price times the conversion percent of a charge to another user (ConvertRates::USER): pin
        // RATE coins per dollar so the coin credit is deterministic (see chargeDollarForOwner())
        $this->priceByConversion(\Modules\Wallet\Support\ConvertRates::USER, self::RATE);
    }

    // ---- fixture helpers ---------------------------------------------------

    /**
     * A host-agency owner whose agency's OWN wallet holds exactly $balance.
     * Returns [owner (User), agencyId (int)].
     */
    private function makeOwnerWithAgencyWallet(float $balance): array
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);

        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id,
            'type'         => 1,   // host agency (HostAgencyScope)
            'status'       => 1,   // AgencyRepository::findByStatus requires status = 1
            'is_frozen'    => 0,
            'coins'        => 0,
            'country_id'   => $this->sharedCountryId(),
        ]);

        // Owner must belong to their own agency (findByStatus reads $sender->agency_id).
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);

        // The wallet the agency spends from. balance = $balance, nothing cut/held
        // ⇒ available = $balance.
        if ($balance > 0) {
            AgencyWalletHelper::addBalance($agencyId, (string) $balance, 'agency_commission');
        } else {
            AgencyWallet::firstOrCreate(['agency_id' => $agencyId]);
        }

        return [$owner->fresh(), $agencyId];
    }

    private function makeReceiver(): User
    {
        return $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
    }

    private function available(int $agencyId): float
    {
        $w = DB::table('agency_wallets')->where('agency_id', $agencyId)->first();
        return round(((float) $w->balance) - ((float) $w->cut_amount) - ((float) $w->pending_amount), 2);
    }

    // ---- tests -------------------------------------------------------------

    /**
     * (1) Happy path: charging the whole available balance X debits the AGENCY
     *     WALLET by exactly X, cut_amount becomes X, one payout log is
     *     written, and the receiver is credited numDi once.
     */
    public function test_charge_debits_wallet_by_exact_amount_and_logs_payout(): void
    {
        $x = 100.00;
        [$owner, $agencyId] = $this->makeOwnerWithAgencyWallet($x);
        $receiver = $this->makeReceiver();
        Auth::login($owner);

        $this->assertSame($x, $this->available($agencyId), 'Fixture: available must equal seeded balance.');

        $service = app(ChargeRepoService::class);
        $service->chargeDollarForOwner($owner, $receiver->id, (int) $x);

        // Agency wallet dropped by EXACTLY X.
        $this->assertSame(0.00, $this->available($agencyId), 'Available balance must drop by exactly the charged amount.');
        $wallet = DB::table('agency_wallets')->where('agency_id', $agencyId)->first();
        $this->assertSame('100.00', (string) $wallet->cut_amount, 'cut_amount must record the payout.');
        $this->assertSame('100.00', (string) $wallet->balance, 'balance is untouched by a payout (only cut_amount moves).');

        // Receiver credited exactly numDi = RATE * X, once.
        $this->assertSame((int) (self::RATE * $x), (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));

        // Exactly one payout AgencyWalletLog, correctly shaped.
        $logs = DB::table('agency_wallet_logs')
            ->where('agency_id', $agencyId)
            ->where('operation', 'payout')
            ->get();
        $this->assertCount(1, $logs, 'Exactly one payout log for one charge.');
        $log = $logs->first();
        $this->assertSame('host_agency_charge', $log->type);
        // Ledger contract (2026-09-15): amount and before/after are always the
        // movement of AVAILABLE money, never of one column. A payout raises
        // cut_amount, so available falls 100.00 -> 0.00 and the row reads
        // -100.00. This test previously asserted the cut_amount view
        // (+100.00, 0.00 -> 100.00), which is why reconciling the ledger
        // against the wallet came out 2x adrift on every payout.
        $this->assertSame('-100.00', (string) $log->amount);
        $this->assertSame('100.00', (string) $log->before_amount);
        $this->assertSame('0.00', (string) $log->after_amount);
        $this->assertSame((int) $receiver->id, (int) $log->related_id);

        // Ledger row consistent (usd == count, coins == numDi).
        $charge = Charge::where('user_id', $receiver->id)->where('charger_type', 'host_agency')->orderByDesc('id')->first();
        $this->assertNotNull($charge, 'A charge row must be written.');
        $this->assertSame((int) (self::RATE * $x), (int) $charge->amount);
        $this->assertSame($x, (float) $charge->usd);
    }

    /**
     * (2) THE C1 REGRESSION: after the balance is drained, a second identical
     *     charge must FAIL. Pre-fix this succeeded (wallet never dropped) and
     *     minted a second batch of coins for free.
     */
    public function test_second_charge_after_drain_is_refused(): void
    {
        $x = 50.00;
        [$owner, $agencyId] = $this->makeOwnerWithAgencyWallet($x);
        $receiver = $this->makeReceiver();
        Auth::login($owner);

        $service = app(ChargeRepoService::class);

        // First charge drains the wallet.
        $service->chargeDollarForOwner($owner, $receiver->id, (int) $x);
        $this->assertSame(0.00, $this->available($agencyId));
        $diAfterFirst = (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance');
        $this->assertSame((int) (self::RATE * $x), $diAfterFirst);

        // Second charge must be refused.
        $threw = false;
        try {
            $service->chargeDollarForOwner($owner->fresh(), $receiver->id, (int) $x);
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('low balance', $e->getMessage(),
                'Refusal should surface as a balance error.');
        }
        $this->assertTrue($threw, 'A second charge over a drained wallet MUST throw (money-printing closed).');

        // Nothing changed on the second attempt.
        $wallet = DB::table('agency_wallets')->where('agency_id', $agencyId)->first();
        $this->assertSame('50.00', (string) $wallet->cut_amount, 'cut_amount must stay X, not 2X.');
        $this->assertSame(0.00, $this->available($agencyId));
        $this->assertSame($diAfterFirst, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'),
            'Receiver must NOT be credited a second time.');
        $this->assertSame(1, DB::table('agency_wallet_logs')->where('agency_id', $agencyId)->where('operation', 'payout')->count(),
            'Only the first charge may write a payout log.');
        $this->assertSame(1, Charge::where('user_id', $receiver->id)->where('charger_type', 'host_agency')->count(),
            'Only one ledger row may exist.');
    }

    /**
     * (3) The N-repeat "print money" attack: fire N identical charges of the
     *     full balance. EXACTLY ONE may succeed; the agency wallet is never
     *     driven negative and the receiver is credited exactly once.
     */
    public function test_repeated_charges_yield_exactly_one_success(): void
    {
        $x = 30.00;
        $attempts = 5;
        [$owner, $agencyId] = $this->makeOwnerWithAgencyWallet($x);
        $receiver = $this->makeReceiver();
        Auth::login($owner);

        $service = app(ChargeRepoService::class);

        $successes = 0;
        for ($i = 0; $i < $attempts; $i++) {
            try {
                $service->chargeDollarForOwner($owner->fresh(), $receiver->id, (int) $x);
                $successes++;
            } catch (\Throwable $e) {
                // expected for every attempt after the first
            }
            // The wallet must never go negative at any point.
            $this->assertGreaterThanOrEqual(0.00, $this->available($agencyId),
                "Available balance went negative on attempt {$i} — money was minted.");
        }

        $this->assertSame(1, $successes, "Exactly one of {$attempts} charges may succeed (pre-fix: all {$attempts}).");
        $this->assertSame(0.00, $this->available($agencyId));
        $this->assertSame('30.00', (string) DB::table('agency_wallets')->where('agency_id', $agencyId)->value('cut_amount'));
        $this->assertSame((int) (self::RATE * $x), (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'),
            'Receiver credited exactly once across all attempts.');
        $this->assertSame(1, Charge::where('user_id', $receiver->id)->where('charger_type', 'host_agency')->count());
    }

    /**
     * (4) Boundary + backstop.
     *   (a) Charging X + epsilon over a wallet of X is refused with the wallet
     *       completely untouched (no partial debit, no coins minted).
     *   (b) adjustPaid itself refuses a positive payout against a drained
     *       agency wallet — the under-lock re-check is the true backstop even
     *       if a caller's salary pre-check were bypassed.
     */
    public function test_over_balance_is_refused_and_adjustPaid_is_the_backstop(): void
    {
        // (a) X + epsilon over X.
        $x = 40.00;
        [$owner, $agencyId] = $this->makeOwnerWithAgencyWallet($x);
        $receiver = $this->makeReceiver();
        Auth::login($owner);

        $service = app(ChargeRepoService::class);

        $threw = false;
        try {
            // count is int in the signature; 41 > 40 available.
            $service->chargeDollarForOwner($owner, $receiver->id, 41);
        } catch (\Throwable $e) {
            $threw = true;
        }
        $this->assertTrue($threw, 'A charge above the available balance must be refused.');

        $wallet = DB::table('agency_wallets')->where('agency_id', $agencyId)->first();
        $this->assertSame('0.00', (string) $wallet->cut_amount, 'A refused charge must not move cut_amount.');
        $this->assertSame($x, $this->available($agencyId), 'Wallet must be fully intact after a refusal.');
        $this->assertSame(0, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'),
            'A refused charge must mint no coins.');
        $this->assertSame(0, Charge::where('user_id', $receiver->id)->where('charger_type', 'host_agency')->count());
        $this->assertSame(0, DB::table('agency_wallet_logs')->where('agency_id', $agencyId)->where('operation', 'payout')->count());

        // (b) Drain the wallet, then hit adjustPaid directly.
        AgencyWalletHelper::adjustPaid($agencyId, $x, 'host_agency_charge', $receiver->id);
        $this->assertSame(0.00, $this->available($agencyId));

        $this->expectException(NotInfMoneyException::class);
        AgencyWalletHelper::adjustPaid($agencyId, 0.01, 'host_agency_charge', $receiver->id);
    }
}
