<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Admin\Actions\LinkRowAction;
use App\Admin\Support\HandleActionPolicy;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;
use Modules\PaymentGateways\Entities\AgentEarningWithdrawalRequest;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The panel's allow list for what this feature lists: the approval records of money are never deleted from a screen (a platform
 * administrator only), and the users grid's report line is run by the holder of the report permission on a user row, nobody else.
 * Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s and kills PHPUnit.
 */
class MoneyApprovalRecordsHandleActionGuardTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function employeeHolding(string ...$slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-money-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA money', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function send(Admin $actor, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/admin/_handle_action_', $data);
    }

    private function genericDelete(string $model, int $key): array
    {
        return ['_action' => 'Encore_Admin_Grid_Actions_Delete', '_model' => str_replace(chr(92), '_', $model), '_key' => $key];
    }

    public function test_no_employee_deletes_an_approval_record_of_money_through_the_generic_delete(): void
    {
        // the delete slug of the screen that lists each record: what a mistaken move into deletePermissions would accept
        $actor = $this->employeeHolding('delete-agency-topup-requests', 'delete-agency-withdraw-requests', 'delete-internal-sales-system-report', 'delete-agent-earning-withdrawal-requests', 'delete-agent-requests-history');

        foreach ([AgencyTopupRequest::class, AgencyWithdrawRequest::class, AgentEarningWithdrawalRequest::class] as $model) {
            $this->send($actor, $this->genericDelete($model, 987654))->assertForbidden();
            $this->assertNull(HandleActionPolicy::deletePermissions()[$model] ?? null, "{$model} was given an owner screen for the generic delete");
            $this->assertContains($model, HandleActionPolicy::platformOnlyModels());
        }

        $control = (int) DB::table('delete_accounts')->insertGetId(['title' => 'qa', 'created_at' => now(), 'updated_at' => now()]);
        $holder = $this->employeeHolding('delete-delete-account-details');
        $this->send($holder, $this->genericDelete(\App\Models\DeleteAccount::class, $control))->assertOk();
        $this->assertFalse(DB::table('delete_accounts')->where('id', $control)->exists(), 'control: a listed model is deleted by the holder of its slug');
    }

    public function test_the_link_row_action_runs_for_the_report_permission_on_a_user_row_only(): void
    {
        $user = new User();
        $holder = $this->employeeHolding('history-switch-charge-to-user');
        $other = $this->employeeHolding('edit-gift');

        $this->assertNull(HandleActionPolicy::refusal($holder, LinkRowAction::class, User::class, fn () => $user), 'control: the holder of the permission runs it on a user row');
        $this->assertNotNull(HandleActionPolicy::refusal($other, LinkRowAction::class, User::class, fn () => $user), 'an employee without the report permission');
        $this->assertNotNull(HandleActionPolicy::refusal($holder, LinkRowAction::class, \App\Models\DeleteAccount::class, fn () => $user), 'the line is not rendered on another model');
        $this->assertNotNull(HandleActionPolicy::refusal($holder, LinkRowAction::class, null, fn () => $user), 'a model must be named');
    }

    public function test_the_link_row_action_is_refused_over_http_without_the_permission_or_on_another_model(): void
    {
        $userId = (int) DB::table('users')->insertGetId(['name' => 'qa-link', 'uid' => random_int(10000000, 99999999), 'is_super_admin' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $action = str_replace(chr(92), '_', LinkRowAction::class);

        $this->send($this->employeeHolding('edit-gift'), ['_action' => $action, '_model' => 'App_Models_User', '_key' => $userId])->assertForbidden();
        $this->send($this->employeeHolding('history-switch-charge-to-user'), ['_action' => $action, '_model' => 'App_Models_DeleteAccount', '_key' => $userId])->assertForbidden();
    }
}
