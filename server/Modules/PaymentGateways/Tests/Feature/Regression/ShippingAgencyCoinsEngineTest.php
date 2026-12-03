<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\PaymentGateways\Helpers\ShippingScopeHelper;
use Modules\PaymentGateways\Entities\ShippingAdminTransaction;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminPositions\Country\Entities\CountryAccount;

/**
 * The agencies' coin engine: a country sells coins to a charge agency, and the owner tops an agency up.
 *
 * Target:
 *   Modules/PaymentGateways/Services/ShippingAgencyCoinsEngine.php
 *     ::sellToAgency (countries.coins -> agencies.coins)
 *     ::ownerAdjustAgency
 *   Modules/PaymentGateways/Helpers/ShippingScopeHelper.php (fail-closed scope resolution)
 *
 * Coins are integers (countries.coins, agencies.coins). Idempotency is keyed on (operation_key, type, sender_id); the DB carries a
 * UNIQUE index on it as the backstop.
 *
 * What we prove:
 *  (1) Idempotency: replaying the SAME operation_key applies the move ONCE; the replay is a no-op (return false) and no extra ledger
 *      legs are written.
 *  (2) Non-negative: a sale larger than the country balance is rejected and no balance moves.
 *  (3) Conservation: on a successful move, debit == credit exactly, and TWO ledger legs (out + in) are written with correct before/after.
 *  (4) Scope fail-closed: ShippingScopeHelper and the engine reject an agency in the wrong country, a host agency and a deleted one.
 *  (5) Overflow guard: a credit that would push the agency past MAX_COINS is rejected with no wraparound and no balance change.
 *  (6) Replay stress: N identical replays still apply exactly once.
 *
 * Two real connections racing on the rows are in ShippingLayerChargeRaceTest; this file proves the logic the lock enforces.
 */
class ShippingAgencyCoinsEngineTest extends AgencyRegressionTestCase
{
    use \Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;

    protected function setUp(): void
    {
        parent::setUp(); // may markTestSkipped for non-mysql
        $this->openEntityStopSwitches();

        if (!Schema::hasTable('shipping_admin_transactions')) {
            $this->markTestSkipped('shipping_admin_transactions (the sale ledger) is not provisioned in the test database.');
        }
    }

    private function service(): ShippingAgencyCoinsEngine
    {
        return new ShippingAgencyCoinsEngine();
    }

    /**
     * Entity-wallet redesign 2026-08-18: the sale debit source is the COUNTRY
     * wallet (countries.coins), so the fixture creates a real country row and
     * puts the balance there. The manager account keeps di = 0 to prove the
     * account is never touched.
     */
    private function makeCountryManager(int $countryId, int $coins = 0): CountryAccount
    {
        if ($countryId > 0) {
            $row = ['id' => null, 'name' => 'QA-C-' . uniqid(), 'e_name' => 'QA-C', 'coins' => $coins];
            unset($row['id']);
            // iso/iso3 are UNIQUE since 2026_08_19_170000 (and 'QA'/'QAT' are the
            // real Qatar) — generate per-row values instead of static codes.
            foreach (['phone_code' => '000', 'language' => 'en', 'iso' => 'Q-' . uniqid(), 'iso3' => 'Q3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0'] as $col => $val) {
                if (Schema::hasColumn('countries', $col)) {
                    $row[$col] = $val;
                }
            }
            $countryId = DB::table('countries')->insertGetId($row);
        }

        $id = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-cm-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-CM',
            'type'       => 'country',
            'country_id' => $countryId,
            'di'         => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return CountryAccount::find($id);
    }

    private function countryCoins(int $countryId): int
    {
        return (int) DB::table('countries')->where('id', $countryId)->value('coins');
    }

    private function makeShippingAgency(int $countryId, int $coins = 0): ShippingAgency
    {
        $agencyId = $this->insertAgency([
            'app_owner_id' => $this->makeUser()->id,
            'type'         => 2,
            'country_id'   => $countryId,
            'coins'        => $coins,
        ]);

        return ShippingAgency::find($agencyId);
    }

    private function di(int $adminId): int
    {
        return (int) DB::table('admin_users')->where('id', $adminId)->value('di');
    }

