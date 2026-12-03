<?php

namespace Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The one install path nobody exercised: a brand new database.
 *
 * The first panel account is planted by Database\Seeders\PlatformAdminSeeder (`db:seed`, and `admin:install`, which is the same seeder:
 * the package's own installer, which planted admin/admin, is replaced by App\Console\Commands\PlatformAdminInstall).
 *
 * It has no default password: ADMIN_INITIAL_PASSWORD (12+ characters) or a generated one shown once. Its guard is deliberately narrow
 * (admin_users empty): it never touches an account that is there.
 */
class FreshInstallAdminAccessTest extends RegressionTestCase
{
    protected function requiredTables(): array
    {
        return ['users'];
    }

    private const SUPER_SLUGS = ['admin', 'administrator', 'developer'];

    protected function setUp(): void
    {
        parent::setUp();

        $tables = [
            'admin_users', 'admin_roles', 'admin_permissions',
            'admin_role_users', 'admin_role_permissions',
        ];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
    }

    // --------------------------------- helpers ---------------------------------

    /**
     * Reduce the test schema to the state a brand new database is in: no admin
     * accounts, no super role, no wildcard grant. Rolled back by
     * DatabaseTransactions.
     */
    private function emptyToFreshInstall(): void
    {
        $superRoleIds = DB::table('admin_roles')->whereIn('slug', self::SUPER_SLUGS)->pluck('id');
        $wildcardIds = DB::table('admin_permissions')->where('slug', '*')->pluck('id');

        DB::table('admin_role_users')->delete();
        DB::table('admin_role_permissions')->whereIn('permission_id', $wildcardIds)->delete();
        DB::table('admin_roles')->whereIn('id', $superRoleIds)->delete();
        DB::table('admin_users')->delete();

        $this->forgetPermissionCaches();
    }

    private function withInitialPassword(?string $password): void
    {
        config(['admin.initial_password' => $password ?? '', 'admin.initial_email' => 'first-admin@example.test']);
    }

    protected function tearDown(): void
    {
        $this->withInitialPassword(null);
        parent::tearDown();
    }

    public function test_a_weak_initial_password_stops_the_install_and_creates_no_account(): void
    {
        foreach (['admin', 'short-pass', 'ADMIN'] as $weak) {
            $this->emptyToFreshInstall();
            $this->withInitialPassword($weak);

            try {
                $this->runPlatformAdminSeeder();
                $this->fail("'{$weak}' must be refused");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('ADMIN_INITIAL_PASSWORD', $e->getMessage());
            }
            $this->assertSame(0, DB::table('admin_users')->count(), 'no account with a weak password');
        }
    }

    private function runPlatformAdminSeeder(): void
    {
        (new \Database\Seeders\PlatformAdminSeeder())->run();

        $this->forgetPermissionCaches();
    }

    /**
     * Admin::allPermissions() memoises per admin id, so an assertion made after
     * a role reshuffle would otherwise read the set cached before it.
     */
    private function forgetPermissionCaches(): void
    {
        Cache::flush();
        Admin::flushAllCachedPermissions();
    }

}
