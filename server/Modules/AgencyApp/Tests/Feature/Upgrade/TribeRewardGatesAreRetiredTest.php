<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Upgrade;

use App\Support\FeatureRegistrations;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The gates of the removed tribe rewards add-on (owner 11-24) are retired by its parent, the agencies feature, through the one official path,
 * FeatureRegistrations::retiredPermissions: the permission seeder that runs on every deploy deletes their rows with every grant.
 */
final class TribeRewardGatesAreRetiredTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    public function test_the_agencies_feature_retires_the_add_ons_gates_and_no_feature_declares_them(): void
    {
        $retired = FeatureRegistrations::retiredPermissionSlugs();
        $this->assertCount(15, AgencyAppServiceProvider::RETIRED_TRIBE_REWARD_PERMISSIONS);
        foreach (AgencyAppServiceProvider::RETIRED_TRIBE_REWARD_PERMISSIONS as $slug) {
            $this->assertContains($slug, $retired, $slug);
        }
        // retiring a second add-on under its own key keeps the first one's (retiredPermissions replaces per key)
        foreach (AgencyAppServiceProvider::RETIRED_SALARY_WITHDRAWAL_PERMISSIONS as $slug) {
            $this->assertContains($slug, $retired, $slug);
        }

        $declared = [];
        foreach (glob(base_path('Modules/*/feature.json')) as $file) {
            foreach ((array) (json_decode((string) file_get_contents($file), true)['slots']['panel_permissions'] ?? []) as $p) {
                $declared[$p['key'] ?? ''] = basename(dirname($file));
            }
        }
        foreach (AgencyAppServiceProvider::RETIRED_TRIBE_REWARD_PERMISSIONS as $slug) {
            $this->assertArrayNotHasKey($slug, $declared, "{$slug} is retired and declared by " . ($declared[$slug] ?? ''));
        }
    }

    public function test_the_permission_seeder_deletes_the_retired_rows_with_their_grants(): void
    {
        $roleId = $this->adminRoleId('qa-tribe-gates-' . uniqid());
        $ids = [];
        foreach (['browse-tribe-periods', 'edit-tribe-tops', 'delete-tribe-rewards'] as $slug) {
            $ids[$slug] = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $ids[$slug], 'created_at' => now(), 'updated_at' => now()]);
        }

        (new PermissionTypeSeeder())->run();

        foreach ($ids as $slug => $id) {
            $this->assertFalse(DB::table('admin_permissions')->where('slug', $slug)->exists(), "{$slug} survived the seeder");
            $this->assertFalse(DB::table('admin_role_permissions')->where('permission_id', $id)->exists(), "a grant of {$slug} survived");
        }
    }
}
