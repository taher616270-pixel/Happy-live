<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Admin\Controllers\Concerns\HomePortalTrait;
use App\Models\Admin;
use App\Models\AppFeature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * What the gifts feature took over from the base's dashboard screens (10-22): the two gift charts' views live
 * in the feature, the base no longer answers the top sender / receiver data itself, and the kill switch for every gift send is on
 * the Gift Settings page.
 */
final class GiftsDashboardAndSwitchOwnershipTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        Cache::forget('app_feature_status_gifts');
    }

    private function superAdmin(): Admin
    {
        $suffix = uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gsw-' . $suffix, 'password' => bcrypt('x'), 'name' => 'QA-GSW', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . $suffix, 'slug' => '*-' . $suffix, 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    public function test_the_two_gift_charts_are_views_of_the_gifts_feature_and_not_of_the_base(): void
    {
        foreach (['top_senders_chart', 'top_receivers_chart'] as $widget) {
            $this->assertFileExists(base_path("Modules/Gifts/Resources/views/dashboard/{$widget}.blade.php"));
            $this->assertFileDoesNotExist(base_path("resources/views/admin/dashboard/widgets/{$widget}.blade.php"));
            $this->assertTrue(view()->exists("gifts::dashboard.{$widget}"));
            $this->assertFalse(view()->exists("admin.dashboard.widgets.{$widget}"));
        }
    }

    public function test_the_base_dashboard_no_longer_answers_the_top_sender_and_receiver_data(): void
    {
        $this->assertFalse(method_exists(HomePortalTrait::class, 'topSender'));
        $this->assertFalse(method_exists(HomePortalTrait::class, 'topReceiver'));
        $this->assertNotNull(\App\Admin\Support\PanelSlots::get('dashboard.card', 'topSender'));
        $this->assertNotNull(\App\Admin\Support\PanelSlots::get('dashboard.card', 'topReceiver'));
    }

    public function test_the_gifts_today_card_is_a_finance_stat_of_the_gifts_with_its_own_compute(): void
    {
        $stat = \App\Admin\Support\PanelSlots::get('finance.stat', 'gifts_today');
        $this->assertNotNull($stat);
        $this->assertSame('gifts_today', $stat['key']);
        $this->assertSame('dashboard/finance/cards', $stat['uri']);
        $this->assertIsCallable($stat['compute']);
        $this->assertNull(\App\Admin\Support\PanelSlots::get('finance.stat', 'today_balance'));
        $this->assertFalse(\App\Support\FeatureCalls::has('gifts.sent_value'));
    }

    public function test_the_kill_switch_is_on_the_gift_settings_page_with_its_stored_value(): void
    {
        foreach ([0, 1] as $stored) {
            \App\Helpers\Common::withGuardedKeyWrite(fn () => settings()->set('close_open_gifts', (string) $stored));
            Cache::flush();

            $html = $this->actingAs($this->superAdmin(), 'admin')->get('admin/gift-settings')->assertOk()->getContent();

            $this->assertStringContainsString('stopChargeCheckbox', $html);
            $this->assertStringContainsString('admin\/close-open-gift', $html);
            $this->assertSame($stored === 1, (bool) preg_match('/id="stopChargeCheckbox"[^>]*aria-checked="true"/s', $html), "stored {$stored}");
        }
    }

    public function test_the_kill_switch_post_still_stops_and_resumes_the_gift_sends(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->post('admin/close-open-gift', ['stop_gifts' => 'true']);
        Cache::flush();
        $this->assertSame('1', (string) settings()->get('close_open_gifts'));

        $this->actingAs($admin, 'admin')->post('admin/close-open-gift', ['stop_gifts' => 'false']);
        Cache::flush();
        $this->assertSame('0', (string) settings()->get('close_open_gifts'));
    }
}
