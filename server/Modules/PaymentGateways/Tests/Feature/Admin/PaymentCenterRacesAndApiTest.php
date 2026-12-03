<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Repositories\CoinRepository;
use Modules\PaymentGateways\Services\GatewayRegistry;
use Modules\PaymentGateways\Support\EloquentCoinPackageCatalog;
use Modules\PaymentGateways\Support\GatewayActivation;
use Modules\PaymentGateways\Support\GatewayDriver;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The edges of the recharge centre rule (a gateway is open only with an open coin package): an activation that crosses the deletion of the
 * last package is counted again after it wrote and closed; a package moved to another gateway judges the gateway it left; the rollback of the
 * agency switches migration takes no grant away; the app's lists carry only what can be bought; the edit page asks for the grant that saves it;
 * a row made on the screen starts closed; the package guard of setStatus and a package with no status.
 */
class PaymentCenterRacesAndApiTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        app('translator')->setLoaded([]);
        Cache::flush();
    }

    private function gateway(string $type, int $status = 0): PaymentCoin
    {
        DB::table('payment_coins')->where('type', $type)->where('package_type', 'user')->delete();

        return PaymentCoin::create(['type' => $type, 'package_type' => 'user', 'title' => $type, 'status' => $status]);
    }

    private function package(PaymentCoin $gateway, ?int $status = 1): Coin
    {
        return Coin::create(['usd' => 1, 'coin' => 1000, 'status' => $status, 'payment_gateway_id' => $gateway->id]);
    }

    private function admin(array $slugs = ['*']): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'qa-race-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA RACE', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        if ($slugs === ['*']) {
            DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        } else {
            $role = $this->adminRoleId('qa-race-' . uniqid());
            DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($slugs as $slug) {
                $perm = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                    ?? DB::table('admin_permissions')->insertGetId(['name' => 'QA ' . $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        Admin::flushAllCachedPermissions();

        return Admin::find($id);
    }

    private function storeStripeKeys(): void
    {
        foreach (['stripe_secret_key' => 'sk_live_FIXTURE0101', 'stripe_webhook_secret' => 'whsec_FIXTURE0102'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    public function test_an_activation_that_crosses_the_deletion_of_the_last_package_ends_closed_on_the_form_path(): void
    {
        $gateway = $this->gateway('strip', 0);
        $this->storeStripeKeys();
        $this->package($gateway);
        // between the form's check and its write the last package goes away (a raw delete: no event closes anything)
        PaymentCoin::saving(function (PaymentCoin $row) use ($gateway) {
            if ($row->id === $gateway->id && (int) $row->status === 1) {
                DB::table('coins')->where('payment_gateway_id', $gateway->id)->delete();
            }
        });

        $this->actingAs($this->admin(), 'admin')->putJson('/admin/payment-coins/' . $gateway->id, ['title' => $gateway->title, 'status' => 'on']);

        $this->assertSame(0, (int) $gateway->fresh()->status, 'open on no package: the count after the write closed it');
    }

    public function test_an_activation_that_crosses_the_deletion_of_the_last_package_ends_closed_on_the_settings_path(): void
    {
        $gateway = $this->gateway('strip', 0);
        $this->package($gateway);
        PaymentCoin::saving(function (PaymentCoin $row) use ($gateway) {
            if ($row->id === $gateway->id && (int) $row->status === 1) {
                DB::table('coins')->where('payment_gateway_id', $gateway->id)->delete();
            }
        });

        (new EloquentCoinPackageCatalog())->setStatus($gateway->id, 1);

        $this->assertSame(0, (int) $gateway->fresh()->status);
    }

    public function test_setStatus_refuses_to_open_a_gateway_with_no_package(): void
    {
        $gateway = $this->gateway('strip', 0);

        (new EloquentCoinPackageCatalog())->setStatus($gateway->id, 1);

        $this->assertSame(0, (int) $gateway->fresh()->status, 'the last guard holds');
    }

    public function test_a_package_with_no_status_counts_as_open(): void
    {
        $gateway = $this->gateway('strip', 0);
        $coin = $this->package($gateway);
        DB::table('coins')->where('id', $coin->id)->update(['status' => null]);

        $this->assertSame(1, GatewayActivation::openPackages($gateway->id), 'a package that was never switched off is sold');
    }

    public function test_moving_the_last_package_to_another_gateway_closes_the_gateway_it_left(): void
    {
        $from = $this->gateway('strip', 1);
        $to = $this->gateway('paypal', 0);
        $coin = $this->package($from);

        $coin->update(['payment_gateway_id' => $to->id]);

        $this->assertSame(0, (int) $from->fresh()->status, 'the gateway the package left has none now');
    }

    public function test_the_agency_switches_rollback_takes_no_permission_or_grant_away(): void
    {
        $migration = require glob(base_path('Modules/PaymentGateways/Database/Migrations/*row_switches_have_their_own_permissions.php'))[0];
        $migration->up();
        $ids = DB::table('admin_permissions')->whereIn('slug', ['switch-status-charge-agency', 'switch-trusted-charge-agency'])->pluck('id');
        $this->assertCount(2, $ids);
        $role = $this->adminRoleId('qa-down-' . uniqid());
        foreach ($ids as $id) {
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        $migration->down();

        $this->assertSame(2, DB::table('admin_permissions')->whereIn('id', $ids)->count(), 'the permissions stay');
        $this->assertSame(2, DB::table('admin_role_permissions')->where('role_id', $role)->count(), 'the grants stay');
    }

    public function test_the_app_coin_list_carries_only_sold_packages_of_open_gateways(): void
    {
        $open = $this->gateway('strip', 1);
        $closed = $this->gateway('paypal', 0);
        $sold = $this->package($open);
        $off = $this->package($open, 0);
        $ofClosed = $this->package($closed);

        $ids = (new CoinRepository())->allCoins()->pluck('id')->all();

        $this->assertContains($sold->id, $ids);
        $this->assertNotContains($off->id, $ids, 'a package switched off is not sold');
        $this->assertNotContains($ofClosed->id, $ids, 'a package of a closed gateway is not sold');
    }

    public function test_the_app_offer_leaves_out_an_open_gateway_that_has_no_package(): void
    {
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Sanctum::actingAs(User::factory()->create(['coin_balance' => 0]));
        foreach (['zz_with_pack', 'zz_without_pack'] as $type) {
            $driver = new class($type) extends GatewayDriver {
                public function __construct(private string $kind) {}

                public function type(): string { return $this->kind; }

                public function addon(): string { return 'payment_gateways'; }
            };
            $this->app->make(GatewayRegistry::class)->register($driver);
        }
        $with = $this->gateway('zz_with_pack', 1);
        $this->package($with);
        $this->gateway('zz_without_pack', 1);

        $types = collect($this->getJson('/api/coins/payment')->assertOk()->json('data'))->pluck('type')->all();

        $this->assertContains('zz_with_pack', $types);
        $this->assertNotContains('zz_without_pack', $types, 'an open gateway with coins: [] is not offered');
    }

    public function test_the_edit_page_asks_for_the_grant_that_saves_it(): void
    {
        $gateway = $this->gateway('strip', 0);
        $operator = ['browse-payment-coin', 'show-payment-coin', 'edit-payment-coin', 'edit-settings'];

        // an operator that holds both opens the page
        $this->actingAs($this->admin($operator), 'admin')->get('/admin/payment-coins/' . $gateway->id . '/edit')->assertOk();

        // a denial ends the request with exit() inside Pjax (it would end phpunit too), so the refusal is read from the code: the page asks for
        // edit-settings, the grant of the route that saves it, besides this screen's edit grant
        $screen = (string) file_get_contents(base_path('Modules/PaymentGateways/Admin/Controllers/Concerns/PaymentCoinPackageScreen.php'));
        $this->assertStringContainsString("Permission::check('edit-settings')", $screen);
        $this->assertTrue((new \Modules\PaymentGateways\Admin\Controllers\PaymentCoinController())->permission_name === 'payment-coin');
    }

    public function test_a_row_made_on_the_screen_starts_closed(): void
    {
        $this->actingAs($this->admin(), 'admin')->post('/admin/payment-coins', ['title' => 'QA-RACE-NEW-' . uniqid(), 'status' => 'on']);

        $row = PaymentCoin::where('title', 'like', 'QA-RACE-NEW-%')->first();
        $this->assertNotNull($row);
        $this->assertSame(0, (int) $row->status, 'no type and no package: it cannot start open');
    }
}
