<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Modules\PaymentGateways\Admin\Actions\ApproveAgencyTopupAction;
use Modules\PaymentGateways\Admin\Actions\ApproveAgencyWithdrawAction;
use Modules\PaymentGateways\Admin\Actions\RejectAgencyTopupAction;
use Modules\PaymentGateways\Admin\Actions\RejectAgencyWithdrawAction;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;
use Modules\PaymentGateways\Services\AgencyTopupService;
use Modules\PaymentGateways\Services\AgencyWithdrawService;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The four decision buttons through handle(), the way _handle_action_ posts to them on its own (it never passes the screen that drew the button, so
 * authorize() is not asked): a staff account of another panel (country) holding the permission is answered with an error and the service is never
 * called, whatever the button; the same press by the panel's own staff holding the permission does reach the service (so the refusal is the guard's, not
 * a press that never gets through).
 */
final class AgencyRequestDecisionHandleTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const TOPUP = 'payment_gateways.agency-topup-approve';

    private const WITHDRAW = 'payment_gateways.agency-withdraw-approve';

    private function admin(string $type, string $permission): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-decide-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA decide', 'type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId('qa-dec-' . $type . '-' . (str_contains($permission, 'topup') ? 'top' : 'wd'), ['name' => 'QA decide']);
        $permissionId = DB::table('admin_permissions')->where('slug', $permission)->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => $permission, 'slug' => $permission, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $admin = Admin::find($id);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /** @return array<string, array{0:class-string,1:string,2:class-string,3:class-string}> action, its permission, its service, its model */
    public static function actions(): array
    {
        return [
            'approve top-up' => [ApproveAgencyTopupAction::class, self::TOPUP, AgencyTopupService::class, AgencyTopupRequest::class],
            'reject top-up' => [RejectAgencyTopupAction::class, self::TOPUP, AgencyTopupService::class, AgencyTopupRequest::class],
            'approve withdraw' => [ApproveAgencyWithdrawAction::class, self::WITHDRAW, AgencyWithdrawService::class, AgencyWithdrawRequest::class],
            'reject withdraw' => [RejectAgencyWithdrawAction::class, self::WITHDRAW, AgencyWithdrawService::class, AgencyWithdrawRequest::class],
        ];
    }

    private function press(string $action, string $model): string
    {
        $row = new $model();
        $row->id = 4242;

        return json_encode((new $action())->handle($row, Request::create('/', 'POST', ['reason' => 'x']))->send()->getData(true), JSON_UNESCAPED_UNICODE);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function test_an_account_of_another_panel_holding_the_permission_is_refused_and_the_service_is_never_called(string $action, string $permission, string $service, string $model): void
    {
        $this->admin('country', $permission);
        $this->mock($service, fn (MockInterface $m) => $m->shouldNotReceive('decide'));

        $answer = $this->press($action, $model);

        $this->assertStringContainsString(json_encode(__('you dont have permission'), JSON_UNESCAPED_UNICODE), $answer);
        $this->assertStringContainsString('error', $answer);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function test_an_account_without_the_permission_is_refused_and_the_service_is_never_called(string $action, string $permission, string $service, string $model): void
    {
        $this->admin('employee', $permission === self::TOPUP ? self::WITHDRAW : self::TOPUP);
        $this->mock($service, fn (MockInterface $m) => $m->shouldNotReceive('decide'));

        $this->assertStringContainsString(json_encode(__('you dont have permission'), JSON_UNESCAPED_UNICODE), $this->press($action, $model));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function test_the_panels_own_staff_with_the_permission_reaches_the_service_once(string $action, string $permission, string $service, string $model): void
    {
        $admin = $this->admin('employee', $permission);
        $seen = [];
        $this->mock($service, function (MockInterface $m) use (&$seen, $model) {
            $m->shouldReceive('decide')->once()->andReturnUsing(function (int $id, bool $approve, int $adminId) use (&$seen, $model) {
                $seen = [$id, $adminId];

                return new $model();
            });
        });

        $answer = $this->press($action, $model);

        $this->assertSame([4242, (int) $admin->id], $seen, 'the press reached the service with the request and the admin who pressed');
        $this->assertStringNotContainsString(json_encode(__('you dont have permission'), JSON_UNESCAPED_UNICODE), $answer);
    }
}
