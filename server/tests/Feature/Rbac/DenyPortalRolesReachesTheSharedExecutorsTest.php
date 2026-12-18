<?php

namespace Tests\Feature\Rbac;

use App\Admin\Support\PortalRoles;
use App\Http\Middleware\PanelPermission;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * `admin.permission:denyPortalRoles` is on every route of the panel, but the package's permission middleware lets `_handle_action_`, `_handle_form_`,
 * `_handle_selectable_` and `_handle_renderable_` through before it reads that marker (they have no path permission of their own). An account of a
 * portal role (region, country, agency, BD: roles registered with `deny_admin`) therefore reached the panel's shared executors even though it is
 * refused on every page. The middleware now reads the marker for those four paths too. Login and logout stay open to the same account.
 *
 * Each request is a whole handle() of the middleware on a route that carries the marker, as the panel's group gives it.
 */
class DenyPortalRolesReachesTheSharedExecutorsTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        PortalRoles::flush();
        PortalRoles::register('qa_owner', 'portal_x', ['holds_role' => false, 'deny_admin' => true]);
        PortalRoles::register('qa_owner', 'portal_y', ['holds_role' => false]);
    }

    protected function tearDown(): void
    {
        PortalRoles::flush();
        parent::tearDown();
    }

    /** @param string ...$roleSlugs the roles the account holds */
    private function holder(string ...$roleSlugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-exec-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA exec', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($roleSlugs as $roleSlug) {
            DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($id);
    }

    /** true = the middleware let the request through to the controller */
    private function reaches(string|array $roleSlug, string $method, string $uri): bool
    {
        $this->actingAs($this->holder(...(array) $roleSlug), 'admin');
        $request = Request::create($uri, $method, [], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $this->app->instance('request', $request);
        view()->share('errors', new ViewErrorBag());
        $request->setRouteResolver(fn () => (new Route($method, $uri, fn () => 'ok'))->middleware('admin.permission:denyPortalRoles'));

        try {
            return app(PanelPermission::class)->handle($request, fn () => 'reached') === 'reached';
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());

            return false;
        }
    }

    public function test_the_holder_of_a_deny_admin_role_does_not_reach_any_shared_executor_and_another_role_does(): void
    {
        foreach ([['POST', '/admin/_handle_action_'], ['POST', '/admin/_handle_form_'], ['GET', '/admin/_handle_selectable_'], ['GET', '/admin/_handle_renderable_']] as [$method, $uri]) {
            $this->assertFalse($this->reaches('portal_x', $method, $uri), "portal role on {$uri}");
            $this->assertTrue($this->reaches('portal_y', $method, $uri), "other role on {$uri}");
        }
    }

    public function test_the_same_account_can_still_log_out_and_sign_in(): void
    {
        $this->assertTrue($this->reaches('portal_x', 'GET', '/admin/auth/logout'));
        $this->assertTrue($this->reaches('portal_x', 'GET', '/admin/auth/login'));
    }

    public function test_an_account_holding_a_deny_admin_role_and_the_administrator_role_gets_on_the_executors_what_every_page_gives_it(): void
    {
        // Permission::deny() answers true for an administrator before it looks at the roles: the same call now runs on the executors, so the same answer
        $both = ['portal_x', 'administrator'];

        $this->assertTrue($this->reaches($both, 'GET', '/admin/anything'), 'a page');
        $this->assertTrue($this->reaches($both, 'POST', '/admin/_handle_action_'), 'the action executor');
        $this->assertTrue($this->reaches($both, 'GET', '/admin/_handle_renderable_'), 'the renderable executor');
    }

    public function test_with_the_route_permission_check_off_the_executors_follow_the_pages(): void
    {
        config(['admin.check_route_permission' => false]);

        $this->assertTrue($this->reaches('portal_x', 'GET', '/admin/anything'), 'a page: the package skips every check');
        $this->assertTrue($this->reaches('portal_x', 'POST', '/admin/_handle_action_'), 'the action executor: the same');
    }
}
