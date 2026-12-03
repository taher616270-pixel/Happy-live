<?php

namespace Tests\Feature\Rbac;

use App\Admin\Support\PortalRoles;
use App\Http\Middleware\PanelPermission;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * `admin.permission:denyPortalRoles` sits on every route of the panel: an admin account holding a role registered with PortalRoles
 * `deny_admin` is refused there (it works from its own portal), one holding any other role is not. The role list is read when the request
 * is checked, so this test registers its own made-up roles and names no feature.
 */
class DenyPortalRolesGuardTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function tearDown(): void
    {
        PortalRoles::flush();
        parent::tearDown();
    }

    private function holder(string $roleSlug): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-deny-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA deny', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    /** the guard's verdict for the holder of $roleSlug on a route that carries the panel's marker: true = let through */
    private function passes(string $roleSlug): bool
    {
        $this->actingAs($this->holder($roleSlug), 'admin');
        $request = Request::create('/admin/anything', 'GET', [], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $this->app->instance('request', $request);
        view()->share('errors', new ViewErrorBag());
        $request->setRouteResolver(fn () => (new Route('GET', '/admin/anything', fn () => 'ok'))->middleware('admin.permission:denyPortalRoles'));

        try {
            return app(PanelPermission::class)->checkRoutePermission($request) === true;
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());

            return false;
        }
    }

    public function test_the_holder_of_a_deny_admin_role_is_refused_and_another_role_passes(): void
    {
        PortalRoles::flush();
        PortalRoles::register('qa_owner', 'portal_x', ['holds_role' => false, 'deny_admin' => true]);
        PortalRoles::register('qa_owner', 'portal_y', ['holds_role' => false]);

        $this->assertSame(['portal_x'], PortalRoles::denyAdminSlugs());
        $this->assertFalse($this->passes('portal_x'));
        $this->assertTrue($this->passes('portal_y'));
    }

    public function test_an_empty_registry_refuses_nobody(): void
    {
        PortalRoles::flush();

        $this->assertTrue($this->passes('portal_x'));
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_number_of_panel_routes_that_carry_the_marker_is_fixed(): void
    {
        $marked = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('admin.permission:' . PanelPermission::DENY_PORTAL_ROLES, $r->gatherMiddleware(), true))
            // the platform's own routes: a feature's routes and the dev helpers (only registered in local/testing) come and go with the install
            ->reject(fn (Route $r) => str_starts_with($r->getActionName(), 'Modules\\') || str_starts_with($r->getActionName(), 'Encore\\Admin\\Helpers\\'))
            ->count();

        $this->assertSame(18, $marked, 'a panel route lost (or gained) the denyPortalRoles marker');
    }
}
