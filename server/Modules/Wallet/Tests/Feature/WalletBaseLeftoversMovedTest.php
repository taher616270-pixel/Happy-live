<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserRowActions;
use App\Helpers\Common;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 2026-10-22: what the base still held that is the wallet's moved into Modules/Wallet and is gone from the base without a trace:
 * the earnings-transfer row button (ChargeSwitchAction), the freeze-all-wallets switch, and the "charge
 * transfer" settings page (a duplicate of Withdrawal Settings, which owns the same five keys). A finance card may also be a bare count.
 */
final class WalletBaseLeftoversMovedTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    private function root(): string
    {
        return dirname(__DIR__, 4);
    }

    public function test_the_charge_transfer_settings_page_is_gone_without_a_trace(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/charge[-_.]transfer/i', $route->uri() . ' ' . $route->getActionName() . ' ' . (string) $route->getName());
        }
        $this->assertFileDoesNotExist($this->root() . '/app/Admin/Controllers/ChargeTransferController.php');
        $this->assertFileDoesNotExist($this->root() . '/resources/views/admin/settings/charge_transfer.blade.php');

        $hits = [];
        foreach (['app', 'config', 'database', 'resources/views', 'routes', 'Modules', 'tests/baselines'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! preg_match('/\.(php|json|js)$/', $file->getFilename()) || realpath($file->getPathname()) === __FILE__) {
                    continue;
                }
                if (preg_match('/ChargeTransferController|charge_transfer\.blade|charge-transfer-settings|Charge Transfer Settings/', (string) file_get_contents($file->getPathname()))) {
                    $hits[] = str_replace($this->root() . DIRECTORY_SEPARATOR, '', $file->getPathname());
                }
            }
        }
        $this->assertSame([], $hits, 'the charge transfer settings page is named again');
    }

    public function test_the_charge_switch_button_is_not_the_wallets_and_the_base_does_not_name_it(): void
    {
        // the earnings-transfer switch moved to payment_gateways (its API enforces it): the wallet neither holds nor registers it
        $this->assertFileDoesNotExist($this->root() . '/app/Admin/Actions/ChargeSwitchAction.php');
        $this->assertFileDoesNotExist($this->root() . '/Modules/Wallet/Admin/Actions/ChargeSwitchAction.php');
        $this->assertNotSame('wallet', UserRowActions::registered()['charge-switch'] ?? null, 'the wallet does not register the row button');
        $this->assertNotContains('charge-switch', UserRowActions::BASE_KEYS);

        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), 'ChargeSwitchAction')) {
                $hits[] = $file->getPathname();
            }
        }
        $this->assertSame([], $hits, 'the base names the charge switch button again');
    }

    public function test_the_exchange_and_coin_report_screens_are_the_wallets_and_the_base_does_not_hold_them(): void
    {
        foreach (['app/Admin/Controllers/ExchangeController.php', 'app/Admin/Controllers/CoinReportController.php', 'resources/views/admin/grid/common/report/coins.blade.php'] as $gone) {
            $this->assertFileDoesNotExist($this->root() . '/' . $gone);
        }
        // the exchange screen went to the agencies feature with the diamonds; only the coin report stays the wallet's
        foreach (['coin-reports' => 'CoinReportController'] as $uri => $controller) {
            $found = false;
            foreach (Route::getRoutes() as $route) {
                if ($route->uri() === 'admin/' . $uri && in_array('GET', $route->methods(), true)) {
                    $found = true;
                    $this->assertStringContainsString('Modules\\Wallet\\Admin\\Controllers\\' . $controller . '@index', $route->getActionName());
                }
            }
            $this->assertTrue($found, "admin/{$uri} is routed by the wallet");
        }

        $manifest = json_decode((string) file_get_contents($this->root() . '/Modules/Wallet/feature.json'), true);
        $declared = array_column($manifest['slots']['panel_permissions'], 'key');
        foreach (['browse-user-coin-report'] as $key) {
            $this->assertContains($key, $declared);
        }
        $seeder = (string) file_get_contents($this->root() . '/database/seeders/PermissionTypeSeeder.php');
        foreach (['user-setting', 'user-coin-report', 'exchange', 'wallet-template', 'wallet-fields'] as $slug) {
            $this->assertStringNotContainsString("'key' => '{$slug}'", $seeder, "the base seeder no longer plants {$slug}");
        }
    }

    public function test_the_freeze_all_wallets_switch_is_the_wallets_and_for_platform_administrators_only(): void
    {
        $before = Common::getSettingValue('stop_charge');
        $roleSlug = 'qa-wallet-leftovers-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        $employee = (int) DB::table('admin_users')->insertGetId([
            'email' => $roleSlug, 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $employee, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'edit-banner', 'slug' => 'edit-banner-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        $post = fn (array $body) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/wallet-settings/freeze', $body);

        $this->actingAs(Admin::findOrFail($employee), 'admin');
        $post(['stop_charge' => 'true'])->assertForbidden();
        $this->assertSame($before, Common::getSettingValue('stop_charge'), 'a grant that is not the platform one changes nothing');

        $this->logInPanelAdministrator();
        $post(['stop_charge' => 'true'])->assertOk();
        $this->assertSame(1, (int) Common::getSettingValue('stop_charge'));
        $post(['stop_charge' => 'false'])->assertOk();
        $this->assertSame(0, (int) Common::getSettingValue('stop_charge'));
    }

    public function test_the_wallet_tab_of_the_wallet_settings_page_carries_the_switch(): void
    {
        $this->assertNull(PanelSlots::get('settings.section', 'wallet'), 'the general settings page has no wallet tab any more');

        $this->logInPanelAdministrator();
        $html = view('wallet::settings.wallet')->render();
        $this->assertStringContainsString('<div id="walletSettings" class="settings-section">', $html, 'the root the settings page expects for this tab');
        $this->assertStringContainsString('id="walletFreezeAll"', $html);
        $this->assertStringContainsString('wallet-settings/freeze', str_replace('\/', '/', $html));
    }

    public function test_a_finance_card_may_be_a_bare_count_and_the_default_stays_money(): void
    {
        $property = new \ReflectionProperty(PanelSlots::class, 'slots');
        $property->setAccessible(true);
        $saved = $property->getValue();
        try {
            PanelSlots::register('finance.stat', 'qa_count', 'qa_feature', ['label' => 'QA count', 'icon' => 'fa-hashtag', 'order' => 90, 'uri' => 'dashboard/finance/cards', 'unit' => 'count']);
            PanelSlots::register('finance.stat', 'qa_money', 'qa_feature', ['label' => 'QA money', 'icon' => 'fa-coins', 'order' => 91, 'uri' => 'dashboard/finance/cards']);

            $html = view('wallet::dashboard.finance_section', ['statsBase' => 'admin'])->render();
        } finally {
            $property->setValue(null, $saved);
        }

        $this->assertMatchesRegularExpression('/id="qa_count".*?class="amount"[^>]*>\s*0\s*<\/bdi>/s', $html, 'a count starts at a bare 0');
        $this->assertMatchesRegularExpression('/id="qa_money".*?class="amount"[^>]*>\s*0 \$\s*<\/bdi>/s', $html, 'money keeps its "$"');
        $this->assertStringContainsString('"qa_count":{"uri":"dashboard\/finance\/cards","key":null,"unit":"count"}', $html);
        $this->assertStringContainsString('"qa_money":{"uri":"dashboard\/finance\/cards","key":null,"unit":"money"}', $html);
    }
}
