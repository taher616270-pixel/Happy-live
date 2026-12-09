<?php

namespace Modules\AgencyApp\Tests\Feature\Wallet;

use Modules\AgencyApp\Actions\ShippingAgencyChargeAction;
use App\Models\Admin;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * W10 (CAP-1): a correction above the ceiling (1e12 since wallet 1.24.1, was 1e9) is refused by the SERVER (422, code confirm_amount_required) unless the
 * request also carries `confirm_amount` equal to the amount exactly. No token, no cache: the second typing IS the proof.
 * Covered doors: the user report screen (report_user) and the owner top-up of an agency wallet. The Balance Correction
 * screen (users-settings) was removed by the owner on 11-14; its replacement, the wallet's "Deduct balance" on the user's
 * profile, carries the same ceiling and is tested by the wallet (DeductBalanceTest).
 */
class AdminAdjustmentConfirmAmountTest extends AgencyRegressionTestCase
{
    /** the ceiling above which a correction needs the amount typed again: AdminBalanceAdjustment::MAX_COINS, 1e12 since wallet 1.24.1 (owner 11-16, it was 1e9) */
    private const OVER = AdminBalanceAdjustment::MAX_COINS + 1_000_000_000;

    private const OVER_S = '1001000000000';

    private const BAL = 3 * self::OVER;

    private int $adminId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function actAsSuperAdmin(): void
    {
        $this->adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'w10-sa-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'W10 SA', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $this->adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($this->adminId), 'admin');
        Auth::shouldUse('admin');
    }

    private function adjust(int $userId, array $body, string $door)
    {
        app('cache')->put('host_agency', 1);

        return $this->putJson('/admin/' . $door . '/' . $userId, $body + ['coin_balance_adjustment_reason' => 'a valid reason here', '_token' => csrf_token()]);
    }

    private function coinBalance(int $id): int
    {
        return (int) DB::table('users')->where('id', $id)->value('coin_balance');
    }

    public static function doors(): array
    {
        return [['report_user']];
    }

    /** @dataProvider doors */
    public function test_above_the_ceiling_without_confirmation_is_422_with_a_clear_code(string $door): void
    {
        $this->actAsSuperAdmin();
        $u = $this->makeUser(['coin_balance' => self::BAL]);

        $r = $this->adjust($u->id, ['coin_balance_adjustment' => self::OVER_S], $door);

        $r->assertStatus(422);
        $this->assertSame('confirm_amount_required', $r->json('code'));
        $this->assertSame(self::BAL, $this->coinBalance($u->id));
        $this->assertSame(0, DB::table('charges')->where('user_id', $u->id)->count());
    }

    /** @dataProvider doors */
    public function test_a_confirmation_that_is_not_the_exact_amount_is_refused(string $door): void
    {
        $this->actAsSuperAdmin();
        $u = $this->makeUser(['coin_balance' => self::BAL]);

        foreach (['1000999999999', '1001000000001', '', 'abc', '-' . self::OVER_S, '1.001e12', '1001000000000.5'] as $wrong) {
            $this->adjust($u->id, ['coin_balance_adjustment' => self::OVER_S, 'confirm_amount' => $wrong], $door)->assertStatus(422);
        }
        $this->assertSame(self::BAL, $this->coinBalance($u->id), 'a wrong confirmation was applied');
    }

    /** @dataProvider doors */
    public function test_the_exact_amount_typed_again_lets_it_through_and_leaves_the_audit_rows(string $door): void
    {
        $this->actAsSuperAdmin();
        $u = $this->makeUser(['coin_balance' => self::BAL]);

        $this->adjust($u->id, ['coin_balance_adjustment' => self::OVER_S, 'confirm_amount' => self::OVER_S], $door);

        $this->assertSame((self::BAL - self::OVER), $this->coinBalance($u->id));
        $this->assertSame(1, DB::table('charges')->where('user_id', $u->id)->where('charger_type', 'adjustment')->count());
    }

