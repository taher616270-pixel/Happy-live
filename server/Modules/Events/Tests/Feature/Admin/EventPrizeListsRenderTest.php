<?php

namespace Modules\Events\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Events\Entities\WeeklyStar;
use Tests\Concerns\ProvisionsAdminRbac;
use Nwidart\Modules\Facades\Module;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The prize lists of the gift events' panel screens (weekly star, PK, charge tiers, weekly CP) and the event reports screen open and show what
 * each prize gives, the VIP tier's name included, now that they share one builder (PrizeGrid) and read the VIP tier through the Rewards surface.
 * (The "no VIP feature" case is gone: it bound the VipCatalog port, which the prize lists no longer ask; the VIP kind names its tier whenever the VIP
 * feature is installed, and a server without it has no o_vips table to seed.)
 *
 * @group panel-smoke
 */
class EventPrizeListsRenderTest extends TestCase
{
    use DatabaseTransactions, FillsRows, ProvisionsAdminRbac;

    /** the PK add-on is its own feature: with it off there is no PK table and no PK screen, and the other events' lists still have to open */
    private function pkOn(): bool
    {
        return Module::isEnabled('EventPk');
    }

    private function superAdmin(): Admin
    {
        $suffix = uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'prize-lists-' . $suffix, 'password' => bcrypt('x'), 'name' => 'prize-lists', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('prize-lists-' . $suffix, ['name' => 'prize-lists']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?: DB::table('admin_permissions')->insertGetId(['name' => '*', 'slug' => '*', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    /** @return array{vip: string, ids: array<string, int>} a tier and one VIP prize in each event kind */
    private function seedPrizes(): array
    {
        if (! Module::isEnabled('Vip')) {
            $this->markTestSkipped('The VIP feature (Vip) is not installed: the prizes of this screen point at its tiers (o_vips).');
        }

        $name = 'Prize-Tier-' . uniqid();
        $tier = $this->fillRow('o_vips', ['name' => $name, 'level' => 6000 + random_int(1, 900)]);

        $star = WeeklyStar::create(['type' => 'weekly_star', 'start_date' => now()->toDateString()]);
        DB::table('rewards')->insert(['weekly_star_id' => $star->id, 'type' => 'vip', 'level' => 1, 'target' => $tier, 'expire' => 7, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rewards')->insert(['weekly_star_id' => $star->id, 'type' => 'coins', 'level' => 2, 'target' => 500, 'expire' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $pk = 0;
        if ($this->pkOn()) {
            $pk = DB::table('pk_events')->insertGetId(['start_date' => now()->toDateString(), 'end_date' => now()->addWeek()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('pk_rewards')->insert(['pk_event_id' => $pk, 'type' => 'vip', 'level' => 1, 'target' => $tier, 'expire' => 7, 'pk_type' => 'pk-king', 'created_at' => now(), 'updated_at' => now()]);
        }

        $charge = DB::table('charge_events')->insertGetId(['tile' => 'Tier', 'value' => 1000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reward_charges')->insert(['charge_event_id' => $charge, 'type' => 'vip', 'target' => $tier, 'expire' => 7, 'created_at' => now(), 'updated_at' => now()]);

        $cp = WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => now()->toDateString()]);
        DB::table('weekly_cp_gifts')->insert(['weekly_cp_id' => $cp->id, 'level' => 1, 'type' => 'vip', 'target' => $tier, 'gender' => 'all', 'expire' => 7, 'created_at' => now(), 'updated_at' => now()]);

        return ['vip' => $name, 'ids' => ['star' => $star->id, 'pk' => $pk, 'charge' => $charge, 'cp' => $cp->id]];
    }

    /** @return array<string, string> label => url */
    private function lists(array $ids): array
    {
        return array_filter([
            'weekly star prizes' => '/admin/weekly-events-gift/' . $ids['star'],
            'PK prizes' => $this->pkOn() ? '/admin/pk-events-gift/pk-king/' . $ids['pk'] : null,
            'charge tier prizes' => '/admin/target-events-gift/' . $ids['charge'],
            'weekly CP prizes' => '/admin/weekly-cp-gift/' . $ids['cp'],
        ]);
    }

    public function test_every_prize_list_opens_and_names_the_vip_tier(): void
    {
        $seed = $this->seedPrizes();
        $admin = $this->superAdmin();

        foreach ($this->lists($seed['ids']) as $label => $url) {
            $response = $this->actingAs($admin, 'admin')->get($url);

            $response->assertOk();
            $this->assertStringContainsString($seed['vip'], $response->getContent(), "{$label}: the VIP tier is named in the list");
        }
    }

    public function test_the_event_reports_screen_opens_with_its_tabs(): void
    {
        $this->seedPrizes();

        $response = $this->actingAs($this->superAdmin(), 'admin')->get('/admin/event-reports');

        $response->assertOk();
    }

    public function test_the_event_screens_themselves_open(): void
    {
        $this->seedPrizes();
        $admin = $this->superAdmin();

        foreach (array_filter(['weekly-events-new', $this->pkOn() ? 'pk-events' : null, 'target-events', 'weekly-cp']) as $screen) {
            $this->actingAs($admin, 'admin')->get('/admin/' . $screen)->assertOk();
        }
    }
}
