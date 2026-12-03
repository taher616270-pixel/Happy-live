<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Gateways;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Tests\TestCase;

/**
 * The features that rank or reward chargers ask the payment gateways feature whether a charger sells coins on
 * (payments.is_charge_reseller, payments.exclude_charge_resellers); ids are users.id.
 */
final class ChargeResellersCallTest extends TestCase
{
    use DatabaseTransactions;

    private function reseller(User $owner): void
    {
        ShippingAgency::forceCreate(['name' => 'QA reseller ' . $owner->id, 'app_owner_id' => $owner->id, 'status' => 1, 'coins' => 0]);
    }

    public function test_the_feature_owns_both_names(): void
    {
        $this->assertTrue(FeatureCalls::has('payments.is_charge_reseller'));
        $this->assertTrue(FeatureCalls::has('payments.exclude_charge_resellers'));
        $this->assertSame('payment_gateways', FeatureCalls::registered()['payments.is_charge_reseller'] ?? null);
    }

    public function test_a_reseller_is_known_by_the_small_id_and_nobody_else_is(): void
    {
        $reseller = User::factory()->create();
        $plain = User::factory()->create();
        $this->reseller($reseller);

        $this->assertTrue(FeatureCalls::call('payments.is_charge_reseller', null, $reseller->id));
        $this->assertFalse(FeatureCalls::call('payments.is_charge_reseller', null, $plain->id));
        $this->assertFalse(FeatureCalls::call('payments.is_charge_reseller', null, 0));
        $this->assertFalse(FeatureCalls::call('payments.is_charge_reseller', null, (int) $reseller->uid), 'the shown uid is not an id to act on');
    }

    public function test_exclusion_keeps_the_order_and_drops_only_the_resellers(): void
    {
        [$a, $b, $c] = [User::factory()->create(), User::factory()->create(), User::factory()->create()];
        $this->reseller($b);

        $this->assertSame([$c->id, $a->id], FeatureCalls::call('payments.exclude_charge_resellers', null, [$c->id, $b->id, (string) $a->id, $c->id, 0]));
        $this->assertSame([], FeatureCalls::call('payments.exclude_charge_resellers', null, []));
    }
}
