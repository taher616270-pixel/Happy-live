<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Refunds;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Services\PaymentRefunds;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The refunds page moved from the Google Play add-on to this feature: the old table stays where it is, its rows are copied into the new one once however often the
 * migration runs, and the staff who held the old permission hold the new one.
 */
final class RefundsMigrationCopiesGoogleRowsOnceTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    private function migrate(): void
    {
        $migration = require module_path('PaymentGateways', 'Database/Migrations/2026_11_25_110000_copy_the_google_play_refunds_and_their_permission.php');
        $migration->up();
    }

    public function test_the_rows_are_copied_once_the_old_table_stays_and_the_permission_follows_the_roles(): void
    {
        $this->requireFeatures('PaymentGooglePlay');
        $token = 'tok.move-' . uniqid();
        DB::table('f_payment_google_play__refunds')->insert([
            'dedupe_key' => hash('sha256', $token . "\0GPA.move-1"), 'token_hash' => hash('sha256', $token), 'purchase_token' => $token, 'order_id' => 'GPA.move-1',
            'coins' => 500, 'usd' => 4.99, 'balance_at_record' => 700, 'was_test' => 0, 'received_by' => 'poll', 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_permissions')->updateOrInsert(['slug' => 'payment_google_play.browse-refunds'], ['name' => 'old', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('qa-move-refunds', ['name' => 'QA move refunds']);
        DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => DB::table('admin_permissions')->where('slug', 'payment_google_play.browse-refunds')->value('id')], ['created_at' => now(), 'updated_at' => now()]);
        $other = $this->adminRoleId('qa-move-refunds-none', ['name' => 'QA move none']);

        $this->migrate();
        $this->migrate();

        $rows = DB::table(PaymentRefunds::TABLE)->where('reference', $token)->get();
        $this->assertCount(1, $rows, 'run twice, copied once');
        $this->assertSame('google_pay', $rows[0]->gateway);
        $this->assertSame('GPA.move-1', $rows[0]->order_id);
        $this->assertSame(500, (int) $rows[0]->coins);
        $this->assertSame(PaymentRefunds::dedupeKey('google_pay', $token, 'GPA.move-1'), $rows[0]->dedupe_key);
        $this->assertSame(1, DB::table('f_payment_google_play__refunds')->where('purchase_token', $token)->count(), 'the old table is untouched');

        $permissionId = DB::table('admin_permissions')->where('slug', 'payment_gateways.browse-refunds')->value('id');
        $this->assertNotNull($permissionId);
        $this->assertTrue(DB::table('admin_role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists(), 'the role that saw the old page sees the new one');
        $this->assertFalse(DB::table('admin_role_permissions')->where('role_id', $other)->where('permission_id', $permissionId)->exists(), 'a role that did not see it still does not');
        $this->assertSame(1, DB::table('admin_role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->count());
    }

    public function test_a_row_recorded_again_by_the_service_after_the_copy_is_the_same_row(): void
    {
        $this->requireFeatures('PaymentGooglePlay');
        $token = 'tok.move-' . uniqid();
        DB::table('f_payment_google_play__refunds')->insert([
            'dedupe_key' => hash('sha256', $token . "\0GPA.move-2"), 'token_hash' => hash('sha256', $token), 'purchase_token' => $token, 'order_id' => 'GPA.move-2',
            'received_by' => 'poll', 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->migrate();

        $new = PaymentRefunds::record('google_pay', $token, 'GPA.move-2', ['google_pay'], PaymentRefunds::VIA_POLL, keepUnknown: true);

        $this->assertFalse($new, 'Google tells the same refund again after the move: it is not a new refund');
        $this->assertSame(1, DB::table(PaymentRefunds::TABLE)->where('reference', $token)->count());
    }
}
