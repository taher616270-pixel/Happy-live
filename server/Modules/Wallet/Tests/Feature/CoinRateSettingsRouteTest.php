<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\CoinRate;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The price of the coin on the wallet's settings page: platform administrators only, typed twice, lowering allowed with a text warning.
 */
final class CoinRateSettingsRouteTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    private function postRate(array $body)
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/wallet-settings/coin-rate', $body);
    }

    public function test_an_employee_without_the_platform_grant_cannot_change_the_price(): void
    {
        $before = (new CoinRate())->current();
        $roleSlug = 'qa-coin-rate-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        $employee = (int) DB::table('admin_users')->insertGetId([
            'email' => $roleSlug, 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $employee, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'edit-banner', 'slug' => 'edit-banner-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        $this->actingAs(Admin::findOrFail($employee), 'admin');
        $this->postRate(['coin_rate' => '1', 'coin_rate_confirm' => '1'])->assertForbidden();

        $this->assertSame($before, (new CoinRate())->current());
    }

    public function test_a_platform_administrator_sets_it_typed_twice_and_is_warned_when_lowering(): void
    {
        $this->logInPanelAdministrator();

        $this->postRate(['coin_rate' => '12000', 'coin_rate_confirm' => '12000'])->assertOk()->assertJson(['status' => true, 'coin_rate' => 12000, 'lowered' => false]);
        $this->postRate(['coin_rate' => '9000', 'coin_rate_confirm' => '9001'])->assertStatus(422);
        $this->assertSame(12000, (new CoinRate())->current(), 'a wrong confirmation changed nothing');
        $this->postRate(['coin_rate' => '1.5', 'coin_rate_confirm' => '1.5'])->assertStatus(422);
        $this->postRate(['coin_rate' => '5000', 'coin_rate_confirm' => '5000'])->assertOk()->assertJson(['lowered' => true])->assertJsonPath('warning', __('wallet::wallet.coin_rate_lowered'));
        $this->assertSame(5000, (new CoinRate())->current());
    }

    public function test_the_wallet_tab_shows_the_price_and_its_history(): void
    {
        (new CoinRate())->change(6543, '6543', 1);
        $this->logInPanelAdministrator();

        $html = view('wallet::settings.wallet')->render();

        $this->assertStringContainsString('id="coin_rate"', $html);
        $this->assertStringContainsString('value="6543"', $html);
        $this->assertStringContainsString('id="coin_rate_confirm"', $html);
        $this->assertStringContainsString('wallet-settings/coin-rate', str_replace('\/', '/', $html));
    }
}
