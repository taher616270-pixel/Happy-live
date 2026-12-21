<?php

namespace Tests\Feature\Admin;

use App\Admin\Controllers\MenuController;
use App\Admin\Support\BasePermissions;
use App\Support\FeatureRegistrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The permission picker of auth/menu offers what the role form offers: the base's permissions and the installed features' own, never the rows a
 * feature that is not installed (or retired) left in admin_permissions.
 */
class MenuPermissionPickerOffersInstalledOnlyTest extends TestCase
{
    use DatabaseTransactions;

    private function permission(string $slug, string $name): void
    {
        DB::table('admin_permissions')->insert(['name' => $name, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<string> */
    private function picker(): array
    {
        BasePermissions::forgetOwners();

        return array_column($this->app->make(MenuController::class)->offeredPermissions(), 'slug');
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_a_permission_a_missing_feature_left_behind_is_not_offered(): void
    {
        $slug = $this->aSlugOnlyAClosedFeatureDeclares();
        $this->permission($slug, 'QA Closed Feature Permission');
        $this->permission('browse-qa-base-own', 'QA Base Own Permission');
        DB::table('admin_permissions')->where('slug', 'browse-users')->exists() || $this->permission('browse-users', 'QA Browse users');

        $html = $this->picker();

        $this->assertContains('browse-users', $html, 'a permission of the base\'s own tree stays');
        $this->assertNotContains('browse-qa-base-own', $html, 'a row nobody declares and the base does not plant is stale');
        $this->assertNotContains($slug, $html);
    }

    public function test_a_stale_row_no_feature_declares_and_outside_the_base_tree_is_not_offered_by_the_menu_picker_or_the_role_form(): void
    {
        $this->permission('browse-widget-history', 'Browse widget history');
        DB::table('admin_permissions')->where('slug', 'browse-users')->exists() || $this->permission('browse-users', 'QA Browse users');

        $this->assertNotContains('browse-widget-history', $this->picker());
        $this->assertContains('browse-users', $this->picker());
        $offered = BasePermissions::offered(\App\Models\Permission::whereIn('slug', ['browse-widget-history', 'browse-users'])->get());
        $this->assertSame(['browse-users'], $offered->pluck('slug')->all());
    }

    public function test_every_row_a_base_alone_plants_is_in_the_base_tree(): void
    {
        $base = \Database\Seeders\PermissionTypeSeeder::baseSlugs();
        foreach (['*', 'browse-dashboard', 'browse-users', 'edit-users', 'create-roles', 'browse-translations', 'languages-delete-translations', 'delete-user-account-switch-deleted-accounts', 'create-users-devices', 'edit-update_setting_button', 'browse-default-screen-settings'] as $slug) {
            $this->assertArrayHasKey($slug, $base, $slug);
        }
        $this->assertArrayNotHasKey('browse-widget-history', $base);
    }

    public function test_a_retired_permission_is_not_offered(): void
    {
        $this->permission('qa-retired-permission', 'QA Retired Permission');
        FeatureRegistrations::retiredPermissions('qa-probe', ['qa-retired-permission']);

        try {
            $this->assertNotContains('qa-retired-permission', $this->picker());
        } finally {
            FeatureRegistrations::retiredPermissions('qa-probe', []);
        }
    }

    private function aSlugOnlyAClosedFeatureDeclares(): string
    {
        $enabled = fn (string $m): bool => \Nwidart\Modules\Facades\Module::has($m) && \Nwidart\Modules\Facades\Module::isEnabled($m);
        foreach (BasePermissions::owners() as $slug => $modules) {
            if (array_filter($modules, $enabled) === []) {
                return (string) $slug;
            }
        }
        $this->markTestSkipped('every feature on disk is installed here');
    }
}