    /** @dataProvider doors */
    public function test_zero_or_a_negative_deduction_is_refused_and_nothing_is_written(string $door): void
    {
        $this->actAsSuperAdmin();
        $u = $this->makeUser(['coin_balance' => 1000]);

        foreach (['0', '-1', '-500', '-' . self::OVER_S] as $typed) {
            $r = $this->adjust($u->id, ['coin_balance_adjustment' => $typed, 'confirm_amount' => $typed], $door);

            $r->assertStatus(422);
            $this->assertSame('coin_deduction_invalid', $r->json('code'), "typed $typed");
        }
        $this->assertSame(1000, $this->coinBalance($u->id));
        $this->assertSame(0, DB::table('charges')->where('user_id', $u->id)->count());
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    /** @dataProvider doors */
    public function test_the_confirmation_is_the_number_typed_not_a_signed_delta(string $door): void
    {
        $this->actAsSuperAdmin();
        $u = $this->makeUser(['coin_balance' => self::BAL]);

        $this->adjust($u->id, ['coin_balance_adjustment' => self::OVER_S, 'confirm_amount' => '-' . self::OVER_S], $door)->assertStatus(422);
        $this->assertSame(self::BAL, $this->coinBalance($u->id));

        $this->adjust($u->id, ['coin_balance_adjustment' => self::OVER_S, 'confirm_amount' => self::OVER_S], $door);
        $this->assertSame((self::BAL - self::OVER), $this->coinBalance($u->id));
    }

    /** @dataProvider doors */
    public function test_within_the_ceiling_needs_no_confirmation(string $door): void
    {
        $this->actAsSuperAdmin();
        $u = $this->makeUser(['coin_balance' => 2000000000]);

        $this->adjust($u->id, ['coin_balance_adjustment' => '1000000000'], $door);

        $this->assertSame(1000000000, $this->coinBalance($u->id));
    }

    /** @dataProvider doors */
    public function test_another_balance_column_above_the_ceiling_needs_the_same_confirmation(string $door): void
    {
        $this->actAsSuperAdmin();
        $u = $this->makeUser(['coin_balance' => 0]);
        DB::table('users')->where('id', $u->id)->update(['diamond_balance' => self::BAL]);
        $deduct = '-' . self::OVER_S;

        // a deduction above the ceiling, not an increase (an increase is refused for its own reason, admin_increase_forbidden): this 422 is the confirmation's
        $r = $this->adjust($u->id, ['diamond_balance_adjustment' => $deduct], $door);
        $r->assertStatus(422);
        $this->assertSame('confirm_amount_required', $r->json('code'));
        $this->assertSame(self::BAL, (int) DB::table('users')->where('id', $u->id)->value('diamond_balance'));

        $this->adjust($u->id, ['diamond_balance_adjustment' => $deduct, 'confirm_amount' => $deduct], $door);
        $this->assertSame(self::BAL - self::OVER, (int) DB::table('users')->where('id', $u->id)->value('diamond_balance'), 'typed again, it goes through');
    }

    /** @dataProvider doors */
    public function test_exactly_the_ceiling_needs_no_confirmation_and_one_above_does(string $door): void
    {
        $this->actAsSuperAdmin();
        $u = $this->makeUser(['coin_balance' => self::BAL]);

        $this->adjust($u->id, ['coin_balance_adjustment' => (string) AdminBalanceAdjustment::MAX_COINS], $door);
        $this->assertSame(self::BAL - AdminBalanceAdjustment::MAX_COINS, $this->coinBalance($u->id), 'the ceiling itself is not above it');

        $r = $this->adjust($u->id, ['coin_balance_adjustment' => (string) (AdminBalanceAdjustment::MAX_COINS + 1)], $door);
        $r->assertStatus(422);
        $this->assertSame('confirm_amount_required', $r->json('code'));
        $this->assertSame(self::BAL - AdminBalanceAdjustment::MAX_COINS, $this->coinBalance($u->id));
    }

    public function test_the_helper_draws_the_line_at_the_ceiling_exactly(): void
    {
        $this->assertTrue(AdminBalanceAdjustment::amountConfirmed(AdminBalanceAdjustment::MAX_COINS, null));
        $this->assertFalse(AdminBalanceAdjustment::amountConfirmed(AdminBalanceAdjustment::MAX_COINS + 1, null));
        $this->assertTrue(AdminBalanceAdjustment::amountConfirmed(-AdminBalanceAdjustment::MAX_COINS, null));
        $this->assertFalse(AdminBalanceAdjustment::amountConfirmed(-AdminBalanceAdjustment::MAX_COINS - 1, null));
    }

    /** @dataProvider doors */
    public function test_nothing_lifts_the_bigint_headroom_even_confirmed(string $door): void
    {
        $this->actAsSuperAdmin();
        $u = $this->makeUser(['coin_balance' => self::BAL]);
        $huge = '9000000000000001';

        $this->adjust($u->id, ['coin_balance_adjustment' => $huge, 'confirm_amount' => $huge], $door)->assertStatus(422);
        $this->assertSame(self::BAL, $this->coinBalance($u->id));
    }

    public function test_the_helper_compares_integers_as_digits_not_floats(): void
    {
        $this->assertFalse(AdminBalanceAdjustment::amountConfirmed(8000000000000001, '8000000000000000'));
        $this->assertTrue(AdminBalanceAdjustment::amountConfirmed(8000000000000001, '8000000000000001'));
        $this->assertTrue(AdminBalanceAdjustment::amountConfirmed(self::OVER, '+00' . self::OVER_S));
        $this->assertFalse(AdminBalanceAdjustment::amountConfirmed(self::OVER, null));
        $this->assertFalse(AdminBalanceAdjustment::amountConfirmed(self::OVER, [self::OVER_S]));
    }

    // ---- owner top-up of an agency wallet

    private function press(int $agencyId, array $body): ?string
    {
        try {
            (new ShippingAgencyChargeAction())->setAgencyId($agencyId)->handle(Request::create('/', 'POST', $body + ['admin_note' => 'promotion campaign']));
        } catch (ValidationException $e) {
            return $e->errors()['amount'][0] ?? $e->errors()['confirm_amount'][0] ?? 'refused';
        }

        return null;
    }

    private function agency(): int
    {
        $owner = $this->makeUser(['coin_balance' => 0]);

        return $this->insertAgency([
            'type' => 2, 'status' => 1, 'Shipping_agency' => 1, 'app_owner_id' => $owner->id, 'coins' => 0,
            'country_id' => $this->sharedCountryId(),
        ]);
    }

    private function coins(int $agencyId): int
    {
        return (int) DB::table('agencies')->where('id', $agencyId)->value('coins');
    }

    public function test_an_owner_top_up_above_the_ceiling_needs_the_amount_typed_again(): void
    {
        $this->actAsSuperAdmin();
        $agencyId = $this->agency();

        $this->assertNotNull($this->press($agencyId, ['amount' => '2000000000', 'charge_type' => 'increment']));
        $this->assertNotNull($this->press($agencyId, ['amount' => '2000000000', 'charge_type' => 'increment', 'confirm_amount' => '1999999999']));
        $this->assertSame(0, $this->coins($agencyId));

        $this->assertNull($this->press($agencyId, ['amount' => '2000000000', 'charge_type' => 'increment', 'confirm_amount' => '2000000000']));
        $this->assertSame(2000000000, $this->coins($agencyId));
    }

    /** owner 11-16 (payment_gateways 1.10.114): the platform admin charges a charge agency directly, the regions installed or not - a confirmed top-up goes through */
    public function test_a_confirmed_direct_top_up_goes_through_with_the_regions_installed(): void
    {
        $this->actAsSuperAdmin();
        $agencyId = $this->agency();

        $this->assertNull($this->press($agencyId, ['amount' => '2000000000', 'charge_type' => 'increment', 'confirm_amount' => '2000000000']));
        $this->assertSame(2000000000, $this->coins($agencyId));
    }
}
