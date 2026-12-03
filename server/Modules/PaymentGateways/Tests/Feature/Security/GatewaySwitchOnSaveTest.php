<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Security;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\PaymentCoin;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The gateway switch of the settings page. A posted 'on' is the value 1 (not a raw string in a boolean column),
 * a value that is not a switch changes nothing, and a page the settings controller refuses (an array value in another key)
 * has not flipped the switch either.
 */
final class GatewaySwitchOnSaveTest extends RegressionTestCase
{
    use \Tests\Concerns\ProvisionsAdminRbac;

    private function gateway(int $status): PaymentCoin
    {
        $gw = PaymentCoin::firstOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'strip', 'status' => 1]);
        // a gateway opens only complete (GatewayActivation): its two keys saved and a package on sale; the switch under test is the only thing missing
        foreach (['stripe_secret_key' => 'sk_live_FIXTURE0006', 'stripe_webhook_secret' => 'whsec_FIXTURE0007'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        \Illuminate\Support\Facades\Cache::flush();
        \Modules\PaymentGateways\Entities\Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $gw->id]);
        $gw->update(['status' => $status]);

        return $gw;
    }

    #[DataProvider('switches')]
    public function test_a_posted_switch_value_is_stored_as_zero_or_one(mixed $posted, int $from, int $expected): void
    {
        $gw = $this->gateway($from);

        \App\Support\SettingsGuard::runOnSave(['payment_getaway_id' => (string) $gw->id, 'is_strip_active' => $posted]);

        $this->assertSame($expected, (int) $gw->fresh()->status, var_export($posted, true));
    }

    public static function switches(): array
    {
        return [
            'one' => ['1', 0, 1], 'zero' => ['0', 1, 0], 'on' => ['on', 0, 1], 'off' => ['off', 1, 0],
            'true' => [true, 0, 1], 'false' => [false, 1, 0], 'int one' => [1, 0, 1], 'int zero' => [0, 1, 0],
            'junk leaves it' => ['zzz', 1, 1], 'junk leaves it closed' => ['zzz', 0, 0],
        ];
    }

    public function test_a_refused_page_does_not_flip_the_switch(): void
    {
        $gw = $this->gateway(1);
        DB::table('settings')->where('key', 'is_strip_active')->delete();
        DB::table('settings')->insert(['key' => 'is_strip_active', 'value' => '1']);
        $this->loginAsPanelAdmin();

        (new \App\Http\Controllers\SettingsController())->update(\Illuminate\Http\Request::create(
            '/app-settings/update',
            'POST',
            ['payment_getaway_id' => (string) $gw->id, 'is_strip_active' => '0', 'zzz_other' => ['x']]
        ));

        $this->assertSame(1, (int) $gw->fresh()->status, 'the gateway stays open');
        $this->assertSame('1', DB::table('settings')->where('key', 'is_strip_active')->value('value'), 'and the setting row agrees');
    }

    private function loginAsPanelAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-k3-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-k3',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }
}