    private function agencyCoins(int $agencyId): int
    {
        return (int) DB::table('agencies')->where('id', $agencyId)->value('coins');
    }

    // ─────────────────────────────── sellToAgency ─────────────────────────────

    /**
     * (3) A successful fund moves coins conservatively and writes both legs.
     */
    public function test_sale_moves_coins_and_writes_both_legs(): void
    {
        $cm  = $this->makeCountryManager($this->sharedCountryId(), 1000);
        $countryId = (int) $cm->country_id;
        $agency = $this->makeShippingAgency((int) $cm->country_id, 50);

        $applied = $this->service()->sellToAgency($cm, $agency, 300, 'sale-ok');

        $this->assertTrue($applied, 'A valid fund must apply.');
        $this->assertSame(700, $this->countryCoins((int) $cm->country_id), 'The COUNTRY wallet must be debited by exactly 300.');
        $this->assertSame(0, $this->di($cm->id), 'The manager account must never be touched.');
        $this->assertSame(350, $this->agencyCoins($agency->id), 'Receiver must be credited by exactly 300.');

        $out = ShippingAdminTransaction::where('operation_key', 'sale-ok')->where('type', ShippingAdminTransaction::SALE_OUT)->first();
        $in  = ShippingAdminTransaction::where('operation_key', 'sale-ok')->where('type', ShippingAdminTransaction::SALE_IN)->first();
        $this->assertNotNull($out, 'Out leg must be written.');
        $this->assertNotNull($in, 'In leg must be written.');
        $this->assertSame(1000, (int) $out->before_amount);
        $this->assertSame(700, (int) $out->after_amount);
        $this->assertSame(50, (int) $in->before_amount);
        $this->assertSame(350, (int) $in->after_amount);
        // Conservation: debit == credit.
        $this->assertSame((int) $out->coins, (int) $in->coins);
    }

    public function test_sale_refuses_and_keeps_the_country_balance_when_the_wallet_owner_is_not_installed(): void
    {
        $cm = $this->makeCountryManager($this->sharedCountryId(), 1000);
        $agency = $this->makeShippingAgency((int) $cm->country_id, 50);

        \App\Support\UserPayload::flush();
        try {
            $this->service()->sellToAgency($cm, $agency, 300, 'sale-no-owner');
            $this->fail('A country spend without the owner of the entity wallets (kill switch and freeze) must refuse.');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('paymentgateways::api_responses.freez_charge'), $e->getMessage());
        } finally {
            (new \Modules\AdminPositions\Providers\AdminPositionsServiceProvider(app()))->boot();
        }

