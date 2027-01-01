<?php

namespace Modules\Vip\Tests\Feature\Rbac;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Admin\Selectables\OVips;
use Modules\Vip\Providers\VipServiceProvider;
use Modules\Vip\Support\RewardScreens;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The ranking prize form (screen `ranking-types`) offers a VIP level as a prize through the OVips picker, which the form hands to the panel's
 * `_handle_selectable_` executor. The executor opens a picker only for a screen the feature that owns it listed (HandleActionRegistry),
 * so a staff account holding `create-ranking-types` or `edit-ranking-types` (and nothing else) was refused the VIP picker with 403 while the
 * ware and badge pickers of the same form opened. The VIP lists the screen now, like the other pickers the form uses.
 *
 * The screens come from slot `reward.screen`, which each reward form's feature registers: a screen whose feature is not on the server (or
 * does not register) is refused, the daily task reward included when its feature registers it.
 *
 * Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s and kills the PHPUnit process.
 */
final class VipLevelPickerIsOfferedOnTheRankingRewardScreenTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PICKER = '/admin/_handle_selectable_?selectable=Modules_Vip_Admin_Selectables_OVips';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        Cache::flush();
        foreach (['ranking-types', 'daily-task-reward'] as $screen) {
            PanelSlots::forget(RewardScreens::PLACE, $screen);
        }
        PanelSlots::register(RewardScreens::PLACE, 'ranking-types', 'vip', []);
        $this->relist();
    }

    protected function tearDown(): void
    {
        foreach (['ranking-types', 'daily-task-reward'] as $screen) {
            PanelSlots::forget(RewardScreens::PLACE, $screen);
        }
        $this->relist();
        parent::tearDown();
    }

    private function relist(): void
    {
        HandleActionRegistry::flush();
        VipServiceProvider::registerHandleActions();
    }

    private function employee(string ...$slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-vip-pick-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VIP-PICK', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function open(Admin $actor)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get(self::PICKER);
    }

    public function test_the_vip_lists_exactly_the_screens_that_registered(): void
    {
        // other features register reward screens of their own (cp-level, daily-gift, ...): the ranking screen must be among them, not the only one
        PanelSlots::register(RewardScreens::PLACE, 'qa-other-reward-screen', 'vip', []);
        $this->relist();

        try {
            $this->assertContains('ranking-types', HandleActionPolicy::selectables()[OVips::class]);
            $this->assertContains('qa-other-reward-screen', HandleActionPolicy::selectables()[OVips::class]);
            $this->assertEqualsCanonicalizing(RewardScreens::names(), HandleActionPolicy::selectables()[OVips::class]);
        } finally {
            PanelSlots::forget(RewardScreens::PLACE, 'qa-other-reward-screen');
        }
    }

    public function test_the_daily_task_reward_screen_opens_the_picker_when_its_feature_registers_it_and_not_otherwise(): void
    {
        $this->open($this->employee('create-daily-task-reward'))->assertForbidden();

        PanelSlots::register(RewardScreens::PLACE, 'daily-task-reward', 'vip', []);
        $this->relist();

        $this->open($this->employee('create-daily-task-reward'))->assertOk();
    }

    public function test_a_staff_account_that_can_only_create_or_edit_ranking_rewards_opens_the_vip_picker(): void
    {
        $this->open($this->employee('create-ranking-types'))->assertOk();
        $this->open($this->employee('edit-ranking-types'))->assertOk();
    }

    public function test_the_picker_stays_closed_to_a_screen_that_does_not_offer_it(): void
    {
        // a staff account of a screen the VIP picker is not listed for
        $this->open($this->employee('edit-gift'))->assertForbidden();
        $this->open($this->employee('browse-ranking-types'))->assertForbidden();
    }
}
