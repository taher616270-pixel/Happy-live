<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Modules\PaymentGateways\Support\EarningsTransfer;
use Tests\TestCase;

/**
 * users.earnings_transfer_enabled is 1 while a user's transfers are blocked. A user row that does not carry the column (a server without
 * it, a query that did not select it) used to read as null, "not blocked": every transfer went through. It reads as blocked now.
 */
class ChargeBlockedWithoutTheColumnTest extends TestCase
{
    private function blocked(User $user): bool
    {
        $m = new \ReflectionMethod(ChargeController::class, 'transferBlocked');
        $m->setAccessible(true);

        return $m->invoke(null, $user);
    }

    public function test_a_row_without_the_column_is_blocked_and_a_cleared_flag_is_not(): void
    {
        $this->assertTrue($this->blocked(new User()), 'no column, no answer: blocked');
        $this->assertTrue($this->blocked((new User())->forceFill(['earnings_transfer_enabled' => 1])));
        $this->assertFalse($this->blocked((new User())->forceFill(['earnings_transfer_enabled' => 0])));
    }

    public function test_a_null_flag_is_not_blocked_the_way_the_bd_grid_draws_it_and_one_is(): void
    {
        $this->assertFalse($this->blocked((new User())->forceFill(['earnings_transfer_enabled' => null])), 'NULL is a row nobody suspended (production: 30 BDs read as suspended)');
        $this->assertFalse(\Modules\PaymentGateways\Support\EarningsTransfer::blocked((object) ['earnings_transfer_enabled' => null]), 'a bare row (DB::table) reads the same');
        $this->assertFalse(\Modules\PaymentGateways\Support\EarningsTransfer::blocked((object) ['earnings_transfer_enabled' => '0']));
        $this->assertTrue(\Modules\PaymentGateways\Support\EarningsTransfer::blocked((object) ['earnings_transfer_enabled' => '1']));
        $this->assertTrue(\Modules\PaymentGateways\Support\EarningsTransfer::blocked((object) []), 'a bare row without the column is still blocked');
    }

    public function test_null_an_array_or_a_scalar_is_not_a_user_row_and_reads_as_blocked_not_a_type_error(): void
    {
        $this->assertTrue(EarningsTransfer::blocked(null));
        $this->assertTrue(EarningsTransfer::blocked(['earnings_transfer_enabled' => 0]));
        $this->assertTrue(EarningsTransfer::blocked([]));
        $this->assertTrue(EarningsTransfer::blocked('0'));
    }

    public function test_the_dollar_charge_endpoint_refuses_a_user_whose_row_has_no_column(): void
    {
        $user = new User();
        $request = Request::create('/api/agencies/charge_dollar_for_owner', 'POST');
        $request->setUserResolver(fn () => $user);

        $response = app(ChargeController::class)->ChargeDollarForOwner_to_users($request);

        $this->assertSame(407, $response->getStatusCode());
    }
}
