<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use App\Models\Admin;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * #620 / #622. agencies.coins is written by ShippingAgencyCoinsEngine and nowhere else:
 *  - ChargeAction2 trusted the sign of the amount (decrement -50 minted 100 coins), turned an unknown charge_type into a
 *    debit, fell over on a non-number, floored a float product (0.57 x 100 = 56) and wrote `$agency->coins += n; save()`;
 *  - the BD sale of commission floored a float product.
 */
class AgencyCoinsWritersTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireAgencies();

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i620_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'i620', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();
        $actor = Admin::findOrFail($id);
        $this->actingAs($actor, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($actor);
    }

    /** the fixtures write the agencies feature's own tables and columns: without that feature the test says so and skips, it never errors */
    private function requireAgencies(): void
    {
        if (! Schema::hasTable('agencies') || ! Schema::hasTable('agent_earning_withdrawal_requests')
            || ! Schema::hasColumn('agencies', 'Shipping_agency') || ! Schema::hasColumn('agencies', 'app_owner_id')
            || ! Schema::hasColumn('agencies', 'owner_id') || ! Schema::hasColumn('users', 'agency_id')) {
            $this->markTestSkipped('needs the agencies feature (its agencies columns and users.agency_id), which is not installed in this run.');
        }
    }

    private function rate(string $rate): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'withdrawal_rate_user_to_agent'], ['value' => $rate]);
        Cache::forget('withdrawal_rate_user_to_agent');
        Cache::forget('all_settings');
    }

    private function agency(int $coins = 0): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type' => 2, 'Shipping_agency' => 1, 'owner_id' => 0, 'name' => 'I620-' . uniqid(), 'coins' => $coins,
            'country_id' => null, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function coins(int $id): int
    {
        return (int) DB::table('agencies')->where('id', $id)->value('coins');
    }

    private function charges(int $agencyId): int
    {
        return DB::table('charges')->where('user_type', 'agency')->where('user_id', $agencyId)->count();
    }

    /** @return array{0: string, 1: string} toastr type and content */
    private function press(int $agencyId, array $payload): array
    {
        $request = Request::create('/x', 'POST', ['agency_id' => $agencyId, 'admin_note' => 'QA probe: a reason long enough'] + $payload);
        $this->app->instance('request', $request);
        try {
            $response = (new ChargeAction2())->handle($request);
        } catch (\RuntimeException $refused) {
            // the service's refusal: SafeHandleController (#591) turns a plain RuntimeException into this toast
            return ['error', $refused->getMessage()];
        }
        $data = method_exists($response, 'send') ? $response->send()->getData(true) : [];

        return [$data['toastr']['type'] ?? 'none', (string) ($data['toastr']['content'] ?? '')];
    }

    // ---------------------------------------------------------------- ChargeAction2

    /** @return array<string, array{0: array, 1: int}> a payload that must be refused, and the balance the agency starts with */
    public static function brokenPayloads(): array
    {
        return [
            'decrement with a negative amount' => [['charge_type' => 'decrement', 'amount' => -50], 0],
            'increment with a negative amount' => [['charge_type' => 'increment', 'amount' => -50], 100],
            'unknown charge_type' => [['charge_type' => 'foo', 'amount' => 5], 100],
            'missing charge_type' => [['amount' => 5], 100],
            'charge_type as an array' => [['charge_type' => ['increment'], 'amount' => 5], 100],
            'amount abc' => [['charge_type' => 'increment', 'amount' => 'abc'], 100],
            'amount as an array' => [['charge_type' => 'increment', 'amount' => [5]], 100],
            'amount 1e20' => [['charge_type' => 'increment', 'amount' => '1e20'], 0],
            'amount zero' => [['charge_type' => 'increment', 'amount' => 0], 100],
            'amount 0.00' => [['charge_type' => 'increment', 'amount' => '0.00'], 100],
            'amount above the ceiling' => [['charge_type' => 'increment', 'amount' => '1000000001'], 0],
            'three decimals' => [['charge_type' => 'increment', 'amount' => '0.575'], 0],
            'hex' => [['charge_type' => 'increment', 'amount' => '0x10'], 0],
            'padded' => [['charge_type' => 'increment', 'amount' => ' 5'], 0],
            'INF' => [['charge_type' => 'increment', 'amount' => 'INF'], 0],
        ];
    }

    /** @dataProvider brokenPayloads */
    public function test_a_malformed_charge_is_refused_before_anything_is_computed_or_written(array $payload, int $start): void
    {
        $this->rate('2');
        $agency = $this->agency($start);

        [$type] = $this->press($agency, $payload);

        $this->assertSame('error', $type);
        $this->assertSame($start, $this->coins($agency), 'the balance moved');
        $this->assertSame(0, $this->charges($agency), 'a ledger row was written');
    }

    /** @return array<string, array{0: string, 1: string}> a rate that must change nothing, the coin count */
    public static function coinCounts(): array
    {
        return [
            'no rate at all' => ['', '57'],
            'a rate of 100' => ['100', '57'],
            'a rate with decimals' => ['1.15', '1999'],
            'one coin' => ['2', '1'],
        ];
    }

    /** @dataProvider coinCounts */
    public function test_the_coin_count_typed_is_the_coin_count_moved_both_ways(string $rate, string $count): void
    {
        if ($rate !== '') {
            $this->rate($rate);
        }
        $agency = $this->agency(0);

        $this->assertSame('success', $this->press($agency, ['charge_type' => 'increment', 'amount' => $count])[0]);
        $this->assertSame((int) $count, $this->coins($agency));
        $this->assertSame((int) $count, (int) DB::table('charges')->where('user_type', 'agency')->where('user_id', $agency)->value('amount'));

        $this->assertSame('success', $this->press($agency, ['charge_type' => 'decrement', 'amount' => $count])[0]);
        $this->assertSame(0, $this->coins($agency), 'the same count must take back the same coins');
    }

    public function test_the_ledger_row_carries_the_signed_coins_no_dollars_and_the_direction(): void
    {
        $this->rate('2');
        $agency = $this->agency(100);

        $this->press($agency, ['charge_type' => 'decrement', 'amount' => '5']);
        $row = DB::table('charges')->where('user_type', 'agency')->where('user_id', $agency)->first();

        $this->assertSame(-5, (int) $row->amount);
        $this->assertEquals(0.0, (float) $row->usd, 'no price on a coin count');
        $this->assertSame(100, (int) $row->balance_before);
        $this->assertSame(95, $this->coins($agency));
    }

    public function test_a_decrement_below_the_balance_is_refused_under_the_lock(): void
    {
        $this->rate('2');
        $agency = $this->agency(4);

        $this->assertSame('error', $this->press($agency, ['charge_type' => 'decrement', 'amount' => '5'])[0]);

        $this->assertSame(4, $this->coins($agency));
        $this->assertSame(0, $this->charges($agency));
    }

    public function test_the_charge_writes_through_the_lock_not_a_declared_balance(): void
    {
        $this->rate('2');
        $agency = $this->agency(100);
        $locks = 0;
        DB::listen(function ($q) use (&$locks) {
            if (str_contains($q->sql, 'from `agencies`') && str_contains($q->sql, 'for update')) {
                $locks++;
            }
        });

        $this->press($agency, ['charge_type' => 'increment', 'amount' => '5']);

        $this->assertGreaterThanOrEqual(1, $locks, 'the agency row was written without a lock');
    }

    public function test_a_decrement_below_the_balance_says_so_in_the_panels_words(): void
    {
        $this->rate('2');
        $agency = $this->agency(4);

        [$type, $message] = $this->press($agency, ['charge_type' => 'decrement', 'amount' => '5']);

        $this->assertSame('error', $type);
        $this->assertSame(__('Insufficient agency balance'), $message, 'refused, but for another reason than the balance');
    }

    public function test_a_credit_that_would_pass_the_ceiling_is_refused_by_the_overflow_check_not_by_the_database(): void
    {
        $id = $this->agency(1);

        try {
            DB::transaction(fn () => app(ShippingAgencyCoinsEngine::class)->adjustAgencyCoinsInTransaction($id, ShippingAgencyCoinsEngine::MAX_COINS));
            $this->fail('the credit was accepted');
        } catch (\RuntimeException $e) {
            $this->assertSame(\RuntimeException::class, get_class($e), 'a QueryException means the overflow check did not run');
            $this->assertSame(__('This value is not allowed'), $e->getMessage());
        }
        $this->assertSame(1, $this->coins($id));
    }

    public function test_the_ledger_row_remembers_the_balance_before_in_both_directions_and_for_the_owner_move(): void
    {
        $this->rate('2');
        $agency = $this->agency(40);

        $this->press($agency, ['charge_type' => 'increment', 'amount' => '5']);   // 40 -> 45
        $this->press($agency, ['charge_type' => 'decrement', 'amount' => '2']);   // 45 -> 43
        $rows = DB::table('charges')->where('user_type', 'agency')->where('user_id', $agency)->orderBy('id')->pluck('balance_before')->map(fn ($v) => (int) $v)->all();
        $this->assertSame([40, 45], $rows);

        $charge = app(ShippingAgencyCoinsEngine::class)->ownerAdjustAgency(ShippingAgency::findOrFail($agency), 10, 1);
        $this->assertSame(43, (int) $charge->balance_before);
        $this->assertSame(53, $this->coins($agency));
    }

    // ---------------------------------------------------------------- the engine entry for a caller's own transaction

    public function test_the_engine_credit_does_not_erase_a_debit_that_committed_after_the_model_was_loaded(): void
    {
        $id = $this->agency(100);
        $stale = ShippingAgency::where('id', $id)->first();                 // what the old code held
        DB::table('agencies')->where('id', $id)->decrement('coins', 100);   // a transfer commits in between

        DB::transaction(fn () => app(ShippingAgencyCoinsEngine::class)->adjustAgencyCoinsInTransaction($id, 50));

        $this->assertSame(50, $this->coins($id), '100 - 100 + 50');
        $this->assertSame(100, (int) $stale->coins, 'the stale model is untouched evidence of the old shape');
    }

    public function test_the_engine_step_never_moves_a_host_agency_or_a_deleted_one(): void
    {
        $host = $this->hostAgency(100);
        $deleted = $this->agency(100);
        DB::table('agencies')->where('id', $deleted)->update(['deleted_at' => now()]);

        foreach ([$host, $deleted] as $id) {
            try {
                DB::transaction(fn () => app(ShippingAgencyCoinsEngine::class)->adjustAgencyCoinsInTransaction($id, 50));
                $this->fail("agency {$id} was credited");
            } catch (\Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException) {
                // expected
            }
            $this->assertSame(100, $this->coins($id), 'nothing was written');
        }
    }

    public function test_the_host_step_credits_a_live_host_agency_and_never_a_shipping_or_a_deleted_one(): void
    {
        $host = $this->hostAgency(100);
        $shipping = $this->agency(100);
        $deletedHost = $this->hostAgency(100);
        DB::table('agencies')->where('id', $deletedHost)->update(['deleted_at' => now()]);
        $engine = app(ShippingAgencyCoinsEngine::class);

        $this->assertSame(100, DB::transaction(fn () => $engine->adjustHostAgencyCoinsInTransaction($host, 50)), 'the balance before');
        $this->assertSame(150, $this->coins($host));

        foreach ([$shipping, $deletedHost] as $id) {
            try {
                DB::transaction(fn () => $engine->adjustHostAgencyCoinsInTransaction($id, 50));
                $this->fail("agency {$id} was credited");
            } catch (\Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException) {
                // expected
            }
            $this->assertSame(100, $this->coins($id), 'nothing was written');
        }
    }

    public function test_the_engine_credit_refuses_outside_a_transaction_and_below_zero(): void
    {
        $id = $this->agency(10);
        DB::rollBack(); // leave the test's own transaction: this method must not be usable without one
        try {
            $this->expectException(\LogicException::class);
            app(ShippingAgencyCoinsEngine::class)->adjustAgencyCoinsInTransaction($id, 5);
        } finally {
            DB::beginTransaction();
        }
    }

    public function test_the_host_step_refuses_outside_a_transaction_in_its_own_words(): void
    {
        $id = $this->hostAgency(10);
        DB::rollBack(); // leave the test's own transaction
        try {
            app(ShippingAgencyCoinsEngine::class)->adjustHostAgencyCoinsInTransaction($id, 5);
            $this->fail('the host step wrote outside a transaction');
        } catch (\LogicException $e) {
            // the lower lock helper throws a LogicException too: the step's own guard is the one with its own name
            $this->assertStringContainsString('adjustHostAgencyCoinsInTransaction must run inside a transaction', $e->getMessage());
        } finally {
            DB::beginTransaction();
        }
    }

    public function test_the_engine_credit_will_not_take_an_agency_below_zero(): void
    {
        $id = $this->agency(10);

        $this->expectException(\RuntimeException::class);
        DB::transaction(fn () => app(ShippingAgencyCoinsEngine::class)->adjustAgencyCoinsInTransaction($id, -11));
    }

    /** a host agency (type 1, with an owner to notify) */
    private function hostAgency(int $coins): int
    {
        // the host step settles through the agencies feature's wallet: with that feature closed it refuses, which is not what these tests ask
        if (! \Modules\PaymentGateways\Support\HostAgencyWallet::canSettle()) {
            $this->markTestSkipped('needs the agencies feature (its wallet), which is not installed in this run.');
        }

        $agency = $this->agency($coins);
        DB::table('agencies')->where('id', $agency)->update([
            'type' => 1, 'Shipping_agency' => 0,
            'app_owner_id' => (int) DB::table('users')->insertGetId(['name' => 'o620', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]),
        ]);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['name' => 'x'], 200)]);

        return $agency;
    }
}
