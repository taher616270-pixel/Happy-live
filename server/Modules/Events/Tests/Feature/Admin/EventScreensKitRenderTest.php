<?php

namespace Modules\Events\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Events\Entities\WeeklyStar;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The event screens draw their buttons, cells and section titles with the panel kit (x-panel.button, KitCell, x-panel.user-cell,
 * x-panel.card), not with markup built in PHP. Each screen is rendered for real, with rows, and must show the kit's pieces and no
 * laravel-admin "btn btn-*" button.
 *
 * @group panel-smoke
 */
class EventScreensKitRenderTest extends TestCase
{
    use DatabaseTransactions, FillsRows, ProvisionsAdminRbac;

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'kit-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'kit', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function open(string $url): string
    {
        $response = $this->actingAs($this->admin(), 'admin')->get($url);
        $response->assertOk();

        return $response->getContent();
    }

    private function charge(): array
    {
        $user = $this->fillRow('users', ['name' => 'KitChargeUser', 'uid' => 'KC' . random_int(100000, 999999)]);
        $charge = DB::table('charge_events')->insertGetId(['tile' => 'KitTier', 'value' => 1000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reward_charges')->insert(['charge_event_id' => $charge, 'type' => 'coins', 'target' => 500, 'expire' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_charge_events')->insert(['charge_event_id' => $charge, 'user_id' => $user, 'period' => now()->format('Y-m'), 'created_at' => now(), 'updated_at' => now()]);

        return [$user, $charge];
    }

    public function test_the_charge_tiers_list_and_its_prize_page_use_the_kit_buttons(): void
    {
        [, $charge] = $this->charge();

        $list = $this->open('/admin/target-events');
        $this->assertStringContainsString('pnl-btn', $list, 'the gifts button is a kit button');
        $this->assertStringContainsString('target-events-gift/' . $charge, $list);
        $this->assertStringNotContainsString('btn btn-sm btn-info', $list);

        $gifts = $this->open('/admin/target-events-gift/' . $charge);
        $this->assertStringContainsString('pnl-btn', $gifts, 'the back button is a kit button');
        $this->assertStringNotContainsString('btn btn-sm btn-info', $gifts);
    }

    public function test_the_charges_report_names_the_user_with_the_kit_cell_and_lists_the_prize(): void
    {
        [$user] = $this->charge();

        $html = $this->open('/admin/event-reports?name=charges_reports');

        $this->assertStringContainsString('pnl-ucell', $html, 'the user is the kit user cell');
        $this->assertStringContainsString('admin/users/' . $user, $html, 'and links to the user');
        $this->assertStringContainsString('KitChargeUser', $html);
    }

    public function test_the_weekly_star_list_and_show_pages_use_the_kit(): void
    {
        $star = WeeklyStar::create(['type' => 'weekly_star', 'start_date' => now()->toDateString()]);

        $list = $this->open('/admin/weekly-events-new');
        $this->assertStringContainsString('weekly-events-gift/' . $star->id, $list);
        $this->assertStringContainsString('pnl-btn', $list);
        $this->assertStringNotContainsString('btn btn-sm btn-info', $list);

        $gifts = $this->open('/admin/weekly-events-gift/' . $star->id);
        $this->assertStringContainsString('pnl-btn', $gifts, 'the back and add buttons are kit buttons');
        $this->assertStringNotContainsString('btn btn-sm btn-success', $gifts);
    }

    public function test_the_weekly_cp_list_and_prize_pages_use_the_kit(): void
    {
        $cp = WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => now()->toDateString()]);

        $list = $this->open('/admin/weekly-cp');
        $this->assertStringContainsString('weekly-cp-gift/' . $cp->id, $list);
        $this->assertStringContainsString('pnl-btn', $list);

        $gifts = $this->open('/admin/weekly-cp-gift/' . $cp->id);
        $this->assertStringContainsString('pnl-btn', $gifts);
        $this->assertStringNotContainsString('btn btn-sm btn-success', $gifts);
    }
}
