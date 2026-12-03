<?php

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use Tests\Feature\Payment\ChargerPaymentMethodsExtensionTest;

use App\Http\Controllers\Api\V1\UserController;
use Modules\AgencyApp\Entities\Agency;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentsController;
use Tests\TestCase;

/**
 * The base side of the charging cut (fady-gateways): User no longer carries the payment-methods trait (the charging
 * feature registers User::paymentGateways itself, ChargerPaymentMethodsExtensionTest), and the two charging reads are
 * served by the feature's controller, not by the base UserController. Fails on the parent.
 */
class ChargeBaseCutTest extends TestCase
{
    public function test_user_no_longer_uses_the_payment_methods_trait_but_the_agencies_still_do(): void
    {
        $this->assertFileDoesNotExist(base_path('app/Traits/PaymentGetWayTrait.php'), 'the payment-methods trait is gone from the base');
        $this->assertFalse(method_exists(User::class, 'paymentGateways'), 'User still defines the relation itself');
        foreach ([Agency::class, ShippingAgency::class, User::class] as $model) {
            $this->assertTrue((new $model)->isRelation('paymentGateways'), $model . ' has the payment methods (registered by the charging feature)');
        }
        foreach ([Agency::class, ShippingAgency::class] as $model) {
            $this->assertTrue((new $model)->isRelation('AgencypaymentGateways'), $model . ' lists the payment methods of the agency');
        }
    }

    public function test_the_charging_reads_are_served_by_the_feature_controller(): void
    {
        $routes = Route::getRoutes();
        foreach ([['api/search/charges', 'charges']] as [$uri, $method]) {
            $route = collect($routes->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array('GET', $r->methods(), true));
            $this->assertNotNull($route, "$uri is gone");
            $this->assertSame(ChargeAgentsController::class . '@' . $method, $route->getActionName(), "$uri still points elsewhere");
        }
    }

    public function test_the_base_user_controller_no_longer_has_the_charging_reads(): void
    {
        $this->assertFalse(method_exists(UserController::class, 'charges'));
        $this->assertFalse(method_exists(UserController::class, 'chargerAgency'));
    }
}
