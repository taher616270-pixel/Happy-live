<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\HeldOrderDelivery;
use Modules\Wallet\Entities\CoinLog;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Tracker 126 (Mariam, money P2): an open charge order of a shipping agency, the agency deleted, then the payment is confirmed (Stripe paid).
 * Before: 404, the order stays status 0 with no reason, no coin, no ledger line, not on any screen: the payer lost the money unseen.
 * Now: the same 404 and status 0 and not one coin moved, but the order says pending_reason = owner_missing and is on the held orders screen
 * (refund it at the bank or deliver it by hand); the critical log stays.
 */
final class PaidOrderOfMissingOwnerIsHeldTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('settings')->updateOrInsert(['key' => 'stripe_secret_key'], ['value' => 'sk_test_fixture_missing_owner', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();

        ApiRequestor::setHttpClient(new class implements ClientInterface {
            public function request($method, $absUrl, $headers, $params, $hasFile)
            {
                return [json_encode([
                    'id' => 'cs_test_missing_owner', 'object' => 'checkout.session', 'payment_status' => 'paid', 'amount_total' => 1000, 'currency' => 'usd',
                ]), 200, []];
            }
        });
    }

    private ?\Closure $realSeam = null;

    protected function tearDown(): void
    {
        if ($this->realSeam) {
            \Modules\Wallet\Support\CoinLogOwners::register(ShippingAgency::class, 'agencies', $this->realSeam);
        }
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function openLog(string $ownerType, int $ownerId, int $coins = 700): CoinLog
    {
        return CoinLog::create([
            'obtained_coins' => $coins, 'user_id' => $ownerId, 'user_type' => $ownerType, 'method' => 'strip', 'donor_id' => 0, 'donor_type' => 0,
            'status' => 0, 'trx' => 'miss-' . Str::random(12), 'pid' => 'cs_test_missing_owner', 'paid_usd' => 10,
        ]);
    }

    private function hit(CoinLog $log)
    {
        return $this->get('/payment/payment-success?p_method=strip&trx=' . $log->trx);
    }

    private function deletedAgencyOrder(): array
    {
        $agency = ShippingAgency::withoutEvents(fn () => ShippingAgency::create(['name' => 'miss-' . Str::random(5), 'coins' => 100, 'type' => 2]));
        $log = $this->openLog(ShippingAgency::class, $agency->id);
        $agency->delete();

        return [$agency, $log];
    }

    private function coinsInTheSystem(): int
    {
        return (int) DB::table('users')->sum('coin_balance') + (int) DB::table('agencies')->sum('coins');
    }

    public function test_a_paid_order_of_a_deleted_agency_is_held_with_its_reason_and_no_coin_moves(): void
    {
        [$agency, $log] = $this->deletedAgencyOrder();
        $before = $this->coinsInTheSystem();
        $ledger = DB::table('user_coin_logs')->count();

        $this->hit($log)->assertStatus(404);
        $this->hit($log)->assertStatus(404);

        $fresh = $log->fresh();
        $this->assertSame(0, (int) $fresh->status);
        $this->assertSame(HeldOrderDelivery::REASON_OWNER_MISSING, $fresh->pending_reason);
        $this->assertSame($before, $this->coinsInTheSystem());
        $this->assertSame($ledger, DB::table('user_coin_logs')->count());
        $this->assertSame(0, (int) ShippingAgency::withTrashed()->find($agency->id)->coins);
        $this->assertContains($log->id, HeldOrderDelivery::heldQuery()->pluck('id')->all());
    }

    public function test_the_held_orders_screen_shows_it_with_the_reason(): void
    {
        [, $log] = $this->deletedAgencyOrder();
        $this->hit($log)->assertStatus(404);

        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-miss-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA miss', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId('qa-miss', ['name' => 'QA miss']);
        $permission = DB::table('admin_permissions')->where('slug', 'payment_gateways.deliver-held-orders')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => 'Deliver held', 'slug' => 'payment_gateways.deliver-held-orders', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');

        $html = $this->get('/admin/held-orders')->assertOk()->getContent();

        $this->assertStringContainsString($log->trx, $html);
        $this->assertStringContainsString(__('paymentgateways::admin.held_orders.reason_owner_missing'), $html);
    }

    public function test_pressing_deliver_on_it_while_the_owner_is_still_missing_moves_nothing(): void
    {
        [, $log] = $this->deletedAgencyOrder();
        $this->hit($log)->assertStatus(404);
        $before = $this->coinsInTheSystem();

        $this->assertSame(HeldOrderDelivery::FAILED, app(HeldOrderDelivery::class)->deliver((int) $log->id, null));

        $fresh = $log->fresh();
        $this->assertSame(0, (int) $fresh->status);
        $this->assertSame(HeldOrderDelivery::REASON_OWNER_MISSING, $fresh->pending_reason);
        $this->assertSame($before, $this->coinsInTheSystem());
    }

    public function test_a_zero_coin_order_of_a_live_user_is_not_marked_owner_missing(): void
    {
        $user = User::withoutEvents(fn () => User::create([
            'name' => 'zero-' . Str::random(6), 'email' => Str::uuid() . '@example.test', 'uid' => (string) random_int(1_000_000, 9_999_999), 'coin_balance' => 5,
        ]));
        $log = $this->openLog(User::class, $user->id, 0);

        $this->hit($log)->assertStatus(404);

        $this->assertSame(0, (int) $log->fresh()->status);
        $this->assertNull($log->fresh()->pending_reason);
        $this->assertNotContains($log->id, HeldOrderDelivery::heldQuery()->pluck('id')->all());
    }

    public function test_a_zero_coin_order_of_a_live_agency_is_not_marked_owner_missing(): void
    {
        $agency = ShippingAgency::withoutEvents(fn () => ShippingAgency::create(['name' => 'zero-' . Str::random(5), 'coins' => 100, 'type' => 2]));
        $log = $this->openLog(ShippingAgency::class, $agency->id, 0);

        $this->hit($log)->assertStatus(404);

        $this->assertSame(0, (int) $log->fresh()->status);
        $this->assertNull($log->fresh()->pending_reason);
        $this->assertNotContains($log->id, HeldOrderDelivery::heldQuery()->pluck('id')->all());
        $this->assertSame(100, (int) $agency->fresh()->coins);
    }

    public function test_an_agency_that_is_not_a_charge_agency_is_held_as_owner_missing_by_resolveCoinLogOwner_not_the_seam(): void
    {
        $agency = ShippingAgency::withoutEvents(fn () => ShippingAgency::create(['name' => 'host-' . Str::random(5), 'coins' => 100, 'type' => 1]));
        $log = $this->openLog(ShippingAgency::class, $agency->id, 700);

        $this->hit($log)->assertStatus(404);

        $this->assertSame(HeldOrderDelivery::REASON_OWNER_MISSING, $log->fresh()->pending_reason);
        $this->assertSame(100, (int) $agency->fresh()->coins);
    }

    /** the agency was deleted between the owner read and the locked read inside the seam: the seam answers false for an order of 700 coins, which is an owner problem */
    public function test_a_seam_refusing_a_live_agency_order_with_coins_is_held_as_owner_missing(): void
    {
        $agency = ShippingAgency::withoutEvents(fn () => ShippingAgency::create(['name' => 'race-' . Str::random(5), 'coins' => 100, 'type' => 2]));
        $log = $this->openLog(ShippingAgency::class, $agency->id, 700);
        $this->realSeam = \Modules\Wallet\Support\CoinLogOwners::creditFor($agency);
        $this->assertNotNull($this->realSeam);
        \Modules\Wallet\Support\CoinLogOwners::register(ShippingAgency::class, 'agencies', fn ($owner, $l) => false);
        $before = $this->coinsInTheSystem();

        $this->hit($log)->assertStatus(404);

        $this->assertSame(0, (int) $log->fresh()->status);
        $this->assertSame(HeldOrderDelivery::REASON_OWNER_MISSING, $log->fresh()->pending_reason);
        $this->assertSame($before, $this->coinsInTheSystem());
        $this->assertSame(100, (int) $agency->fresh()->coins);
    }

    public function test_a_paid_order_of_a_deleted_user_is_held_too(): void
    {
        $log = $this->openLog(User::class, 2_000_000_012);

        $this->hit($log)->assertStatus(404);

        $this->assertSame(0, (int) $log->fresh()->status);
        $this->assertSame(HeldOrderDelivery::REASON_OWNER_MISSING, $log->fresh()->pending_reason);
    }
}
