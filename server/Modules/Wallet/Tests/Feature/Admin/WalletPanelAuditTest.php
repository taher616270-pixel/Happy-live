<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The panel audit of 2026-11-08 (khaled): the wallet has a section of its own in the menu, its users-settings page is no longer empty, the
 * company wallets and the coin report cards read in Arabic.
 */
class WalletPanelAuditTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // another test of the run may have loaded an old translation of a key: read the files again
        app('translator')->setLoaded([]);
    }

    /** @param list<string> $permissions */
    private function staffWith(array $permissions): Admin
    {
        $tag = 'qa-staff-' . uniqid();
        $adminId = DB::table('admin_users')->insertGetId(['email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = DB::table('admin_roles')->insertGetId(['name' => $tag, 'slug' => $tag, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($adminId);
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true);
    }

    public function test_the_wallet_has_a_menu_section_with_the_earnings_page_and_its_settings_last(): void
    {
        $menu = $this->manifest()['slots']['panel_menu'];

        $this->assertCount(1, $menu);
        $this->assertSame('Wallet', $menu[0]['title']);
        $this->assertNotEmpty($menu[0]['icon']);
        $uris = array_column($menu[0]['children'], 'uri');
        $this->assertSame(['app-earned', 'wallet-settings'], $uris, 'the company wallets, the balance correction page and the coin reports are not menu items any more');
        $paths = array_column($this->manifest()['slots']['panel_screens'], 'path');
        foreach ($uris as $uri) {
            $this->assertContains($uri, $paths, "{$uri} is a screen of the wallet");
        }
        foreach ($menu[0]['children'] as $child) {
            $this->assertTrue(! empty($child['permission']) || ($child['platform_only'] ?? false) === true, "{$child['uri']} has a permission or is platform_only");
        }
    }

    public function test_every_menu_title_has_an_arabic_text(): void
    {
        // the base owns the key "Wallet" (BaseKeysHaveOneDefinerTest): the wallet's own file holds the rest
        $ar = json_decode((string) file_get_contents(base_path('Modules/Wallet/Resources/lang/ar.json')), true)
            + json_decode((string) file_get_contents(base_path('resources/lang/ar.json')), true);
        $menu = $this->manifest()['slots']['panel_menu'][0];

        foreach (array_merge([$menu['title']], array_column($menu['children'], 'title')) as $title) {
            $this->assertArrayHasKey($title, $ar, $title);
            $this->assertNotSame($title, $ar[$title], $title);
        }
    }

    public function test_the_coin_report_cards_have_no_english_words_in_arabic(): void
    {
        $ar = json_decode((string) file_get_contents(base_path('Modules/Wallet/Resources/lang/ar.json')), true);

        foreach (['total_win', 'total_lose', 'total_cost', 'difference'] as $key) {
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', $ar[$key], $key);
        }
    }

    public function test_every_class_the_wallets_screens_name_exists_and_the_earnings_switch_is_not_among_them(): void
    {
        $manifest = $this->manifest();
        $classes = [];
        foreach ($manifest['slots']['panel_screens'] as $screen) {
            $classes[] = $screen['controller'];
            foreach ($screen['actions'] ?? [] as $action) {
                $classes[] = $action;
            }
        }

        foreach ($classes as $class) {
            $this->assertTrue(class_exists($class), "{$class} is named by a screen of the wallet but does not exist");
        }
        $this->assertStringNotContainsString('ChargeSwitchAction', (string) file_get_contents(base_path('Modules/Wallet/feature.json')));
    }

    public function test_the_retired_screens_and_their_permissions_are_gone_and_the_new_ones_are_declared(): void
    {
        $keys = array_column($this->manifest()['slots']['panel_permissions'], 'key');
        $paths = array_column($this->manifest()['slots']['panel_screens'], 'path');

        foreach (['browse-app-wallet', 'transfer-switch-app-wallet', 'browse-user-setting', 'create-user-setting'] as $gone) {
            $this->assertNotContains($gone, $keys, $gone);
        }
        foreach (['core-wallets', 'core-wallet-transactions', 'users-settings', 'user-wallets', 'wallet-transactions'] as $gone) {
            $this->assertNotContains($gone, $paths, $gone);
        }
        $this->assertContains('browse-core-wallet-transactions', $keys, 'the profile wallet tab and the dashboard wallet log still ask for it');
        $this->assertContains('wallet.deduct-user-balance', $keys);
        $this->assertContains('browse-app-earned', $keys);
    }

    public function test_the_planted_settings_row_is_last_and_only_a_platform_administrator_opens_the_page(): void
    {
        $section = DB::table('admin_menu')->where('title', 'Wallet')->whereNull('uri')->where('parent_id', 0)->value('id');
        if (! $section) {
            $this->markTestSkipped('the wallet section is not planted in this database');
        }
        $row = DB::table('admin_menu')->where('parent_id', $section)->orderBy('order')->orderBy('id')->get()->last();
        $this->assertSame('wallet-settings', $row->uri, 'the planted menu row (admin_menu, not feature.json) ends with the settings page');
        // the page prices every coin and freezes the wallets: the row is the platform administrator's alone. Whoever holds the old `wallet.settings` slug neither sees it nor opens the page
        $item = (array) $row + ['roles' => []];
        $holder = $this->staffWith(['wallet.settings']);
        $this->assertFalse(\App\Services\Admin\MenuVisibility::canSee($holder, $item), 'a holder of wallet.settings does not see the row');
        $this->actingAs($holder, 'admin')->get('/admin/wallet-settings')->assertForbidden();

        $platform = $this->staffWith(['*']);
        $this->assertTrue(\App\Services\Admin\MenuVisibility::canSee($platform, $item), 'the platform administrator sees the row');
        $this->actingAs($platform, 'admin')->get('/admin/wallet-settings')->assertOk();
    }
}
