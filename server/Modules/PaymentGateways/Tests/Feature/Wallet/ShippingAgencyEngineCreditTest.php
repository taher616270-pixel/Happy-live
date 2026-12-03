<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine as Engine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * #1293: the purchase credit of a shipping agency has ONE writer, ShippingAgencyCoinsEngine::creditShippingAgencyCoinsInTransaction.
 * Adversarial conditions of adam, on the engine itself:
 *   - a host agency (type = 1) behind the id, or a soft-deleted shipping agency, is "not found" and is never touched;
 *   - a zero, a negative, MAX_COINS + 1 and an overflowing credit are refused and change nothing;
 *   - outside a transaction it throws (the row lock would be released at once);
 *   - two REAL processes crediting past the ceiling land one and refuse one (the lock is on the read the bound is checked on).
 * No DatabaseTransactions: the race needs committed rows, so every test removes what it created.
 */
class ShippingAgencyEngineCreditTest extends TestCase
{
    private array $agencyIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
    }

    protected function tearDown(): void
    {
        if ($this->agencyIds) {
            DB::table('agencies')->whereIn('id', $this->agencyIds)->delete();
        }
        parent::tearDown();
    }

    private function agency(int $type, int $coins = 100, bool $deleted = false): int
    {
        $id = DB::table('agencies')->insertGetId([
            'name' => 'CA-' . Str::random(6), 'type' => $type, 'coins' => $coins, 'is_frozen' => 0, 'app_owner_id' => null,
            'deleted_at' => $deleted ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->agencyIds[] = $id;
    }

    private function coins(int $id): int
    {
        return (int) DB::table('agencies')->where('id', $id)->value('coins');
    }

    public function test_a_host_agency_is_never_credited_by_the_engine(): void
    {
        $host = $this->agency(1, 100);

        try {
            DB::transaction(fn () => app(Engine::class)->creditShippingAgencyCoinsInTransaction($host, 50));
            $this->fail('a host agency must not be credited');
        } catch (CoinsRowNotFoundException) {
        }
        $this->assertSame(100, $this->coins($host));
    }

    public function test_a_soft_deleted_shipping_agency_is_not_found_by_the_engine(): void
    {
        $gone = $this->agency(2, 100, deleted: true);

        try {
            DB::transaction(fn () => app(Engine::class)->creditShippingAgencyCoinsInTransaction($gone, 50));
            $this->fail('a deleted agency must not be credited');
        } catch (CoinsRowNotFoundException) {
        }
        $this->assertSame(100, $this->coins($gone));
    }

    public function test_values_that_are_not_a_positive_amount_inside_the_bound_are_refused_and_change_nothing(): void
    {
        $agency = $this->agency(2, 100);
        $engine = app(Engine::class);

        foreach ([0, -5, Engine::MAX_COINS + 1] as $bad) {
            try {
                DB::transaction(fn () => $engine->creditShippingAgencyCoinsInTransaction($agency, $bad));
                $this->fail("{$bad} must be refused");
            } catch (\RuntimeException $e) {
                $this->assertNotInstanceOf(CoinsRowNotFoundException::class, $e);
            }
            $this->assertSame(100, $this->coins($agency), "{$bad} changed the balance");
        }

        // overflow on the LOCKED balance
        DB::table('agencies')->where('id', $agency)->update(['coins' => Engine::MAX_COINS - 5]);
        try {
            DB::transaction(fn () => $engine->creditShippingAgencyCoinsInTransaction($agency, 10));
            $this->fail('an overflowing credit must be refused');
        } catch (\RuntimeException) {
        }
        $this->assertSame(Engine::MAX_COINS - 5, $this->coins($agency));
    }

    public function test_a_valid_credit_adds_and_answers_the_balance_before(): void
    {
        $agency = $this->agency(2, 100);

        $before = DB::transaction(fn () => app(Engine::class)->creditShippingAgencyCoinsInTransaction($agency, 25));

        $this->assertSame(100, $before);
        $this->assertSame(125, $this->coins($agency));
    }

    public function test_the_credit_outside_a_transaction_throws(): void
    {
        $agency = $this->agency(2, 100);

        $this->assertSame(0, DB::transactionLevel());
        $this->expectException(\LogicException::class);
        try {
            app(Engine::class)->creditShippingAgencyCoinsInTransaction($agency, 10);
        } finally {
            $this->assertSame(100, $this->coins($agency));
        }
    }

    public function test_two_real_processes_crediting_past_the_ceiling_land_one_and_refuse_one(): void
    {
        $worker = base_path('Modules/PaymentGateways/Tests/Support/shipping_agency_engine_credit_worker.php');

        for ($round = 0; $round < 4; $round++) {
            $agency = $this->agency(2, 100);
            DB::table('agencies')->where('id', $agency)->update(['coins' => Engine::MAX_COINS - 15]);
            $args = [$agency, 10];

            $r = TwoProcessRace::run($worker, $args, $args, 1, ['ready' => true])[0];
            $out = [trim($r['a']['out']), trim($r['b']['out'])];
            $msg = 'round ' . $round . ': ' . json_encode([$out, $r['a']['stderr'] ?? '', $r['b']['stderr'] ?? '']);

            $this->assertSame(1, count(array_filter($out, fn ($o) => $o === 'OK')), $msg);
            $this->assertSame(1, count(array_filter($out, fn ($o) => $o === 'REFUSED')), $msg);
            $this->assertSame(Engine::MAX_COINS - 5, $this->coins($agency), 'the ceiling was crossed. ' . $msg);
        }
    }
}
