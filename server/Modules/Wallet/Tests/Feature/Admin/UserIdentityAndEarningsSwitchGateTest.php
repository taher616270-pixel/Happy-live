<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Two P1 holes Youssef proved over HTTP in the N9 review (10-11): a panel account holding one unrelated grant
 * (edit-exchange) reached
 *   - PUT admin/users/{id} (the users form's update): rewrites name / email of any user = account takeover;
 *   - POST admin/send-request-transfer-earnings (UserController@transferSalary): flips the global earnings-transfer switch for every user.
 * the users form's update needs edit-users (the old one-off update-user route is gone, the form is the one door); the earnings switch is a global
 * money switch like its sibling stop_charge, platform administrators only.
 */
class UserIdentityAndEarningsSwitchGateTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    use ProvisionsAdminRbac, DatabaseTransactions;
    use \Tests\Concerns\IsolatesAppSettingsFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['users.phone']);
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        $this->backupAppSettingsFiles(json_encode(['transfer_salary' => '1'])); // legacy-alias: the stored settings key keeps its name (rows exist in every database)
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-hamza-emp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA hamza employee',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-hamza-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function platformAdmin(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-hamza-super-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA hamza super',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function victim(): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'QA-hamza-victim', 'uid' => (string) random_int(10000000, 99999999), 'phone' => '+19990000' . random_int(100, 999),
            'email' => 'victim' . uniqid() . '@example.test', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function takeOver(Admin $actor, int $userId, string $name = 'QA-renamed-1')
    {
        return $this->actingAs($actor, 'admin')->put('/admin/users/' . $userId, [
            'name' => $name, 'email' => 'attacker' . uniqid() . '@example.test',
        ]);
    }

    private function flipEarnings(Admin $actor)
    {
        return $this->actingAs($actor, 'admin')->post('/admin/send-request-transfer-earnings', ['earnings_transfer_enabled' => 'false']);
    }

    public function test_edit_users_and_the_platform_admin_may_edit_a_user(): void
    {
        $userId = $this->victim();
        $this->takeOver($this->employeeWith(['edit-users']), $userId)->assertStatus(302);
        $this->assertSame('QA-renamed-1', DB::table('users')->where('id', $userId)->value('name'));

        $other = $this->victim();
        $this->takeOver($this->platformAdmin(), $other, 'QA-renamed-2')->assertStatus(302);
        $this->assertSame('QA-renamed-2', DB::table('users')->where('id', $other)->value('name'));
    }

    public function test_only_a_platform_admin_flips_earnings_transfer_for_everybody(): void
    {
        if (! \Illuminate\Support\Facades\Route::has('admin.users.toggle-earnings-transfer')) {
            $this->markTestSkipped('the earnings-transfer switch route is the dollar wallet feature');
        }
        $this->flipEarnings($this->employeeWith(['edit-exchange']))->assertStatus(403);
        $this->flipEarnings($this->employeeWith(['edit-users', 'earnings-transfer-switch-users']))->assertStatus(403);
        $this->assertSame('1', (string) settings()->get('transfer_salary'), 'a refused flip changes nothing'); // legacy-alias: the stored settings key

        $this->flipEarnings($this->platformAdmin())->assertStatus(200);
        $this->assertSame('0', (string) settings()->get('transfer_salary')); // legacy-alias: the stored settings key
    }
}
