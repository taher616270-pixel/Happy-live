<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Entities\UserWithdrawal;
use Tests\TestCase;

/**
 * A withdrawal request holds the user's money until approve or reject: the panel's generic delete must not remove it,
 * a platform administrator included. The wallet lists it as a never-deletable model (and as platform-only, so the
 * allow-list audit finds an owner). Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s.
 */
final class WithdrawalIsNeverDeletedByTheGenericDeleteTest extends TestCase
{
    use DatabaseTransactions;
    use \Tests\Concerns\ProvisionsAdminRbac;

    public function test_the_wallet_lists_the_withdrawal_request_as_never_deletable_and_platform_only(): void
    {
        $this->assertContains(UserWithdrawal::class, HandleActionPolicy::neverDeletableModels());
        $this->assertSame('wallet', HandleActionRegistry::listedBy('neverDeletableModels', UserWithdrawal::class));
        $this->assertContains(UserWithdrawal::class, HandleActionPolicy::platformOnlyModels());
        $this->assertArrayNotHasKey(UserWithdrawal::class, HandleActionPolicy::deletePermissions());
    }

    public function test_a_platform_administrator_deleting_a_withdrawal_through_the_generic_delete_is_refused_and_the_row_stays(): void
    {
        $userId = (int) \App\Models\User::factory()->create()->id;
        $id = (int) DB::table('user_withdrawals')->insertGetId(['user_id' => $userId, 'amount' => 10, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'wd-del-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'WD', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $admin = Admin::findOrFail($adminId);
        $this->assertTrue($admin->isPlatformAdmin(), 'control: the actor is a platform administrator');

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', ['_action' => 'Encore_Admin_Grid_Actions_Delete', '_model' => str_replace(chr(92), '_', UserWithdrawal::class), '_key' => $id])
            ->assertForbidden();

        $this->assertTrue(DB::table('user_withdrawals')->where('id', $id)->exists(), 'the withdrawal request was deleted');
    }
}
