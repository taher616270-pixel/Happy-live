<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Models\Admin;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Targets\Tests\Concerns\PurgesUnitTargetPolicyTables;
use Tests\TestCase;

/**
 * TRUNCATE is not a DELETE and fires no trigger: it wiped the whole policy
 * history silently and left a live, empty table, with inForceAt() answering
 * null afterwards. The foreign key from the switch audit is what refuses it.
 *
 * this case lived in UnitTargetPolicyTest,
 * under DatabaseTransactions. TRUNCATE is DDL, and MySQL implicitly COMMITS the
 * open transaction before running it, so the case committed its fixtures (and
 * the admin its setUp made) and the rest of that file's isolation depended on
 * what ran before it. It is its own class now, with no wrapping transaction to
 * break: it commits on purpose, starts from a known-empty history, and removes
 * everything it wrote in tearDown.
 */
class UnitTargetPolicyTruncateTest extends TestCase
{
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;
    use PurgesUnitTargetPolicyTables;

    private ?int $adminId = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'unit_target_policies', 'unit_target_system_changes', 'settings'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles();

        Cache::flush();
        Cache::forever('host_agency', 1);

        $this->resetPolicyState();

        $this->adminId = DB::table('admin_users')->insertGetId([
            'email' => 'i215_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'proof',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $this->adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->adminId !== null) {
            DB::table('admin_role_users')->where('user_id', $this->adminId)->delete();
            DB::table('admin_users')->where('id', $this->adminId)->delete();
        }

        if (Schema::hasTable('unit_target_policies')) {
            $this->resetPolicyState();
        }

        $this->restoreAppSettingsFiles();

        parent::tearDown();
    }

    private function resetPolicyState(): void
    {
        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();
        $this->purgeUnitTargetPolicyTables();
        Cache::flush();
        Cache::forever('host_agency', 1);
    }

    public function test_the_policy_history_cannot_be_truncated(): void
    {
        // a version in force (the old unit screen that wrote it is retired with the target pages: written through the model)
        $policy = new UnitTargetPolicy(['unit_diamonds' => '10000', 'unit_amount' => '1.0000', 'agency_amount' => '0.1000', 'bd_amount' => '0.0500',
            'agency_percent' => '0', 'bd_percent' => '0', 'effective_from' => \Carbon\Carbon::now()->format('Y-m-d H:i:s')]);
        $policy->created_by = $this->adminId;
        $policy->validatedAt = \Carbon\Carbon::now();
        $policy->save();

        $before = UnitTargetPolicy::query()->count();
        $this->assertSame(1, $before, 'the fixture version was not saved, so the refusal below would prove nothing');

        try {
            DB::statement('TRUNCATE TABLE unit_target_policies');
            $this->fail('the policy history was truncated');
        } catch (\Illuminate\Database\QueryException) {
            // expected: MySQL refuses to truncate a table a foreign key names
        }

        $this->assertSame($before, UnitTargetPolicy::query()->count());
        $this->assertNotNull(UnitTargetPolicy::inForceAt());
    }
}
