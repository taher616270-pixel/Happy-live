<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 11-18: the Wallet and Conversion tabs belong to the wallet (its settings page in its own menu section), not to the general settings.
 */
class WalletSettingsPageTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    public function test_the_page_draws_both_tabs_and_the_conversion_one_opens_by_its_name(): void
    {
        $this->logInPanelAdministrator();

        $wallet = (string) $this->get('/admin/wallet-settings')->assertOk()->getContent();
        $this->assertStringContainsString('id="walletFreezeAll"', $wallet);
        $this->assertStringContainsString('tab=convert', $wallet, 'the strip links the Conversion tab');

        $this->assertStringNotContainsString('current_tab', $wallet, 'the picture form comes back to this page, not to the general settings');

        $convert = (string) $this->get('/admin/wallet-settings?tab=convert')->assertOk()->getContent();
        $this->assertStringContainsString('id="walletConvertSettings"', $convert);
        $this->assertStringContainsString('data-destination="self"', $convert);
    }

    public function test_each_card_that_saves_by_itself_ends_in_the_kit_save_bar_and_the_arabic_title_is_not_half_english(): void
    {
        $this->logInPanelAdministrator();

        $convert = (string) $this->get('/admin/wallet-settings?tab=convert')->assertOk()->getContent();
        $this->assertStringContainsString('id="convertRatesForm"', $convert);
        $this->assertStringContainsString('data-savebar', $convert, 'the conversion card saves with the kit save bar');
        $this->assertStringNotContainsString('id="convertRatesSave"', $convert);

        $wallet = (string) $this->get('/admin/wallet-settings')->assertOk()->getContent();
        $this->assertStringContainsString('id="coinRateForm"', $wallet);
        $this->assertGreaterThanOrEqual(2, substr_count($wallet, 'data-savebar'), 'the pictures card and the coin price card each have the save bar');
        $this->assertStringNotContainsString('id="coinRateSave"', $wallet);

        $this->assertSame('ماس المستخدم إلى كوينز', trans('wallet::wallet.convert_diamond', [], 'ar'));
    }

    public function test_the_general_settings_page_has_neither_tab(): void
    {
        $this->assertNull(PanelSlots::get('settings.section', 'wallet'));
        $this->assertNull(PanelSlots::get('settings.section', 'wallet_convert'));

        $this->logInPanelAdministrator();
        $page = (string) $this->get('/admin/settings')->assertOk()->getContent();
        $this->assertStringNotContainsString('walletConvertSettings', $page);
        $this->assertStringNotContainsString('id="walletSettings"', $page);
        $this->assertStringNotContainsString('id="walletFreezeAll"', $page);
    }

    public function test_an_account_that_is_not_the_platform_administrator_is_refused(): void
    {
        $tag = 'qa-ws-' . uniqid();
        $id = (int) DB::table('admin_users')->insertGetId(['email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $pid = DB::table('admin_permissions')->insertGetId(['name' => 'edit-banner', 'slug' => 'edit-banner-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        $this->actingAs(Admin::findOrFail($id), 'admin')->get('/admin/wallet-settings')->assertForbidden();
    }

    public function test_the_settings_item_is_the_last_one_of_the_wallet_menu_section(): void
    {
        $menu = json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true)['slots']['panel_menu'][0];
        $this->assertSame('wallet-settings', end($menu['children'])['uri']);
    }
}
