<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Entities\LevelInterval;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Jobs\RewardWinnerLevel;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 2026-11-16: every level row has a «Rewards» button that opens the reward editor of THAT level; the level list has one add button; the XP settings
 * are a tab of the settings page only and the charge ladder is a tab of the level list only (no menu row, page or permission of their own).
 */
final class LevelRewardsButtonAndMenuTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_levels');
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_levels');
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'lr-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lr', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function tier(int $type, int $level): LevelTier
    {
        return LevelTier::query()->create(['type' => $type, 'level' => $level, 'exp' => $level * 10, 'img' => 'x', 'di' => 0, 'co' => 0]);
    }

    private function as(Admin $admin)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin');
    }

    public function test_every_level_row_of_the_wealth_and_charm_lists_has_a_rewards_button_that_opens_its_own_level(): void
    {
        $admin = $this->admin();
        $wealth = $this->tier(2, 7771);
        $charm = $this->tier(1, 7772);

        foreach ([['Appsender', $wealth, $charm], ['Appreceived', $charm, $wealth]] as [$tab, $shown, $other]) {
            $html = $this->as($admin)->get('/admin/vips?tab=' . $tab . '&per_page=1000')->assertOk()->getContent();

            $this->assertStringContainsString('action="' . e(admin_url('level-rewards/' . $shown->id)) . '"', $html, $tab);
            $this->assertStringNotContainsString('level-rewards/' . $other->id . '"', $html, $tab . ': only the rows it lists');
        }
    }

    public function test_the_button_makes_the_levels_own_interval_once_and_opens_its_reward_editor(): void
    {
        $admin = $this->admin();
        $tier = $this->tier(2, 7773);
        $this->assertSame(0, LevelInterval::query()->where('type', 2)->where('min', 7773)->count());

        $first = $this->as($admin)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()]);
        $interval = LevelInterval::query()->where('type', 2)->where('min', 7773)->where('max', 7773)->get();
        $this->assertCount(1, $interval);
        $first->assertRedirect(admin_url('reward_level_interval/' . $interval[0]->id));

        $again = $this->as($admin)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()]);
        $this->assertSame(1, LevelInterval::query()->where('type', 2)->where('min', 7773)->count(), 'the second press opens the same interval');
        $again->assertRedirect(admin_url('reward_level_interval/' . $interval[0]->id));

        $this->as($admin)->get('/admin/reward_level_interval/' . $interval[0]->id)->assertOk();
    }

    public function test_the_charge_ladder_has_no_rewards_button_and_its_row_is_refused(): void
    {
        $admin = $this->admin();
        $charge = $this->tier(5, 7774);

        $this->as($admin)->post('/admin/level-rewards/' . $charge->id, ['_token' => csrf_token()])->assertNotFound();
        $this->assertSame(0, LevelInterval::query()->where('min', 7774)->count());
    }

    public function test_a_reward_put_on_the_level_is_given_when_the_user_reaches_it(): void
    {
        $admin = $this->admin();
        $tier = $this->tier(2, 7775);
        $interval = LevelInterval::query()->findOrFail((int) basename((string) $this->as($admin)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()])->headers->get('Location')));
        DB::table('reward_level_intervals')->insert(['level_interval_id' => $interval->id, 'type' => 'coins', 'target' => 321, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $user = User::factory()->create();
        $before = (float) DB::table('users')->where('id', $user->id)->value('coin_balance');
        (new RewardWinnerLevelInterval($user->id, 7775, 2))->handle();

        $this->assertSame($before + 321, (float) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('winner_level_intervals')->where('user_id', $user->id)->where('level_interval_id', $interval->id)->count());
    }

    public function test_the_level_list_has_one_add_button(): void
    {
        $this->tier(2, 7776); // a list with a level (an empty list also offers the add button inside its empty box)
        $html = $this->as($this->admin())->get('/admin/vips?tab=Appsender')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'href="' . admin_url('vips/create?tab=Appsender') . '"'), 'one add button above the table');
    }

    public function test_the_menu_ends_with_the_xp_settings_page_and_has_no_charge_page_and_the_old_charge_address_goes_to_the_tab(): void
    {
        $levels = json_decode((string) file_get_contents(base_path('Modules/Levels/feature.json')), true)['slots'];
        $this->assertSame(['vips', 'level-grants', 'change-level-histories', 'level-settings'], array_column($levels['panel_menu'][0]['children'], 'uri'));

        $charge = json_decode((string) file_get_contents(base_path('Modules/LevelsCharge/feature.json')), true)['slots'];
        foreach (['panel_menu', 'panel_screens', 'panel_permissions'] as $slot) {
            $this->assertArrayNotHasKey($slot, $charge);
        }

        $this->as($this->admin())->get('/admin/charge-vips')->assertRedirect(admin_url('vips?tab=Appcharge'));
    }

    public function test_the_migrations_remove_only_the_leftover_rows(): void
    {
        $section = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 1, 'title' => 'Levels', 'icon' => 'fa-trophy', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        $work = DB::table('admin_menu')->insertGetId(['parent_id' => $section, 'order' => 2, 'title' => 'Work Settings', 'icon' => 'fa-bars', 'uri' => 'settings?tab=workSettings', 'created_at' => now(), 'updated_at' => now()]);
        $list = DB::table('admin_menu')->insertGetId(['parent_id' => $section, 'order' => 1, 'title' => 'Level List', 'icon' => 'fa-bars', 'uri' => 'vips', 'created_at' => now(), 'updated_at' => now()]);
        $page = DB::table('admin_menu')->insertGetId(['parent_id' => $section, 'order' => 3, 'title' => 'Charge Levels', 'icon' => 'fa-bars', 'uri' => 'charge-vips', 'created_at' => now(), 'updated_at' => now()]);
        $perm = DB::table('admin_permissions')->insertGetId(['name' => 'Browse charge level', 'slug' => 'browse-charge-level', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        $role = $this->adminRoleId('administrator', ['name' => 'Administrator']);
        DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);

        DB::table('admin_role_menu')->insert(['role_id' => $role, 'menu_id' => $work]);
        $levelsMigration = require base_path('Modules/Levels/Database/Migrations/2026_11_16_100000_remove_the_work_settings_menu_row.php');
        $levelsMigration->up();
        $this->assertFalse(DB::table('admin_role_menu')->where('menu_id', $work)->exists(), 'the role link of the removed row goes with it');
        $levelsMigration->down();
        $this->assertTrue(DB::table('admin_role_menu')->where('role_id', $role)->where('menu_id', $work)->exists(), 'down puts the row and its role link back');
        $levelsMigration->up();
        (require base_path('Modules/LevelsCharge/Database/Migrations/2026_11_16_100000_remove_the_charge_levels_page_rows.php'))->up();

        $this->assertFalse(DB::table('admin_menu')->where('id', $work)->exists());
        $this->assertFalse(DB::table('admin_menu')->where('id', $page)->exists());
        $this->assertTrue(DB::table('admin_menu')->where('id', $list)->exists(), 'the other rows stay');
        $this->assertTrue(DB::table('admin_menu')->where('id', $section)->exists());
        $this->assertFalse(DB::table('admin_permissions')->where('id', $perm)->exists());
        $this->assertFalse(DB::table('admin_role_permissions')->where('permission_id', $perm)->exists());
    }

    /** an admin whose role holds exactly these permission slugs (every path allowed: the checks that answer are the ones of the buttons) */
    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'lr-e-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lr e', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleSlug = 'lr-e-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public function test_a_wide_interval_that_covers_the_level_does_not_take_the_reward_of_the_levels_own_interval(): void
    {
        $admin = $this->admin();
        $wide = LevelInterval::query()->create(['type' => 1, 'min' => 1, 'max' => 9000, 'name' => 'wide']);
        DB::table('reward_level_intervals')->insert(['level_interval_id' => $wide->id, 'type' => 'coins', 'target' => 1, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $tier = $this->tier(1, 7781);

        $id = (int) basename((string) $this->as($admin)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()])->headers->get('Location'));
        $this->assertNotSame($wide->id, $id, 'a wide interval is not the level own: a new one is made');
        $own = LevelInterval::query()->findOrFail($id);
        $this->assertSame([7781, 7781], [(int) $own->min, (int) $own->max]);
        DB::table('reward_level_intervals')->insert(['level_interval_id' => $own->id, 'type' => 'coins', 'target' => 555, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $user = User::factory()->create();
        $before = (float) DB::table('users')->where('id', $user->id)->value('coin_balance');
        try {
            (new RewardWinnerLevel($user->id, 7781, 1))->handle();
        } catch (\Throwable $e) {
            // the notification at the very end is not what is measured; the reward is written before it
        }

        $this->assertSame($before + 555, (float) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the narrowest interval pays, not the wide one');
        $this->assertSame(0, DB::table('winner_level_intervals')->where('user_id', $user->id)->where('level_interval_id', $wide->id)->count());
    }

    public function test_two_presses_at_once_make_one_interval(): void
    {
        $admin = $this->admin();
        $tier = $this->tier(2, 7782);
        $held = Cache::lock('level-reward-open:2:7782', 30);
        $this->assertTrue($held->get());

        // the other press holds the lock: this one waits for it and does not make a second interval
        $this->as($admin)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()])->assertStatus(409);
        $this->assertSame(0, LevelInterval::query()->where('min', 7782)->count());

        $held->release();
        $this->as($admin)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()])->assertRedirect();
        $this->as($admin)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()])->assertRedirect();
        $this->assertSame(1, LevelInterval::query()->where('min', 7782)->count());
    }

    public function test_a_level_that_has_its_interval_is_a_plain_link_and_one_without_is_a_post_only_for_who_may_create(): void
    {
        $withInterval = $this->tier(2, 7783);
        $without = $this->tier(2, 7784);
        $interval = LevelInterval::query()->create(['type' => 2, 'min' => 7783, 'max' => 7783, 'name' => 'own']);

        $viewOnly = $this->employeeWith(['browse-level', 'browse-reward-level-interval']);
        $html = $this->as($viewOnly)->get('/admin/vips?tab=Appsender&per_page=1000')->assertOk()->getContent();
        $this->assertStringContainsString('href="' . e(admin_url('reward_level_interval/' . $interval->id)) . '"', $html, 'the existing interval is a link');
        $this->assertStringNotContainsString('action="' . e(admin_url('level-rewards/' . $withInterval->id)) . '"', $html, 'no form where the interval exists');
        $this->assertStringNotContainsString('level-rewards/' . $without->id, $html, 'view-only: no create button');

        $creator = $this->employeeWith(['browse-level', 'browse-reward-level-interval', 'create-level-interval']);
        $html = $this->as($creator)->get('/admin/vips?tab=Appsender&per_page=1000')->assertOk()->getContent();
        $this->assertStringContainsString('action="' . e(admin_url('level-rewards/' . $without->id)) . '"', $html, 'who may create gets the create button');
    }

    public function test_the_create_press_is_refused_without_the_permissions(): void
    {
        $tier = $this->tier(2, 7785);
        $viewOnly = $this->employeeWith(['browse-reward-level-interval']);                                 // the panel refuses every write of a view-only role
        $writerNoCreate = $this->employeeWith(['browse-reward-level-interval', 'edit-level-interval']);  // may open, may not make
        $writerNoBrowse = $this->employeeWith(['edit-level']);                                            // may not even open

        foreach ([$viewOnly, $writerNoCreate, $writerNoBrowse] as $who) {
            $this->as($who)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()])->assertForbidden();
        }
        $this->assertSame(0, LevelInterval::query()->where('min', 7785)->count(), 'a refused press makes nothing');

        // the level has its interval now: who may browse opens it (the link), who may not is refused
        $interval = LevelInterval::query()->create(['type' => 2, 'min' => 7785, 'max' => 7785, 'name' => 'own']);
        $this->as($writerNoCreate)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()])->assertRedirect(admin_url('reward_level_interval/' . $interval->id));
        $this->as($writerNoBrowse)->post('/admin/level-rewards/' . $tier->id, ['_token' => csrf_token()])->assertForbidden();
        $this->as($viewOnly)->get('/admin/reward_level_interval/' . $interval->id)->assertOk();
    }
}
