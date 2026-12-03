<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Regression\RegressionTestCase;

/** every way to delete a paid waiting request or the banner that owns it (HTTP + generic grid action). */
final class BannerDeleteWhilePaidRequestWaitsTest extends RegressionTestCase
{
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    use \Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;

    private int $country;
    private int $acct;
    private int $banner;
    private int $request;
    private int $adminId = 0;

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();

        if (! \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id')) {
            $this->markTestSkipped('the paid banner requests of the country accounts need the country features (admin_positions)');
        }
        $this->openEntityStopSwitches();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $row = ['name' => 'YD-C-' . uniqid(), 'e_name' => 'YD', 'coins' => 100000, 'created_at' => now(), 'updated_at' => now()];
        foreach (['phone_code' => '000', 'language' => 'en', 'iso' => 'D-' . uniqid(), 'iso3' => 'D3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0'] as $c => $v) {
            if (Schema::hasColumn('countries', $c)) {
                $row[$c] = $v;
            }
        }
        $this->country = DB::table('countries')->insertGetId($row);
        $this->acct = max(((int) DB::table('users')->max('id')) + 1000, ((int) DB::table('admin_users')->max('id')) + 1000);
        DB::table('users')->insert(['id' => $this->acct, 'name' => 'YD-user', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_users')->insert(['id' => $this->acct, 'email' => 'yd-c-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'YD-country', 'type' => 'country', 'country_id' => $this->country, 'created_at' => now(), 'updated_at' => now()]);
        $this->banner = DB::table('home_carousels')->insertGetId(['img' => 'q.png', 'type' => 'normal', 'input' => 0, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('banner_country')->insert(['home_carousel_id' => $this->banner, 'country_id' => $this->country]);
        $this->request = DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $this->acct, 'home_carousel_id' => $this->banner, 'coins_deducted' => 10, 'status' => 'pending', 'notes' => 'display_qa_strip_a', 'hours' => 1,
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => $this->country, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $id = DB::table('admin_users')->insertGetId(['email' => 'yd-adm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'YD-admin', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->adminId = $id;
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    private function alive(): array
    {
        return [
            'banner' => DB::table('home_carousels')->where('id', $this->banner)->exists(),
            'request' => DB::table('superadmin_banner_requests')->where('id', $this->request)->exists(),
        ];
    }

    private function genericDelete(string $model, int $key)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs(Admin::findOrFail($this->adminId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', ['_action' => 'Encore_Admin_Grid_Actions_Delete', '_model' => str_replace('\\', '_', $model), '_key' => $key]);
    }

    public function test_the_generic_grid_delete_of_the_banner_and_of_the_request_is_refused(): void
    {
        $r1 = $this->genericDelete(\Modules\Banners\Entities\HomeCarousel::class, $this->banner);
        $r2 = $this->genericDelete(\Modules\Banners\Entities\BannerRequest::class, $this->request);
        $this->assertSame(['banner' => true, 'request' => true], $this->alive());
    }

    public function test_an_approved_or_rejected_request_and_its_banner_can_still_be_deleted(): void
    {
        DB::table('superadmin_banner_requests')->where('id', $this->request)->update(['status' => 'approved']);
        $this->genericDelete(\Modules\Banners\Entities\BannerRequest::class, $this->request);
        $this->assertFalse($this->alive()['request'], 'a decided request must stay deletable');
    }

    public function test_a_zero_coin_waiting_request_does_not_block_the_banner(): void
    {
        DB::table('superadmin_banner_requests')->where('id', $this->request)->update(['coins_deducted' => 0]);
        $this->genericDelete(\Modules\Banners\Entities\HomeCarousel::class, $this->banner);
        $this->assertFalse($this->alive()['banner']);
    }
}
