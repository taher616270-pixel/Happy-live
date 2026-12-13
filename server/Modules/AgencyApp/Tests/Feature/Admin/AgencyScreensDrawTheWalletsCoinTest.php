<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\Concerns\ProbesPortalMoney;
use Tests\TestCase;

/**
 * The coin wave (11-20): an agencies screen that draws a coin draws the picture the admin set, through the wallet's wallet.coin_image_url,
 * never a fixed images/coin.* of its own (the old fixed files showed the shipped coin whatever the admin uploaded). The wallet's answer is
 * pinned to an address no file of the tree holds, so a screen that still prints its own path is caught.
 */
class AgencyScreensDrawTheWalletsCoinTest extends TestCase
{
    use DatabaseTransactions;
    use ProbesPortalMoney;

    private const COIN = 'https://qa-coin.test/qa-admin-coin-1120.png';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPortalMoneyProbe();
        FeatureCalls::register('wallet.coin_image_url', 'wallet', fn (): string => self::COIN);
    }

    protected function tearDown(): void
    {
        FeatureCalls::register('wallet.coin_image_url', 'wallet', fn (): string => \Modules\Wallet\Support\CoinImageMirror::url());
        parent::tearDown();
    }

    /** RED on ee21a06d75: asset('images/coin.jpg') on the wallet card and on each charge's amount */
    public function test_the_charge_agency_profile_draws_the_admins_coin(): void
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-COIN-S', 'type' => 2, 'country_id' => $this->country, 'coins' => 4321, 'is_frozen' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('charges')->insert(['charger_id' => $agency, 'charger_type' => 'agency', 'user_id' => 1, 'user_type' => 'user', 'amount' => '777.00', 'amount_type' => 1, 'usd' => '0.78', 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->opened("/admin/shipping-agencies/profile/{$agency}?tab=charges", $this->account('employee', wildcard: true));

        $this->assertGreaterThanOrEqual(2, substr_count($html, self::COIN), 'the wallet card and the charge row draw the admin\'s coin');
    }

    /** RED on ee21a06d75: asset('images/coin.png') beside each exchange's value */
    public function test_the_exchanges_grid_draws_the_admins_coin(): void
    {
        DB::table('exchanges')->insert(['diamonds' => 1000, 'value' => 900, 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->opened('/admin/exchanges', $this->account('employee', wildcard: true));

        $this->assertStringContainsString(self::COIN, $html);
    }

    /** RED on ee21a06d75: asset('images/coin.png') beside a coins row; a diamonds row keeps the diamond */
    public function test_the_remaining_diamonds_grid_draws_the_admins_coin_on_a_coins_row(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'remaining_diamonds_action'], ['value' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::factory()->create(['country_id' => $this->country]);
        DB::table('remaining_diamonds')->insert(['user_id' => $user->id, 'amount' => 55, 'type' => 'coins', 'remaining' => 5, 'month' => 9, 'year' => 2026, 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->opened('/admin/remaining-diamonds', $this->account('employee', wildcard: true));

        $this->assertStringContainsString(self::COIN, $html);
    }

    /** RED on ee21a06d75: asset('images/coin.jpg') beside a host's coins on the hosts screen (?have_coins=1) */
    public function test_the_hosts_screen_draws_the_admins_coin_beside_the_coins(): void
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-COIN-H', 'type' => 1, 'country_id' => $this->country, 'is_frozen' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        User::factory()->create(['country_id' => $this->country, 'agency_id' => $agency, 'is_host' => 1, 'coin_balance' => 321]);

        $html = $this->opened('/admin/ag/users?have_coins=1', $this->account('employee', wildcard: true));

        $this->assertStringContainsString(self::COIN, $html);
    }
}
