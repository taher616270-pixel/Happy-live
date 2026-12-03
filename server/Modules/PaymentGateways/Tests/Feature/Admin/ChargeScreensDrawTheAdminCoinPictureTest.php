<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Admin\Support\GridCells;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 11-19: one coin picture in the whole application, changed by the admin from the panel. A screen of the charging feature that drew the
 * shipped file (images/coin.png / coin.jpg) kept showing it after the admin uploaded his own. They read the wallet's address now (wallet.coin_image_url).
 */
class ChargeScreensDrawTheAdminCoinPictureTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    private const ADMIN_COIN = 'https://cdn.example.test/admin-coin-1120-v2.png';

    protected function tearDown(): void
    {
        FeatureCalls::register('wallet.coin_image_url', 'wallet', fn (): string => \Modules\Wallet\Support\CoinImageMirror::url());
        parent::tearDown();
    }

    private function adminCoinIs(string $url): void
    {
        FeatureCalls::register('wallet.coin_image_url', 'wallet', fn (): string => $url);
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-coin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA coin', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::find($id);
    }

    public function test_the_package_list_draws_the_coin_the_admin_set(): void
    {
        $gateway = (int) DB::table('payment_coins')->insertGetId(['title' => 'QA-COIN-' . uniqid(), 'package_type' => 'shipping_agency', 'status' => 1, 'type' => 'manual_transfer', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('coins')->insert(['payment_gateway_id' => $gateway, 'usd' => 3, 'coin' => 987771, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->adminCoinIs(self::ADMIN_COIN);
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/coins/' . $gateway)->assertOk()->getContent();

        $this->assertStringContainsString('987771', $html, 'control: the package row is on the page');
        $this->assertStringContainsString(self::ADMIN_COIN, $html, 'the coin of the package is the one the admin set');
        $this->assertStringNotContainsString('images/coin.png', $html);
    }

    public function test_the_agent_requests_list_escapes_the_address_of_the_coin(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        $agent = (int) DB::table('users')->insertGetId(['name' => 'qa-agent', 'uid' => random_int(10000000, 99999999), 'is_super_admin' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agent_earning_withdrawal_requests')->insert([
            'agency_id' => 0, 'agency_owner_id' => $agent, 'status' => 0, 'type' => 2, 'payment_gateway_id' => 0, 'country_id' => 0, 'usd' => 100, 'coins' => 424242,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $hostile = "https://cdn.example.test/c.png?a='onerror='alert(1)";
        $this->adminCoinIs($hostile);

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/agent-earning-withdrawal-requests')->assertOk()->getContent();

        $this->assertStringContainsString('424242', $html, 'control: the request row is on the page');
        // the panel re-reads the cell as HTML: the address is ONE attribute value of the picture, or it was cut at the quote
        $this->assertStringContainsString('<img src="' . $hostile . '" alt="Coins"', $html, 'the address of the coin is the whole src of the picture');
        $this->assertStringNotContainsString('onerror="', $html, 'the address added an attribute to the picture');
    }

    public function test_the_picture_follows_the_admin_when_he_changes_it_again(): void
    {
        $this->adminCoinIs(self::ADMIN_COIN);
        $this->assertSame(self::ADMIN_COIN, GridCells::coinIcon());

        $this->adminCoinIs('https://cdn.example.test/admin-coin-1120-v3.png');
        $this->assertSame('https://cdn.example.test/admin-coin-1120-v3.png', GridCells::coinIcon());
    }

    public function test_no_screen_of_the_feature_names_a_path_of_the_coin(): void
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || str_contains(str_replace('\\', '/', $file->getPathname()), '/Tests/')) {
                continue;
            }
            if (preg_match("~'coin\\.png'|custom_image/gold_coin_icon\\.png|images/coin\\.(png|jpg)~", (string) file_get_contents($file->getPathname()))) {
                $found[] = substr($file->getPathname(), strlen($root));
            }
        }

        $this->assertSame([], $found, 'read the coin through wallet.coin_image_url (GridCells::coinIcon)');
    }
}
