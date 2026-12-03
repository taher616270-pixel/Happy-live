<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Contracts\WareCatalog;
use Modules\Mall\Providers\MallServiceProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The grid of products a prize form opens in a modal (the Rewards forms pick the product with it, on every surface) is an allow-listed
 * selectable: an admin who is not a platform administrator may open it only from the create/edit permission of a screen that lists it.
 * The ranking types screen picks products with it, so a limited admin who may edit ranking types must be able to choose the product of a prize.
 */
class WarePickerAllowListTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** an admin who is not a platform administrator and holds exactly these permissions */
    private function adminHolding(string ...$slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-picker-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-PICKER', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-picker-role-' . substr(md5((string) $id), 0, 8));
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id') ?? DB::table('admin_permissions')->insertGetId([
                'name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('admin_role_users')->insert(['user_id' => $id, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function refusal(Admin $admin, string $kind = WareCatalog::PICK_ALL): ?string
    {
        return HandleActionPolicy::refusalForScreenClass($admin, HandleActionPolicy::selectables(), app(WareCatalog::class)->picker($kind));
    }

    protected function tearDown(): void
    {
        foreach (['qa-daily-task-reward', 'qa-by-type-screen'] as $key) {
            PanelSlots::forget('reward.screen', $key);
        }
        $this->reload();
        parent::tearDown();
    }

    private function reload(): void
    {
        HandleActionRegistry::flush();
        MallServiceProvider::registerBagHandleActions();
    }

    public function test_a_screen_whose_feature_registered_it_may_open_the_product_picker(): void
    {
        PanelSlots::register('reward.screen', 'qa-daily-task-reward', 'mall', []);
        $this->reload();

        $this->assertNull($this->refusal($this->adminHolding('edit-qa-daily-task-reward')));
        $this->assertNull($this->refusal($this->adminHolding('create-qa-daily-task-reward')));
    }

    public function test_a_screen_nobody_registered_is_refused_even_if_it_was_once_in_a_hard_coded_list(): void
    {
        $this->reload();

        $this->assertNotNull($this->refusal($this->adminHolding('edit-milestone')), 'a screen of a feature that did not register still opens the picker');
        $this->assertNotNull($this->refusal($this->adminHolding('edit-tribe-rewards')));
    }

    public function test_an_admin_with_no_permission_of_a_screen_that_lists_the_picker_is_refused(): void
    {
        PanelSlots::register('reward.screen', 'qa-daily-task-reward', 'mall', []);
        $this->reload();

        $this->assertNotNull($this->refusal($this->adminHolding('edit-something-else')));
        $this->assertNotNull($this->refusal($this->adminHolding('browse-qa-daily-task-reward')), 'browsing a screen is not editing it');
    }

    /** the by-type grid is another class than the all-products grid: only a screen that says it draws it may open it */
    public function test_the_by_type_grid_opens_only_from_a_screen_that_says_it_draws_it(): void
    {
        PanelSlots::register('reward.screen', 'qa-daily-task-reward', 'mall', []);
        PanelSlots::register('reward.screen', 'qa-by-type-screen', 'mall', ['ware_picker' => 'by_type']);
        $this->reload();

        $this->assertNotNull($this->refusal($this->adminHolding('edit-qa-daily-task-reward'), WareCatalog::PICK_BY_TYPE));
        $this->assertNull($this->refusal($this->adminHolding('edit-qa-by-type-screen'), WareCatalog::PICK_BY_TYPE));
        $this->assertNotNull($this->refusal($this->adminHolding('edit-qa-by-type-screen'), WareCatalog::PICK_ALL));
    }

    public function test_the_provider_names_no_reward_screen(): void
    {
        $source = (string) file_get_contents(module_path('Mall', 'Providers/MallServiceProvider.php'));
        foreach (['daily-gift', 'milestone', 'ranking-types', 'roles-reward', 'tribe-rewards', 'super-package-reward', 'weekly_cp_gift'] as $screen) {
            $this->assertStringNotContainsString("'{$screen}'", $source);
        }
    }
}
