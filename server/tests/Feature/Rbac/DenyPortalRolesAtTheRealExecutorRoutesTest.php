<?php

namespace Tests\Feature\Rbac;

use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\PortalRoles;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Rbac\Fixtures\NullWithAuthorizeAction;
use Tests\Feature\Rbac\Fixtures\ProbeForm;
use Tests\Feature\Rbac\Fixtures\ProbeRenderable;
use Tests\Feature\Rbac\Fixtures\ProbeSelectable;
use Tests\TestCase;

/**
 * The same rule over the application's real routes and middleware stack (no hand-built Route): an account of a portal role that holds the permission
 * the panel asks for an action and a renderable still gets 403 at /admin/_handle_action_ and /admin/_handle_renderable_, while an account of another
 * role gets through. The probes are registered with a permission the holder has, so the executor's own allow list would let both in: only
 * denyPortalRoles tells them apart.
 *
 * Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s and kills the PHPUnit process.
 */
class DenyPortalRolesAtTheRealExecutorRoutesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const ACTION = 'Tests_Feature_Rbac_Fixtures_NullWithAuthorizeAction';
    private const RENDERABLE = 'Tests_Feature_Rbac_Fixtures_ProbeRenderable';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        PortalRoles::flush();
        PortalRoles::register('qa_owner', 'portal_x', ['holds_role' => false, 'deny_admin' => true]);
        PortalRoles::register('qa_owner', 'portal_y', ['holds_role' => false]);
        HandleActionRegistry::flush();
        HandleActionRegistry::register('real_exec_probe', [
            'actions' => [NullWithAuthorizeAction::class => ['models' => null, 'permissions' => ['edit-real-exec-probe']]],
            'renderables' => [ProbeRenderable::class => ['real-exec-probe']],
            'selectables' => [ProbeSelectable::class => ['real-exec-probe']],
            'forms' => [ProbeForm::class => ['real-exec-probe']],
        ]);
        NullWithAuthorizeAction::$allow = true;
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        PortalRoles::flush();
        parent::tearDown();
    }

    private function holder(string $roleSlug): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-real-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA real executors', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $permission = (int) (DB::table('admin_permissions')->where('slug', 'edit-real-exec-probe')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => 'edit-real-exec-probe', 'slug' => 'edit-real-exec-probe', 'created_at' => now(), 'updated_at' => now()]));
        DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function as(string $roleSlug)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->holder($roleSlug), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    public function test_the_action_executor_refuses_a_portal_role_and_serves_another_role(): void
    {
        $this->as('portal_x')->post('/admin/_handle_action_', ['_action' => self::ACTION])->assertForbidden();
        $this->as('portal_y')->post('/admin/_handle_action_', ['_action' => self::ACTION])->assertOk();
    }

    public function test_the_renderable_executor_refuses_a_portal_role_and_serves_another_role(): void
    {
        $this->as('portal_x')->get('/admin/_handle_renderable_?renderable=' . self::RENDERABLE . '&key=7')->assertForbidden();
        $this->assertSame('probe:7', $this->as('portal_y')->get('/admin/_handle_renderable_?renderable=' . self::RENDERABLE . '&key=7')->assertOk()->getContent());
    }

    public function test_the_selectable_executor_refuses_a_portal_role_and_serves_another_role(): void
    {
        $url = '/admin/_handle_selectable_?selectable=Tests_Feature_Rbac_Fixtures_ProbeSelectable';

        $this->as('portal_x')->get($url)->assertForbidden();
        $this->as('portal_y')->get($url)->assertOk();
    }

    public function test_the_form_executor_refuses_a_portal_role_and_serves_another_role(): void
    {
        $body = ['_form_' => ProbeForm::class];

        $this->as('portal_x')->post('/admin/_handle_form_', $body)->assertForbidden();
        $this->assertSame('form-ran', $this->as('portal_y')->post('/admin/_handle_form_', $body)->assertOk()->getContent());
    }
}
