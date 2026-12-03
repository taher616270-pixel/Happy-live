<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Admin\Controllers\AllStatisticController;
use Illuminate\Support\Facades\Route;

/**
 * The URLs of the dashboard cards a FEATURE draws (PanelSlots 'dashboard.card'): the feature's Routes/admin.php lists them, so a server
 * without the feature has no such URL (404). They sit in the platform admin's group, with its prefix, names and middleware; the action is
 * the card's key, answered by CachesDashboardEndpoints::callAction from the slot, not by a method of the controller.
 */
final class DashboardCardRoutes
{
    /** @param list<array{0:string,1:string,2?:string}> $cards [uri, action, route name?] */
    public static function register(array $cards): void
    {
        Route::group([
            'prefix' => config('admin.route.prefix'),
            'middleware' => ['web', 'admin', 'admin.access', 'adminIp', 'multiLanguage', 'admin.rbac'],
            'as' => config('admin.route.prefix') . '.',
        ], function () use ($cards) {
            foreach ($cards as $card) {
                $route = Route::get($card[0], [AllStatisticController::class, $card[1]]);
                if (isset($card[2])) {
                    $route->name($card[2]);
                }
            }
        });
    }
}
