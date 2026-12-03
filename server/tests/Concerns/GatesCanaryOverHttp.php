<?php

namespace Tests\Concerns;

use App\Models\Admin;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Support\Facades\DB;

/**
 * The shared half of the canary-gate tests: a class using it declares CANARY_PAGES (slug => URL it opens), NEAR_MISS_SLUGS
 * (a slug the code does not enforce => the page it must not open) and UNRELATED_SLUG (a real slug that is none of the gates),
 * and gets the three proofs over HTTP. The base file proves users and settings; each feature proves its own.
 */
trait GatesCanaryOverHttp
{
    private static bool $deploySurfaceProvisioned = false;

    /** @var int[] */
    private array $createdAdminIds = [];

    /** @var int[] */
    private array $createdRoleIds = [];

    /** @var int[] */
    private array $createdPermissionIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs the MySQL admin schema (admin_permissions/admin_roles).');
        }

        // Same reasoning as AdminPermissionCoverageTest: the canary rows are a
        // deploy artefact, not a migration one. Seeded here rather than
        // inherited so this file has no ordering dependency on that class.
        if (! self::$deploySurfaceProvisioned) {
            self::$deploySurfaceProvisioned = true;
            $this->seed(PermissionTypeSeeder::class);
        }
    }

    /**
     * No DatabaseTransactions: PermissionTypeSeeder opens with TRUNCATE on
     * permission_types/role_categories, and TRUNCATE implicitly commits in
     * MySQL, so a wrapping transaction would be torn in half. Fixtures are
     * removed by hand instead.
     */
    protected function tearDown(): void
    {
        if ($this->createdRoleIds !== []) {
            DB::table('admin_role_permissions')->whereIn('role_id', $this->createdRoleIds)->delete();
            DB::table('admin_role_users')->whereIn('role_id', $this->createdRoleIds)->delete();
            DB::table('admin_roles')->whereIn('id', $this->createdRoleIds)->delete();
        }

        if ($this->createdAdminIds !== []) {
            DB::table('admin_users')->whereIn('id', $this->createdAdminIds)->delete();
        }

        if ($this->createdPermissionIds !== []) {
            DB::table('admin_permissions')->whereIn('id', $this->createdPermissionIds)->delete();
        }

        parent::tearDown();
    }

    public static function canaryPages(): array
    {
        $cases = [];

        foreach (self::CANARY_PAGES as $slug => $url) {
            $cases[$slug] = [$slug, $url];
        }

        return $cases;
    }

    public static function nearMissSlugs(): array
    {
        $cases = [];

        foreach (self::NEAR_MISS_SLUGS as $slug => $url) {
            $cases[$slug] = [$slug, $url];
        }

        return $cases;
    }

    /**
     * @dataProvider canaryPages
     */
    public function test_an_employee_holding_the_slug_opens_the_page(string $slug, string $url): void
    {
        $employee = $this->makeEmployee('canary-ok', [$slug]);

        $this->actingAs($employee, 'admin')
            ->get($url)
            ->assertOk();
    }

    /**
     * @dataProvider canaryPages
     */
    public function test_an_employee_without_the_slug_is_refused(string $slug, string $url): void
    {
        $employee = $this->makeEmployee('canary-low', [self::UNRELATED_SLUG]);

        $this->actingAs($employee, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get($url)
            ->assertForbidden();
    }

    /**
     * @dataProvider nearMissSlugs
     */
    public function test_a_near_miss_slug_does_not_open_the_page(string $slug, string $url): void
    {
        $employee = $this->makeEmployee('canary-nearmiss', [$this->plantThrowawayPermission($slug)]);

        $this->actingAs($employee, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get($url)
            ->assertForbidden();
    }

    /**
     * @param string[] $permissionSlugs
     */
    private function makeEmployee(string $tag, array $permissionSlugs): Admin
    {
        $suffix = uniqid();

        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email'   => $tag . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'Karim ' . $tag,
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdAdminIds[] = $adminId;

        $roleId = $this->adminRoleId($tag . '-' . $suffix, ['name' => 'Karim ' . $tag]);
        $this->createdRoleIds[] = $roleId;

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissionSlugs as $slug) {
            // Strict lookup, never get-or-create. A helper that plants the row
            // it is about to grant is exactly how these four slugs stayed
            // invisible to every other permission test in this suite.
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');

            $this->assertNotNull(
                $permissionId,
                "admin_permissions has no row for the slug [{$slug}] - the page it gates is "
                . 'super-only and cannot be granted to anyone on the role screen.'
            );

            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => (int) $permissionId,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        Admin::flushAllCachedPermissions();

        return Admin::find($adminId);
    }

    /**
     * The near-miss rows do not exist (that is the point), so they are created
     * for the length of the test and dropped in tearDown.
     */
    private function plantThrowawayPermission(string $slug): string
    {
        $this->assertNull(
            DB::table('admin_permissions')->where('slug', $slug)->value('id'),
            "[{$slug}] is a real seeded slug, so it is not a near miss - pick another."
        );

        $this->createdPermissionIds[] = (int) DB::table('admin_permissions')->insertGetId([
            'name'        => $slug,
            'slug'        => $slug,
            'http_method' => '',
            'http_path'   => '',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return $slug;
    }
}
