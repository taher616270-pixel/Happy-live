<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * #1293: the payment gateways' callback (PaymentTrait::processAgencyPayment) credits a shipping agency through the same registered owner as the
 * coin_logs claim, i.e. through the money engine, and REFUSES (throws, so the whole callback rolls back) a row it cannot credit instead of
 * marking the log paid without its coins.
 */
class ShippingAgencyGatewayCreditTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    private array $agencyIds = [];
    private array $logIds = [];

    protected function tearDown(): void
    {
        if ($this->logIds) {
            DB::table('coin_logs')->whereIn('id', $this->logIds)->delete();
        }
        if ($this->agencyIds) {
            DB::table('agencies')->whereIn('id', $this->agencyIds)->delete();
        }
        parent::tearDown();
    }

    private function agency(int $type, int $coins = 100): int
    {
        return $this->agencyIds[] = DB::table('agencies')->insertGetId([
            'name' => 'CA-' . Str::random(6), 'type' => $type, 'coins' => $coins, 'is_frozen' => 0, 'app_owner_id' => null,
            'deleted_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function log(int $agencyId, int $coins): CoinLog
    {
        $log = CoinLog::create(['obtained_coins' => $coins, 'user_id' => $agencyId, 'user_type' => ShippingAgency::class, 'method' => 'opay', 'status' => 0, 'trx' => 'ca-' . Str::random(12)]);
        $this->logIds[] = $log->id;

        return $log;
    }

    private function coins(int $id): int
    {
        return (int) DB::table('agencies')->where('id', $id)->value('coins');
    }

    public function test_the_gateway_trait_credits_through_the_engine_and_refuses_a_row_it_cannot_credit(): void
    {
        $this->needs(['agencies', 'coin_logs']);
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }

        $host = $this->agency(1, 100);
        $ship = $this->agency(2, 100);
        $probe = new class {
            use \Modules\PaymentGateways\Traits\PaymentTrait;

            public function run(ShippingAgency $a, CoinLog $l): void
            {
                $this->processAgencyPayment($a, $l);
            }
        };

        // a live shipping agency: credited by the engine
        $shipOwner = ShippingAgency::query()->findOrFail($ship);
        DB::transaction(fn () => $probe->run($shipOwner, $this->log($ship, 70)));
        $this->assertSame(170, $this->coins($ship));

        // a model that points at a host row: the trait refuses (the whole callback rolls back), nothing is written
        $decoy = (new ShippingAgency())->forceFill(['id' => $host]);
        $decoy->exists = true;
        try {
            DB::transaction(fn () => $probe->run($decoy, $this->log($host, 70)));
            $this->fail('the trait must not swallow a credit that did not happen');
        } catch (\RuntimeException) {
        }
        $this->assertSame(100, $this->coins($host));
    }
}
