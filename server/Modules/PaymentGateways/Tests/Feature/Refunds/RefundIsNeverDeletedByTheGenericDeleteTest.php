<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Refunds;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\PaymentRefund;
use Tests\TestCase;

/**
 * The refunds log is what the admin acts on (owner 11-21 and 11-25): the panel's generic delete must not remove a row, a platform administrator included.
 * Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s.
 */
final class RefundIsNeverDeletedByTheGenericDeleteTest extends TestCase
{
    use DatabaseTransactions;
    use \Tests\Concerns\ProvisionsAdminRbac;

    public function test_the_feature_lists_the_refund_as_never_deletable_and_platform_only(): void
    {
        $this->assertContains(PaymentRefund::class, HandleActionPolicy::neverDeletableModels());
        $this->assertSame('payment_gateways', HandleActionRegistry::listedBy('neverDeletableModels', PaymentRefund::class));
        $this->assertContains(PaymentRefund::class, HandleActionPolicy::platformOnlyModels());
    }

    public function test_a_platform_administrator_deleting_a_refund_through_the_generic_delete_is_refused_and_the_row_stays(): void
    {
        $id = (int) DB::table('f_payment_gateways__refunds')->insertGetId(['dedupe_key' => str_repeat('a', 64), 'token_hash' => str_repeat('b', 64), 'gateway' => 'strip', 'reference' => 't', 'received_by' => 'webhook', 'created_at' => now(), 'updated_at' => now()]);
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'gp-del-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'GP', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $admin = Admin::findOrFail($adminId);
        $this->assertTrue($admin->isPlatformAdmin(), 'control: the actor is a platform administrator');

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', ['_action' => 'Encore_Admin_Grid_Actions_Delete', '_model' => str_replace(chr(92), '_', PaymentRefund::class), '_key' => $id])
            ->assertForbidden();

        $this->assertTrue(DB::table('f_payment_gateways__refunds')->where('id', $id)->exists(), 'the refund row was deleted');
    }
}
