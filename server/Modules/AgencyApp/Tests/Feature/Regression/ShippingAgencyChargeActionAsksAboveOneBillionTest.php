<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Actions\ShippingAgencyChargeAction;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Support\AdminChargeConfirm;

/**
 * Yousef's review (515): the owner's top-up of a shipping agency from the agencies' panel (ShippingAgencyChargeAction) asked the amount typed again
 * above the WALLET's figure (1e12) while every other admin charge of the panel asks above AdminChargeConfirm::CONFIRM_ABOVE (1e9). So one coin above
 * 1e9 got no question from this door: the engine refused it a step later with a bare "not allowed". The door asks above 1e9 now, with the
 * confirmation's own words, and a press that carries the amount typed again goes through.
 */
final class ShippingAgencyChargeActionAsksAboveOneBillionTest extends AgencyRegressionTestCase
{
    private const AT = AdminChargeConfirm::CONFIRM_ABOVE;

    private const ABOVE = AdminChargeConfirm::CONFIRM_ABOVE + 1;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);
    }

    private function signInAsAdministrator(): void
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'qa_ship_confirm_' . uniqid(), 'password' => bcrypt('qa'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $admin = Admin::find($id);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($admin);
    }

    private function agency(): ShippingAgency
    {
        $owner = User::factory()->create(['coin_balance' => 0, 'total_charge_coins' => 0, 'is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $owner->forceFill(['uid' => $owner->id])->save();

        return ShippingAgency::findOrFail($this->insertAgency(['app_owner_id' => $owner->id, 'coins' => 0, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]));
    }

    private function press(ShippingAgency $agency, int $amount, ?string $confirm): ?string
    {
        $payload = ['agencyId' => $agency->id, 'charge_type' => 'increment', 'amount' => (string) $amount, 'admin_note' => 'qa qa qa qa'];
        if ($confirm !== null) {
            $payload['confirm_amount'] = $confirm;
        }

        return (new ShippingAgencyChargeAction())->setAgencyId($agency->id)->handle(new Request($payload))->send()->getData(true)['toastr']['type'] ?? null;
    }

    public function test_a_press_at_one_billion_goes_through_without_the_amount_typed_again(): void
    {
        $this->signInAsAdministrator();
        $agency = $this->agency();

        $this->assertSame('success', $this->press($agency, self::AT, null));
        $this->assertSame(self::AT, (int) $agency->fresh()->coins);
    }

    public function test_a_press_one_coin_above_asks_for_the_amount_again_at_the_door(): void
    {
        $this->signInAsAdministrator();
        $agency = $this->agency();

        try {
            $this->press($agency, self::ABOVE, null);
            $this->fail('the door must ask for confirm_amount above one billion');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('confirm_amount', $e->errors(), 'the question is about confirm_amount, with the confirmation\'s words');
            $this->assertSame(422, $e->status);
        }
        $this->assertSame(0, (int) $agency->fresh()->coins, 'nothing moved');
    }

    public function test_a_press_above_with_the_same_amount_typed_again_goes_through_and_a_wrong_one_does_not(): void
    {
        $this->signInAsAdministrator();
        $agency = $this->agency();

        try {
            $this->press($agency, self::ABOVE, (string) (self::ABOVE - 1));
            $this->fail('a different amount is no confirmation');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('confirm_amount', $e->errors());
        }
        $this->assertSame(0, (int) $agency->fresh()->coins);

        $this->assertSame('success', $this->press($agency, self::ABOVE, (string) self::ABOVE));
        $this->assertSame(self::ABOVE, (int) $agency->fresh()->coins);
    }
}
