<?php

namespace Modules\AgencyApp\Tests\Feature\Upgrade;

use App\Support\FeatureRegistrations;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The gates of the removed salary withdrawal add-on are retired by its parent (the agencies feature) through the one official path,
 * FeatureRegistrations::retiredPermissions: the permission seeder that runs on every deploy deletes their rows with every grant. The
 * user-withdrawal gates stay: the wallet's withdrawal queue still checks them.
 */
final class OldSalaryWithdrawalGatesAreRetiredTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;

    private const KEPT = ['browse-user-withdrawal', 'create-user-withdrawal', 'delete-user-withdrawal', 'edit-user-withdrawal', 'show-user-withdrawal',
        'browse-internal-sales-system-report', 'browse-settings', 'browse-salaries'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    public function test_the_agencies_feature_retires_the_add_ons_gates_and_nothing_still_in_use(): void
    {
        $retired = FeatureRegistrations::retiredPermissionSlugs();
        foreach (AgencyAppServiceProvider::RETIRED_SALARY_WITHDRAWAL_PERMISSIONS as $slug) {
            $this->assertContains($slug, $retired, $slug);
        }
        foreach (self::KEPT as $slug) {
            $this->assertNotContains($slug, $retired, "{$slug} is still checked by a screen");
        }

        $declared = [];
        foreach (glob(base_path('Modules/*/feature.json')) as $file) {
            foreach ((array) (json_decode((string) file_get_contents($file), true)['slots']['panel_permissions'] ?? []) as $p) {
                $declared[$p['key'] ?? ''] = basename(dirname($file));
            }
        }
        foreach ($retired as $slug) {
            $this->assertArrayNotHasKey($slug, $declared, "{$slug} is retired and declared by " . ($declared[$slug] ?? ''));
        }
    }

    public function test_the_permission_seeder_deletes_the_retired_rows_with_their_grants_and_keeps_the_wallets(): void
    {
        $roleId = $this->adminRoleId('qa-old-salary-gates-' . uniqid());
        $ids = [];
        foreach (['browse-earning-withdrawal-requests', 'edit-withdraw-type', 'show-transaction-request-problem', 'delete-internal-sales-system-report', 'browse-user-withdrawal'] as $slug) {
            $ids[$slug] = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $ids[$slug], 'created_at' => now(), 'updated_at' => now()]);
        }

        (new PermissionTypeSeeder())->run();

        foreach (['browse-earning-withdrawal-requests', 'edit-withdraw-type', 'show-transaction-request-problem', 'delete-internal-sales-system-report'] as $slug) {
            $this->assertFalse(DB::table('admin_permissions')->where('slug', $slug)->exists(), "{$slug} survived the seeder");
            $this->assertFalse(DB::table('admin_role_permissions')->where('permission_id', $ids[$slug])->exists(), "a grant of {$slug} survived");
        }
        $this->assertTrue(DB::table('admin_role_permissions')->where(['role_id' => $roleId, 'permission_id' => $ids['browse-user-withdrawal']])->exists(), 'the wallet queue gate and its grant stay');
    }
}
