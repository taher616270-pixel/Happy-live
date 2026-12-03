<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Modules\PaymentGateways\Entities\ChargeValue;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Entities\PaymentGateway;
use Modules\PaymentGateways\Providers\ChargingAgentsServiceProvider;
use Modules\PaymentGateways\Providers\PaymentGatewaysServiceProvider;
use Tests\TestCase;

/**
 * W5-1 patch 85: the charging screens' entries in the panel's shared executors come from the payment provider, not from the
 * base lists, with the exact values they had in HandleActionPolicy.
 */
final class GatewaysHandleActionsTest extends TestCase
{
    private const DELETE = [
        ChargeValue::class => 'charge',
        Coin::class => 'coins',
        PaymentCoin::class => [
            'payment-coin' => ['package_type' => ['in' => ['user']]],
            'shipping-agency-payment-coin' => ['package_type' => ['in' => ['shipping_agency']]],
        ],
    ];

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    public function test_the_provider_registers_the_actions_and_deletes_with_their_old_values(): void
    {
        HandleActionRegistry::flush();
        PaymentGatewaysServiceProvider::registerHandleActions();

        foreach ([ChargeAction2::class, UsersChargeAction::class] as $action) {
            $this->assertSame('payment_gateways', HandleActionRegistry::listedBy('actions', $action), $action);
            $this->assertSame(['models' => null, 'permissions' => null], HandleActionPolicy::actions()[$action], $action);
        }

        foreach (self::DELETE as $model => $owner) {
            $this->assertSame('payment_gateways', HandleActionRegistry::listedBy('deletePermissions', $model), $model);
            $this->assertSame($owner, HandleActionPolicy::deletePermissions()[$model], $model);
        }
    }

    public function test_the_base_lists_no_longer_hold_them(): void
    {
        foreach ([ChargeAction2::class, UsersChargeAction::class] as $action) {
            $this->assertArrayNotHasKey($action, HandleActionPolicy::ACTIONS, $action);
        }
        foreach (array_keys(self::DELETE) as $model) {
            $this->assertArrayNotHasKey($model, HandleActionPolicy::DELETE_PERMISSIONS, $model);
        }
    }

    public function test_without_the_feature_the_entries_are_not_in_the_assembled_lists(): void
    {
        HandleActionRegistry::flush();

        foreach ([ChargeAction2::class, UsersChargeAction::class] as $action) {
            $this->assertArrayNotHasKey($action, HandleActionPolicy::actions(), $action);
        }
        foreach (array_keys(self::DELETE) as $model) {
            $this->assertArrayNotHasKey($model, HandleActionPolicy::deletePermissions(), $model);
        }
    }

    public function test_registering_twice_in_one_process_does_not_throw(): void
    {
        HandleActionRegistry::flush();
        PaymentGatewaysServiceProvider::registerHandleActions();
        PaymentGatewaysServiceProvider::registerHandleActions();

        $this->assertSame('payment_gateways', HandleActionRegistry::listedBy('actions', ChargeAction2::class));
    }

    public function test_the_charge_agency_addon_owns_the_delete_of_the_payout_methods(): void
    {
        HandleActionRegistry::flush();
        $this->assertArrayNotHasKey(PaymentGateway::class, HandleActionPolicy::deletePermissions());

        ChargingAgentsServiceProvider::registerHandleActions();

        $this->assertSame('payment_gateways', HandleActionRegistry::listedBy('deletePermissions', PaymentGateway::class));
        $this->assertSame('agency-manger-setting', HandleActionPolicy::deletePermissions()[PaymentGateway::class]);
        $this->assertArrayNotHasKey(PaymentGateway::class, HandleActionPolicy::DELETE_PERMISSIONS);
    }
}
