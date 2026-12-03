<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Modules\PaymentGateways\Support\AdminChargeConfirm;

/**
 * Salim 2026-11-21: every charge an admin makes from payment_gateways asks the amount typed again above ONE figure, AdminChargeConfirm::CONFIRM_ABOVE
 * (one billion), whatever door: a user (UsersChargeAction), a charge agency (ChargeAction2), the owner's top-up of an agency (ShippingAgencyCoinsEngine).
 * At the figure it goes through without it; one coin above it is refused without it and goes through with the same amount typed again.
 */
final class AdminChargeConfirmThresholdTest extends AgencyRegressionTestCase
{
    private const AT = AdminChargeConfirm::CONFIRM_ABOVE;

    private const ABOVE = AdminChargeConfirm::CONFIRM_ABOVE + 1;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'qa_confirm_' . uniqid(), 'password' => bcrypt('qa'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function press(string $action, array $payload): ?string
    {
        $admin = $this->panelAdmin();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($admin);

        $instance = new $action();
        if ($instance instanceof UsersChargeAction) {
            $instance->setUserId($payload['userId']);
        }

        return $instance->handle(new Request($payload))->send()->getData(true)['toastr']['type'] ?? null;
    }

    private function user(): User
    {
        $u = User::factory()->create(['coin_balance' => 0, 'total_charge_coins' => 0, 'is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $u->forceFill(['uid' => $u->id])->save();

        return $u;
    }

    private function agency(): ShippingAgency
    {
        $owner = $this->user();

        return ShippingAgency::findOrFail($this->insertAgency(['app_owner_id' => $owner->id, 'coins' => 0, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]));
    }

    public function test_the_figure_is_one_billion(): void
    {
        $this->assertSame(1_000_000_000, AdminChargeConfirm::CONFIRM_ABOVE);
        $this->assertTrue(AdminChargeConfirm::confirmed(self::AT, null));
        $this->assertFalse(AdminChargeConfirm::confirmed(self::ABOVE, null));
        $this->assertTrue(AdminChargeConfirm::confirmed(self::ABOVE, (string) self::ABOVE));
    }

    public function test_a_user_charge_at_the_figure_goes_through_and_above_it_asks_the_amount_again(): void
    {
        $at = $this->user();
        $this->assertSame('success', $this->press(UsersChargeAction::class, ['userId' => $at->id, 'charge_type' => 'increment', 'amount' => (string) self::AT, 'admin_note' => 'qa qa qa qa']));
        $this->assertSame(self::AT, (int) $at->fresh()->coin_balance);

        $above = $this->user();
        $this->assertNotSame('success', $this->press(UsersChargeAction::class, ['userId' => $above->id, 'charge_type' => 'increment', 'amount' => (string) self::ABOVE, 'admin_note' => 'qa qa qa qa']));
        $this->assertSame(0, (int) $above->fresh()->coin_balance, 'refused without the amount typed again');

        $this->assertSame('success', $this->press(UsersChargeAction::class, ['userId' => $above->id, 'charge_type' => 'increment', 'amount' => (string) self::ABOVE, 'admin_note' => 'qa qa qa qa', 'confirm_amount' => (string) self::ABOVE]));
        $this->assertSame(self::ABOVE, (int) $above->fresh()->coin_balance);
    }

    public function test_a_charge_agency_charge_at_the_figure_goes_through_and_above_it_asks_the_amount_again(): void
    {
        $at = $this->agency();
        $this->assertSame('success', $this->press(ChargeAction2::class, ['agency_id' => $at->id, 'charge_type' => 'increment', 'amount' => (string) self::AT, 'admin_note' => 'qa qa qa qa']));
        $this->assertSame(self::AT, (int) $at->fresh()->coins);

        $above = $this->agency();
        $this->assertNotSame('success', $this->press(ChargeAction2::class, ['agency_id' => $above->id, 'charge_type' => 'increment', 'amount' => (string) self::ABOVE, 'admin_note' => 'qa qa qa qa']));
        $this->assertSame(0, (int) $above->fresh()->coins, 'refused without the amount typed again');

        $this->assertSame('success', $this->press(ChargeAction2::class, ['agency_id' => $above->id, 'charge_type' => 'increment', 'amount' => (string) self::ABOVE, 'admin_note' => 'qa qa qa qa', 'confirm_amount' => (string) self::ABOVE]));
        $this->assertSame(self::ABOVE, (int) $above->fresh()->coins);
    }

    public function test_the_engine_owner_top_up_at_the_figure_goes_through_and_above_it_asks_the_amount_again(): void
    {
        $engine = app(ShippingAgencyCoinsEngine::class);
        $adminId = (int) $this->panelAdmin()->id;

        $at = $this->agency();
        $engine->ownerAdjustAgency($at, self::AT, $adminId, 'a valid reason here', null);
        $this->assertSame(self::AT, (int) $at->fresh()->coins);

        $above = $this->agency();
        $refused = false;
        try {
            $engine->ownerAdjustAgency($above, self::ABOVE, $adminId, 'a valid reason here', null);
        } catch (\RuntimeException) {
            $refused = true;
        }
        $this->assertTrue($refused, 'refused without the amount typed again');
        $this->assertSame(0, (int) $above->fresh()->coins);

        $engine->ownerAdjustAgency($above, self::ABOVE, $adminId, 'a valid reason here', (string) self::ABOVE);
        $this->assertSame(self::ABOVE, (int) $above->fresh()->coins);
    }
}