        $this->assertSame(1000, $this->countryCoins((int) $cm->country_id));
        $this->assertSame(50, $this->agencyCoins($agency->id));
    }

    /**
     * (1) Replaying the same operation_key applies the fund exactly once.
     */
    public function test_sale_is_idempotent_on_operation_key(): void
    {
        $cm  = $this->makeCountryManager($this->sharedCountryId(), 1000);
        $countryId = (int) $cm->country_id;
        $agency = $this->makeShippingAgency((int) $cm->country_id, 0);

        $first  = $this->service()->sellToAgency($cm, $agency, 200, 'sale-dup');
        $second = $this->service()->sellToAgency($cm, $agency, 200, 'sale-dup'); // replay

        $this->assertTrue($first, 'First apply must succeed.');
        $this->assertFalse($second, 'A replay of the same uid must be a no-op (false).');
        $this->assertSame(800, $this->countryCoins((int) $cm->country_id), 'Country wallet must reflect a single debit.');
        $this->assertSame(200, $this->agencyCoins($agency->id), 'Balance must reflect a single credit.');
        $this->assertSame(
            1,
            ShippingAdminTransaction::where('operation_key', 'sale-dup')->where('type', ShippingAdminTransaction::SALE_OUT)->count(),
            'Exactly one OUT leg for the replayed uid.'
        );
    }

    /**
     * (2) A fund larger than the sender's balance is rejected; nothing moves.
     */
    public function test_sale_rejects_insufficient_balance_no_negative(): void
    {
        $cm  = $this->makeCountryManager($this->sharedCountryId(), 100);
        $countryId = (int) $cm->country_id;
        $agency = $this->makeShippingAgency((int) $cm->country_id, 0);

        try {
            $this->service()->sellToAgency($cm, $agency, 101, 'sale-over'); // 101 > 100
            $this->fail('An over-debit must throw.');
        } catch (\RuntimeException $e) {
            // expected
        }

        $this->assertSame(100, $this->countryCoins((int) $cm->country_id), 'Country wallet must be untouched (never negative).');
        $this->assertSame(0, $this->agencyCoins($agency->id), 'Receiver must not be credited on a rejected move.');
        $this->assertSame(0, ShippingAdminTransaction::where('operation_key', 'sale-over')->count(), 'No ledger legs on rejection.');
    }

    /**
     * Edge: the exact-balance fund succeeds and lands the sender on exactly zero
     * (boundary between allowed and rejected).
     */
    public function test_sale_exact_balance_lands_on_zero(): void
    {
        $cm  = $this->makeCountryManager($this->sharedCountryId(), 100);
        $countryId = (int) $cm->country_id;
        $agency = $this->makeShippingAgency((int) $cm->country_id, 0);

        $applied = $this->service()->sellToAgency($cm, $agency, 100, 'sale-exact');

        $this->assertTrue($applied);
        $this->assertSame(0, $this->countryCoins((int) $cm->country_id), 'Draining the exact balance is allowed and lands on zero.');
        $this->assertSame(100, $this->agencyCoins($agency->id));
    }

    /**
     * (5) A fund that would push the receiver past MAX_COINS is rejected with no
     * wraparound and no balance change.
     */
    public function test_sale_overflow_is_rejected(): void
    {
        $max = ShippingAgencyCoinsEngine::MAX_COINS;
        // Sender can afford it; the block must come from the receiver overflow guard.
        $cm  = $this->makeCountryManager($this->sharedCountryId(), $max);
        $agency = $this->makeShippingAgency((int) $cm->country_id, $max - 5); // headroom only 5

        try {
            $this->service()->sellToAgency($cm, $agency, 10, 'sale-of'); // 10 > headroom 5
            $this->fail('An overflowing credit must throw.');
        } catch (\RuntimeException $e) {
            // expected
        }

        $this->assertSame($max, $this->countryCoins((int) $cm->country_id), 'Country wallet untouched on overflow rejection.');
        $this->assertSame($max - 5, $this->agencyCoins($agency->id), 'Receiver untouched (no wraparound) on overflow rejection.');
    }

    /**
     * (6) N identical replays apply exactly once (double-spend logic proof).
     */
    public function test_sale_repeated_replays_apply_once(): void
    {
        $cm  = $this->makeCountryManager($this->sharedCountryId(), 1000);
        $countryId = (int) $cm->country_id;
        $agency = $this->makeShippingAgency((int) $cm->country_id, 0);

        for ($i = 0; $i < 5; $i++) {
            $this->service()->sellToAgency($cm, $agency, 120, 'sale-stress');
        }

        $this->assertSame(880, $this->countryCoins((int) $cm->country_id), 'Five replays must debit exactly once.');
        $this->assertSame(120, $this->agencyCoins($agency->id), 'Five replays must credit exactly once.');
        $this->assertSame(1, ShippingAdminTransaction::where('operation_key', 'sale-stress')->where('type', ShippingAdminTransaction::SALE_OUT)->count());
    }

    // ─────────────────────────── ShippingScopeHelper ──────────────────────────

    /**
     * sellableAgency: a same-country shipping agency resolves; a foreign-country agency, a missing one, a host agency (type 1) and a
     * country-less seller fail closed to null.
     */
    public function test_scope_sellable_agency_fail_closed(): void
    {
        $cm  = $this->makeCountryManager($this->sharedCountryId(), 0);
        $cmCountry = (int) $cm->country_id;
        $cm2 = $this->makeCountryManager($this->sharedCountryId(), 0); // second real country row
        $otherCountry = (int) $cm2->country_id;

        $good    = $this->makeShippingAgency($cmCountry, 0);     // same country
        $foreign = $this->makeShippingAgency($otherCountry, 0);  // wrong country
        $hostId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 1, 'country_id' => $cmCountry]); // NOT a shipping agency

        $this->assertNotNull(ShippingScopeHelper::sellableAgency($cm, $good->id), 'same-country agency must resolve.');
        $this->assertNull(ShippingScopeHelper::sellableAgency($cm, $foreign->id), 'wrong-country agency must fail closed.');
        $this->assertNull(ShippingScopeHelper::sellableAgency($cm, 999999999), 'missing agency must fail closed.');
        $this->assertNull(ShippingScopeHelper::sellableAgency($cm, $hostId), 'a non-shipping (type=1) agency must not be sellable.');

        $noCountryCm = $this->makeCountryManager(0, 0);
        $this->assertNull(ShippingScopeHelper::sellableAgency($noCountryCm, $good->id), 'a country-less seller must sell to nobody.');
    }

    /** the engine itself refuses a foreign-country agency, a host agency and a deleted one: the helper is the first line, not the only one */
    public function test_sale_refuses_a_foreign_a_host_and_a_deleted_agency_and_moves_nothing(): void
    {
        $cm  = $this->makeCountryManager($this->sharedCountryId(), 1000);
        $cm2 = $this->makeCountryManager($this->sharedCountryId(), 0);
        $foreign = $this->makeShippingAgency((int) $cm2->country_id, 7);
        $deleted = $this->makeShippingAgency((int) $cm->country_id, 7);
        DB::table('agencies')->where('id', $deleted->id)->update(['deleted_at' => now()]);
        $hostId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 1, 'country_id' => (int) $cm->country_id, 'coins' => 7]);
        $host = new ShippingAgency();
        $host->id = $hostId;

        foreach ([$foreign, $deleted, $host] as $i => $target) {
            try {
                $this->service()->sellToAgency($cm, $target, 10, 'sale-scope-' . $i);
                $this->fail('the sale must refuse agency #' . $i);
            } catch (\RuntimeException $e) { /* expected */ }
        }

        $this->assertSame(1000, $this->countryCoins((int) $cm->country_id));
        $this->assertSame(7, $this->agencyCoins($foreign->id));
        $this->assertSame(7, $this->agencyCoins($hostId));
        $this->assertSame(0, ShippingAdminTransaction::count());
    }

    /**
     * assertPositive: zero and negative coin amounts are rejected.
     */
    public function test_non_positive_amount_is_rejected(): void
    {
        $cm  = $this->makeCountryManager($this->sharedCountryId(), 1000);
        $agency = $this->makeShippingAgency((int) $cm->country_id, 0);

        foreach ([0, -5] as $bad) {
            try {
                $this->service()->sellToAgency($cm, $agency, $bad, 'sale-bad-' . $bad);
                $this->fail("the sale must reject amount {$bad}.");
            } catch (\RuntimeException $e) { /* expected */ }
        }

        // Nothing moved.
        $this->assertSame(1000, $this->countryCoins((int) $cm->country_id));
        $this->assertSame(0, $this->agencyCoins($agency->id));
        $this->assertSame(0, ShippingAdminTransaction::count());
    }

    // ───────────────────────────── ownerAdjustAgency ──────────────────────────

    /**
     * (3) An owner credit lands on agencies.coins and writes ONE ledger row in
     * the owner top-up shape: charger_type 'dash', user_type 'agency',
     * ENTITY_LEDGER marker, and balance_before = the pre-move balance.
     */
    public function test_owner_credit_moves_coins_and_writes_entity_ledger_row(): void
    {
        $agency = $this->makeShippingAgency($this->sharedCountryId(), 400);

        $charge = $this->service()->ownerAdjustAgency($agency, 250, 77);

        $this->assertSame(650, $this->agencyCoins($agency->id));
        $this->assertSame('dash', $charge->charger_type);
        $this->assertSame(77, (int) $charge->charger_id);
        $this->assertSame((int) $agency->id, (int) $charge->user_id);
        $this->assertSame(\Modules\Wallet\Enum\UserTypeEnum::AGENCY, $charge->user_type);
        $this->assertSame(250, (int) $charge->amount);
        $this->assertSame(\Modules\AdminPositions\Services\EntityWalletService::ENTITY_LEDGER, (int) $charge->amount_type);
        $this->assertSame(400, (int) $charge->balance_before);
        // Owner top-ups are coin-only: no dollar dimension is invented.
        $this->assertSame(0, (int) $charge->usd);
    }

    /**
     * A negative amount is a clawback: it debits the agency and records the
     * signed amount, so the ledger reads as a withdrawal rather than a credit.
     */
    public function test_owner_clawback_debits_agency(): void
    {
        $agency = $this->makeShippingAgency($this->sharedCountryId(), 900);

        $charge = $this->service()->ownerAdjustAgency($agency, -300, 77);

        $this->assertSame(600, $this->agencyCoins($agency->id));
        $this->assertSame(-300, (int) $charge->amount);
        $this->assertSame(900, (int) $charge->balance_before);
    }

    /**
     * (2) Non-negative: a clawback bigger than the balance is refused whole —
     * the balance never goes negative and no ledger row survives the rollback.
     */
    public function test_owner_clawback_cannot_push_agency_negative(): void
    {
        $agency = $this->makeShippingAgency($this->sharedCountryId(), 100);
        $before = \Modules\Wallet\Entities\Charge::count();

        try {
            $this->service()->ownerAdjustAgency($agency, -101, 77);
            $this->fail('a clawback larger than the balance must be rejected.');
        } catch (\RuntimeException $e) { /* expected */ }

        $this->assertSame(100, $this->agencyCoins($agency->id));
        $this->assertSame($before, \Modules\Wallet\Entities\Charge::count());
    }

    /**
     * (5) Overflow guard + zero amount, with no wraparound and no ledger row.
     */
    public function test_owner_adjust_rejects_zero_and_overflow(): void
    {
        $agency = $this->makeShippingAgency($this->sharedCountryId(), 10);
        $before = \Modules\Wallet\Entities\Charge::count();

        foreach ([0, ShippingAgencyCoinsEngine::MAX_COINS] as $bad) {
            try {
                $this->service()->ownerAdjustAgency($agency, (int) $bad, 77);
                $this->fail("owner adjust must reject amount {$bad}.");
            } catch (\RuntimeException $e) { /* expected */ }
        }

        $this->assertSame(10, $this->agencyCoins($agency->id));
        $this->assertSame($before, \Modules\Wallet\Entities\Charge::count());
    }

    /**
     * Owner authority is not gated by the layer freeze or by the agency's own
     * frozen flag: a freeze stops the frozen party spending, never the owner
     * topping it up. This pins the decision so a later "consistency" change
     * cannot silently take the owner's override away.
     */
    public function test_owner_adjust_works_while_layer_and_agency_are_frozen(): void
    {
        $agency = $this->makeShippingAgency($this->sharedCountryId(), 0);
        DB::table('agencies')->where('id', $agency->id)->update(['is_frozen' => 1]);

        $this->service()->ownerAdjustAgency($agency->fresh(), 500, 77);

        $this->assertSame(500, $this->agencyCoins($agency->id));
    }

    public function test_zz_sale_legs_carry_the_right_party_ids_and_country(): void
    {
        $cm = $this->makeCountryManager($this->sharedCountryId(), 500);
        $countryId = (int) $cm->country_id;
        $agency = $this->makeShippingAgency($countryId, 40);
        $this->service()->sellToAgency($cm, $agency, 100, 'leg-sale');

        foreach ([ShippingAdminTransaction::SALE_OUT, ShippingAdminTransaction::SALE_IN] as $type) {
            $leg = ShippingAdminTransaction::where('operation_key', 'leg-sale')->where('type', $type)->firstOrFail();
            $this->assertSame(['sale', 'country_manager', (int) $cm->id, 'shipping_agency', (int) $agency->id, $countryId, (int) $cm->id],
                [$leg->operation, $leg->sender_type, (int) $leg->sender_id, $leg->receiver_type, (int) $leg->receiver_id, (int) $leg->country_id, (int) $leg->created_by], $type);
        }
    }
}
