<?php

namespace Modules\PaymentGateways\Tests\Feature\Ports;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Services\ShippingCoinMovements;
use Modules\Wallet\Services\Charges\CoinMovementSources;
use Tests\TestCase;

/**
 * The other features ask this one through registries (a feature call, the coin-movement feed). A registry answers the default
 * when nobody registered: the dashboard shows an average wallet of 0 and the coin-movement feed lacks the shipping ledger, with
 * no error anywhere. This pins that the registrations exist, are owned by payment_gateways, and answer for real.
 */
class FeatureRegistrationsAreNotSilentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_average_agency_wallet_call_is_registered_and_answers_the_real_average(): void
    {
        $this->assertSame('payment_gateways', FeatureCalls::registered()['earnings.agency_avg_wallet'] ?? null, 'the dashboard would show 0 for ever');

        $ids = [];
        foreach ([10, 30] as $coins) {
            $ids[] = DB::table('agencies')->insertGetId([
                'name' => 'QA-AVG-' . uniqid(), 'type' => 1, 'coins' => $coins, 'is_frozen' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $missing = FeatureCalls::call('earnings.agency_avg_wallet', 'NOBODY-ANSWERED', fn ($q) => $q->whereIn('id', $ids));

        $this->assertNotSame('NOBODY-ANSWERED', $missing, 'nobody registered the call');
        $this->assertEquals(20, $missing);
    }

    public function test_the_country_to_agency_ledger_is_in_the_coin_movement_feed(): void
    {
        $classes = array_map(fn ($s) => $s::class, CoinMovementSources::all());

        $this->assertContains(ShippingCoinMovements::class, $classes, 'the feed of the wallet would lack the sale ledger without an error');
    }
}
