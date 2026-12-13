<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Http\Middleware\AdminRbacGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use ReflectionClass;

/**
 * Owner directive 2026-09-01: a user account is deleted by its own owner from
 * the app (api/account/delete) or by a platform administrator — by nobody else.
 *
 * Before this, Route::resource had registered destroy on four portal user
 * resources regardless of whether a grid showed the button, and `delete-host`
 * was a grantable permission that authorized exactly those routes.
 */
class OnlyPlatformAdminDeletesUserAccountsTest extends RegressionTestCase
{
    /** Controllers whose Form binds the User model, so destroy() removes an account. */
    private const USER_FORM_CONTROLLERS = [
        'App\Admin\Controllers\UserController',
        'Modules\AgencyApp\Http\Controllers\Admin\FreeUserController',
        'Modules\Family\Http\Controllers\web\UserFamilyController',
        'Modules\AgencyApp\Http\Controllers\Admin\AgencyControllers\UserController',
        'Modules\Invitation\Admin\Controllers\ParentUsersController',
        'Modules\AdminPositions\Country\Http\Controllers\Portal\UserController',
        'Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController',
        'Modules\AdminPositions\Region\Http\Controllers\UserController',
        'Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController',
    ];

    /** @return string[] uris of live DELETE routes that reach a user-form controller */
    private function userDeleteRoutes(): array
    {
        $uris = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('DELETE', $route->methods(), true)) {
                continue;
            }
            foreach (self::USER_FORM_CONTROLLERS as $controller) {
                // a route registered with a leading backslash names the same class
                if (str_starts_with(ltrim($route->getActionName(), chr(92)), $controller . '@')) {
                    $uris[] = $route->uri();
                }
            }
        }

        sort($uris);

        return $uris;
    }

    public function test_no_portal_can_delete_a_user_account(): void
    {
        $portalRoutes = array_values(array_filter(
            $this->userDeleteRoutes(),
            fn ($uri) => (bool) preg_match('#^(country|region|bd)/#', $uri)
        ));

        $this->assertSame(
            [],
            $portalRoutes,
            "A portal still exposes user deletion:\n  " . implode("\n  ", $portalRoutes)
        );
    }

    public function test_every_remaining_user_delete_route_is_behind_the_platform_admin_rule(): void
    {
        // the guard's own list: its constant and the user lists the features register (user_account.path, AdminRbacGuard:432) - the
        // agencies' ag/users is one of them since its screen left the base (165d5200a8, 10-27)
        $paths = array_merge(
            (new ReflectionClass(AdminRbacGuard::class))->getConstant('USER_ACCOUNT_PATHS'),
            array_column(\App\Admin\Support\PanelSlots::all('user_account.path'), 'path')
        );

        // ConfigServiceProvider swaps admin.route.prefix to 'preview/admin' for
        // any request path starting with 'preview', so relativePath() strips
        // whichever of the two applies. Static config only ever shows the first.
        $prefixes = ['preview/' . trim((string) config('admin.route.prefix'), '/'), trim((string) config('admin.route.prefix'), '/')];

        foreach ($this->userDeleteRoutes() as $uri) {
            // strip the admin prefix the guard also strips, then the {id} segment
            $relative = $uri;
            foreach ($prefixes as $prefix) {
                if ($prefix !== '' && str_starts_with($relative, $prefix . '/')) {
                    $relative = substr($relative, strlen($prefix) + 1);
                    break;
                }
            }
            $relative = preg_replace('#/\{[^}]+\}$#', '', $relative);

            $covered = false;
            foreach ($paths as $p) {
                if ($relative === $p || str_starts_with($relative, $p . '/')) {
                    $covered = true;
                    break;
                }
            }

            $this->assertTrue(
                $covered,
                "DELETE {$uri} removes a user account but no AdminRbacGuard::USER_ACCOUNT_PATHS entry matches '{$relative}', so a non-platform-admin holding the right delete-* permission could use it."
            );
        }
    }

    public function test_the_delete_host_permission_is_gone(): void
    {
        $this->assertNull(
            DB::table('admin_permissions')->where('slug', 'delete-host')->value('id'),
            'delete-host authorized only the portal destroy routes that no longer exist; leaving it offers a checkbox that grants nothing.'
        );
    }

    public function test_the_user_can_still_delete_their_own_account_from_the_app(): void
    {
        $found = false;
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === 'api/account/delete') {
                $found = true;
                break;
            }
        }

        $this->assertTrue($found, 'Self-deletion from the app is the one path the directive keeps open.');
    }
}
