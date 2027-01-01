<?php

namespace Modules\Vip\Tests\Feature\Routes;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#468: `Route::resource('vip_privilege', 'VipPrivilegeController')` in the admin route file resolved to
 * App\Admin\Controllers\VipPrivilegeController, which does not exist, and answered 500 to every request on /admin/vip_privilege (the screen
 * itself is Modules\Vip\...\VipPrivilegeController, registered by the Vip module). It was parked on a "known missing" list; it is gone now,
 * and so is the list: no route of the table may name a controller class that does not exist.
 */
class NoRouteNamesAMissingControllerTest extends TestCase
{
    public function test_the_vip_privilege_screen_is_the_modules_controller(): void
    {
        $classes = [];
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === 'admin/vip_privilege' && in_array('GET', $route->methods(), true)) {
                $classes[] = ltrim(explode('@', (string) ($route->getAction()['uses'] ?? ''))[0], '\\');
            }
        }

        $this->assertSame(['Modules\Vip\Http\Controllers\web\VipPrivilegeController'], $classes, 'the admin vip_privilege screen is served by exactly one controller: the Vip module\'s');
    }

}
