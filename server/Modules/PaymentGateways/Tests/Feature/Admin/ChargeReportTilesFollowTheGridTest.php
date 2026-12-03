<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * /admin/charges-reports: every tile above the grid is the total of exactly the rows the grid shows - same filters, same default month, same
 * country scope. The tiles used to be sums of the whole table (no date, no filter, no country), so a 2030 range with an empty grid still
 * read 8,000.00 (the page's own pjax answer included).
 */
class ChargeReportTilesFollowTheGridTest extends TestCase
{
    use RequiresFeatures;
    use DatabaseTransactions, FillsRows, ProvisionsAdminRbac;

    private int $countryA;

    private int $countryB;

    private int $userA;

    private int $userB;

    private string $uidA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('AdminPositions');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::flush();
        Cache::put('host_agency', 1);

        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-tiles-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA tiles', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::find($adminId), 'admin');

        $this->countryA = $this->fillRow('countries', ['name' => 'QATILE-A-' . uniqid(), 'e_name' => 'QATILE-A-EN-' . uniqid(), 'status' => '1']);
        $this->countryB = $this->fillRow('countries', ['name' => 'QATILE-B-' . uniqid(), 'e_name' => 'QATILE-B-EN-' . uniqid(), 'status' => '1']);
        $this->uidA = (string) random_int(710000000, 719999999);
        $this->userA = $this->fillRow('users', ['name' => 'QATILE-USER-A', 'uid' => $this->uidA, 'country_id' => $this->countryA]);
        $this->userB = $this->fillRow('users', ['name' => 'QATILE-USER-B', 'uid' => (string) random_int(720000000, 729999999), 'country_id' => $this->countryB]);
    }

    private function dashCharge(int $user, string $amount, string $usd, $at = null): void
    {
        $this->fillRow('charges', [
            'charger_id' => 0, 'charger_type' => 'dash', 'user_id' => $user, 'user_type' => 'user', 'amount' => $amount, 'usd' => $usd,
            'created_at' => $at ?? now(), 'updated_at' => $at ?? now(),
        ]);
    }

    /** the figure printed in the tile with this label (the kit's stat card prints the label first, then the figure of the same card) */
    private function tile(string $html, string $label): ?string
    {
        $found = preg_match('~<span class="pnl-stat__label">' . preg_quote($label, '~') . '</span>.*?<div class="pnl-stat__value"><bdi[^>]*>([^<]*)</bdi>~s', $html, $m);

        return $found === 1 ? $m[1] : null;
    }

    private function seedDash(): void
    {
        $this->dashCharge($this->userA, '1000.50', '10');
        $this->dashCharge($this->userA, '250.00', '2.5');
        $this->dashCharge($this->userB, '4000.00', '40');
        $this->dashCharge($this->userA, '7000.00', '70', now()->subMonths(2));   // outside the default month
    }

    public function test_a_range_with_no_rows_gives_a_zero_tile_and_an_empty_grid(): void
    {
        $this->seedDash();

        $html = $this->get('/admin/charges-reports?from_date=2030-01-01&to_date=2030-12-31')->assertOk()->getContent();

        $this->assertStringNotContainsString('QATILE-USER-A', $html, 'the grid is empty for 2030');
        $this->assertSame('0.00', $this->tile($html, 'Total transferred coins'));
        $this->assertSame('0.00', $this->tile($html, 'Total transferred dollars'));
    }

    public function test_the_default_month_tile_equals_the_sum_of_the_rows_the_grid_shows(): void
    {
        $this->seedDash();

        $html = $this->get('/admin/charges-reports')->assertOk()->getContent();

        $shown = DB::table('charges')->where('charger_type', 'dash')->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]);
        $this->assertStringContainsString('QATILE-USER-A', $html);
        $this->assertStringContainsString('QATILE-USER-B', $html);
        $coins = $this->tile($html, 'Total transferred coins');
        $this->assertSame(number_format((float) (clone $shown)->sum('amount'), 2), $coins);
        $this->assertGreaterThanOrEqual(5250.5, (float) str_replace(',', '', (string) $coins), 'this month rows of A and B (the row of two months ago is not in it)');
        $this->assertSame(number_format((float) (clone $shown)->sum('usd'), 2), $this->tile($html, 'Total transferred dollars'));
    }

    public function test_a_receiver_filter_narrows_the_tile_to_that_receivers_rows(): void
    {
        $this->seedDash();

        $html = $this->get('/admin/charges-reports?filter_type=user&filtering=' . $this->uidA)->assertOk()->getContent();

        $this->assertStringContainsString('QATILE-USER-A', $html);
        $this->assertStringNotContainsString('QATILE-USER-B', $html);
        $this->assertSame('1,250.50', $this->tile($html, 'Total transferred coins'), 'A: 1000.50 + 250.00 this month (the 7000 of two months ago and B\'s 4000 are not in it)');
        $this->assertSame('12.50', $this->tile($html, 'Total transferred dollars'));
    }

    public function test_an_operator_scoped_to_one_country_totals_only_that_country(): void
    {
        $this->seedDash();

        $html = $this->withSession(['filter_country_id' => $this->countryA])->get('/admin/charges-reports')->assertOk()->getContent();

        $this->assertStringContainsString('QATILE-USER-A', $html);
        $this->assertStringNotContainsString('QATILE-USER-B', $html, 'the other country is not in the grid');
        $this->assertSame('1,250.50', $this->tile($html, 'Total transferred coins'), 'nor in the tile');
    }

    /** a row for every tab, this month, so that a tile which ignores the range has something to wrongly add up */
    private function seedEveryTab(): void
    {
        // the exchange tab lists the agencies feature's exchange_logs: a server without that feature has no such table
        if (! Schema::hasTable('exchange_logs')) {
            $this->markTestSkipped('needs the agencies feature installed (its exchange_logs table): feature:install agencies');
        }

        $this->fillRow('charges', ['charger_id' => 0, 'charger_type' => 'host_agency', 'user_id' => $this->userA, 'user_type' => 'user', 'amount' => '500', 'usd' => '5']);
        $this->fillRow('charges', ['charger_id' => 0, 'charger_type' => 'agency', 'user_id' => $this->userA, 'user_type' => 'agency', 'amount' => '600', 'usd' => '6']);
        $this->fillRow('coin_logs', ['user_id' => $this->userA, 'method' => 'strip', 'status' => 1, 'obtained_coins' => 700, 'paid_usd' => '7']);
        $this->fillRow('coin_logs', ['user_id' => $this->userA, 'method' => 'google_pay', 'status' => 1, 'obtained_coins' => 800, 'paid_usd' => '8']);
        // failed payments: no money moved, so no tile may count them (a mutation that drops where status = 1 must turn this red)
        $this->fillRow('coin_logs', ['user_id' => $this->userA, 'method' => 'strip', 'status' => 0, 'obtained_coins' => 999, 'paid_usd' => '99']);
        $this->fillRow('coin_logs', ['user_id' => $this->userA, 'method' => 'google_pay', 'status' => 0, 'obtained_coins' => 888, 'paid_usd' => '88']);
        $this->fillRow('exchange_logs', ['user_id' => $this->userA, 'diamonds' => 900, 'value' => 90, 'status' => 1]);
        $this->seedDash();
    }

    public function test_the_other_tabs_total_what_their_own_grid_lists_this_month(): void
    {
        $this->seedEveryTab();
        $month = [now()->startOfMonth(), now()->endOfMonth()];
        $fmt = fn ($v) => number_format((float) $v, 2);
        $read = fn (string $query) => $this->get('/admin/charges-reports?' . $query)->assertOk()->getContent();

        $html = $read('name=host');
        $host = DB::table('charges')->where('charger_type', 'host_agency')->whereBetween('created_at', $month);
        $this->assertSame($fmt((clone $host)->sum('amount')), $this->tile($html, 'Total transferred coins'));
        $this->assertSame($fmt((clone $host)->sum('usd')), $this->tile($html, 'Total transferred dollars'));

        $html = $read('name=shipping-agency-activity');
        $agency = DB::table('charges')->where(fn ($q) => $q->where('charger_type', 'agency')->orWhere('user_type', 'agency'))->whereBetween('created_at', $month);
        $this->assertSame($fmt((clone $agency)->where('user_type', 'agency')->sum('amount')), $this->tile($html, 'Total recharge to recharge agencies'));
        $this->assertSame($fmt((clone $agency)->where('charger_type', 'agency')->sum('amount')), $this->tile($html, 'Total recharge from recharge agencies'));

        $html = $read('name=stripe');
        $stripe = DB::table('coin_logs')->where('status', 1)->where('created_at', '>=', now()->startOfMonth());
        $this->assertSame($fmt((clone $stripe)->sum('obtained_coins')), $this->tile($html, 'Total transferred coins'));
        $this->assertSame($fmt((clone $stripe)->sum('paid_usd')), $this->tile($html, 'Total transferred dollars'));

        $html = $read('name=stripe&method=strip');
        $this->assertSame($fmt((clone $stripe)->where('method', 'strip')->sum('obtained_coins')), $this->tile($html, 'Total transferred coins'), "the grid's own method filter narrows the tile");

        $html = $read('name=in-app-purchas');
        $inApp = DB::table('coin_logs')->where('status', 1)->whereBetween('created_at', $month)->whereIn('method', ['huawei_pay', 'google_pay', 'apple_pay']);
        $this->assertSame($fmt((clone $inApp)->sum('obtained_coins')), $this->tile($html, 'Total transferred coins'), 'in-app: only in-app payments, not every coin log');

        $html = $read('name=exchange');
        $exchange = DB::table('exchange_logs')->where('status', 1)->whereBetween('created_at', $month);
        $this->assertSame($fmt((clone $exchange)->sum('diamonds')), $this->tile($html, 'Total diamonds'));
        $this->assertSame($fmt((clone $exchange)->sum('value')), $this->tile($html, 'Total Coins'));
    }

    public function test_failed_payments_are_in_no_payment_tile(): void
    {
        $this->seedEveryTab();

        $stripe = $this->get('/admin/charges-reports?name=stripe')->assertOk()->getContent();
        $inApp = $this->get('/admin/charges-reports?name=in-app-purchas')->assertOk()->getContent();

        $this->assertSame(number_format((float) DB::table('coin_logs')->where('status', 1)->where('created_at', '>=', now()->startOfMonth())->sum('obtained_coins'), 2), $this->tile($stripe, 'Total transferred coins'));
        $this->assertSame('800.00', $this->tile($inApp, 'Total transferred coins'), 'the successful google payment only, not the failed 888');
        $this->assertSame('8.00', $this->tile($inApp, 'Total transferred dollars'));
    }

    /** youssef 2026-11-21: a store test purchase (is_test, a license tester the admin allowed) is listed but is no sale of the in-app tiles */
    public function test_a_store_test_purchase_is_in_no_payment_tile(): void
    {
        $this->fillRow('coin_logs', ['user_id' => $this->userA, 'method' => 'google_pay', 'status' => 1, 'obtained_coins' => 800, 'paid_usd' => '8', 'is_test' => 0]);
        $this->fillRow('coin_logs', ['user_id' => $this->userA, 'method' => 'google_pay', 'status' => 1, 'obtained_coins' => 90000, 'paid_usd' => '0', 'is_test' => 1]);

        $inApp = $this->get('/admin/charges-reports?name=in-app-purchas')->assertOk()->getContent();

        $this->assertSame('800.00', $this->tile($inApp, 'Total transferred coins'), 'the 90000 coins of the test purchase are not coins sold');
        $this->assertSame('8.00', $this->tile($inApp, 'Total transferred dollars'));
    }

    public function test_the_stripe_tab_of_a_country_scoped_operator_totals_only_his_country_and_has_no_other_total(): void
    {
        foreach ([[$this->userA, 'strip', 1, 100, '5.25'], [$this->userA, 'google_pay', 1, 200, '3'], [$this->userA, 'strip', 0, 999, '99'],
            [$this->userB, 'strip', 1, 300, '11.11'], [$this->userB, 'apple_pay', 1, 400, '7']] as [$user, $method, $status, $coins, $paid]) {
            $this->fillRow('coin_logs', ['user_id' => $user, 'method' => $method, 'status' => $status, 'obtained_coins' => $coins, 'paid_usd' => $paid]);
        }

        $all = $this->get('/admin/charges-reports?name=stripe')->assertOk()->getContent();
        $scoped = $this->withSession(['filter_country_id' => $this->countryA])->get('/admin/charges-reports?name=stripe')->assertOk()->getContent();

        $this->assertSame('1,000.00', $this->tile($all, 'Total transferred coins'), 'both countries: 100 + 200 + 300 + 400');
        $this->assertSame('300.00', $this->tile($scoped, 'Total transferred coins'), 'country A only: 100 + 200');
        $this->assertSame('8.25', $this->tile($scoped, 'Total transferred dollars'), 'country A only: 5.25 + 3');
        $this->assertStringNotContainsString('Total success charges', $scoped, 'the old header summed every country; the tile above the grid is the one total of the page');
    }

    public function test_the_tile_is_the_same_on_every_page_and_equals_the_true_sum(): void
    {
        for ($i = 1; $i <= 45; $i++) {
            $this->dashCharge($this->userA, (string) $i, '1.5');
        }
        $truth = number_format((float) DB::table('charges')->where('charger_type', 'dash')->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount'), 2);
        $this->assertSame('1,035.00', $truth, 'the fixture: 1 + 2 + ... + 45');

        $first = $this->get('/admin/charges-reports?per_page=10&page=1')->assertOk()->getContent();
        $third = $this->get('/admin/charges-reports?per_page=10&page=3')->assertOk()->getContent();
        $last = $this->get('/admin/charges-reports?per_page=10&page=5')->assertOk()->getContent();

        $this->assertSame($truth, $this->tile($first, 'Total transferred coins'));
        $this->assertSame($truth, $this->tile($third, 'Total transferred coins'), 'page 3 shows other rows, the same total');
        $this->assertSame($truth, $this->tile($last, 'Total transferred coins'));
        $this->assertSame('67.50', $this->tile($third, 'Total transferred dollars'), '45 x 1.5');
        $this->assertNotSame(md5(preg_replace('~<div class="pnl-stats">.*?</div>\s*</div>~s', '', $first)), md5(preg_replace('~<div class="pnl-stats">.*?</div>\s*</div>~s', '', $third)), 'page 1 and page 3 really are different pages');
    }

    /** every tab: with a range that leaves its grid empty, none of its tiles may read a number */
    #[DataProvider('tabs')]
    public function test_every_tab_shows_zero_tiles_for_a_range_with_no_rows(string $query): void
    {
        $this->seedEveryTab();

        $html = $this->get('/admin/charges-reports?' . $query . '&from_date=2030-01-01&to_date=2030-12-31')->assertOk()->getContent();

        preg_match_all('~<div class="pnl-stat__value"><bdi[^>]*>([^<]*)</bdi>~', $html, $m);
        $this->assertNotEmpty($m[1], 'the tab must still draw its tiles');
        foreach ($m[1] as $value) {
            $this->assertSame('0.00', $value, 'a tile of the ' . $query . ' tab is not 0.00');
        }
    }

    public static function tabs(): array
    {
        return [
            'dash' => ['name='],
            'host' => ['name=host'],
            'shipping agency activity' => ['name=shipping-agency-activity'],
            'stripe' => ['name=stripe'],
            'in app purchases' => ['name=in-app-purchas'],
            'exchange' => ['name=exchange'],
        ];
    }
}
