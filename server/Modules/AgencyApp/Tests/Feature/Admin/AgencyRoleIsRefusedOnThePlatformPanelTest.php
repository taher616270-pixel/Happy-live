<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Admin\Support\PortalRoles;
use App\Http\Middleware\PanelPermission;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Agency staff work from the agency app, never from the platform panel: the `agency` role is registered with `deny_admin`, so the guard on
 * every panel route (`admin.permission:denyPortalRoles`) refuses its holder; the `agency-owner` role is not, and passes.
 */
class AgencyRoleIsRefusedOnThePlatformPanelTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // other tests in the process register their own copies of the roles: take the feature's own registration
        PortalRoles::flush();
        (new AgencyAppServiceProvider($this->app))->register();
    }

    private function passes(string $roleSlug): bool
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-ag-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA ag', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');

        $request = Request::create('/admin/anything', 'GET', [], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $this->app->instance('request', $request);
        view()->share('errors', new ViewErrorBag());
        // the route is bound to the request, as the router does: a view of the refusal page reads request() input, which asks the route's parameters
        $route = (new Route('GET', '/admin/anything', fn () => 'ok'))->middleware('admin.permission:denyPortalRoles');
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);

        try {
            return app(PanelPermission::class)->checkRoutePermission($request) === true;
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());

            return false;
        }
    }

    public function test_the_agency_role_is_refused_on_the_panel(): void
    {
        $this->assertSame(['agency'], PortalRoles::denyAdminSlugs());
        $this->assertFalse($this->passes('agency'));
    }

    public function test_the_agency_owner_role_is_not_refused(): void
    {
        $this->assertTrue($this->passes('agency-owner'));
    }
}
