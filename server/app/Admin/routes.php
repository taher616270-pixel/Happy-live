<?php

use App\Admin\Controllers\MultiLanguageController;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\Route;
use KevinSoft\MultiLanguage\MultiLanguage;


Route::group(
    [
        'prefix' => config('admin.route.prefix'),
        'namespace' => '',
        'middleware' => [
            'web',
            'admin',
            'admin.access',
            'adminIp',
            'multiLanguage',
        ],
        'as' => config('admin.route.prefix') . '.',
    ],
    function () {
        Route::post('login', App\Admin\Controllers\AuthController::class . '@postLogin')->middleware(['throttle:admin-login', \App\Http\Middleware\ThrottleFailedPortalLogins::class]);

        // Forgot password by e-mail (every panel's sign-in; the pages are 404 until the mail server really delivers)
        Route::get('password/forgot', [App\Admin\Controllers\PanelPasswordResetController::class, 'form']);
        Route::post('password/forgot', [App\Admin\Controllers\PanelPasswordResetController::class, 'send'])->middleware([\App\Http\Middleware\ThrottlePortalRecovery::class, \App\Http\Middleware\FixedRecoveryResponseTime::class]);
        Route::get('password/reset/{token}', [App\Admin\Controllers\PanelPasswordResetController::class, 'newPassword'])->where('token', '[a-f0-9]{64}');
        Route::post('password/reset', [App\Admin\Controllers\PanelPasswordResetController::class, 'update'])->middleware('throttle:20,10');
    }
);

Admin::routes();

$routes = collect(app('router')->getRoutes()->get());
$filtered = $routes->reject(function ($route) {
    return str_starts_with($route->getName() ?? '', 'admin.auth.roles.');
});


Route::group(
    [
        'prefix' => config('admin.route.prefix'),
        'namespace' => config('admin.route.namespace'),
        'middleware' => [
            'web',
            'admin',
            'admin.access',
            'adminIp',
            //            'adminGeneralBan',
            'multiLanguage',
            'admin.rbac',
        ],
        'as' => config('admin.route.prefix') . '.',
    ],
    function () {
        // The screens of the platform admin are config/portal_screens.php; the group above still owns the prefix, the
        // names and the middleware, and the admin.rbac / EnforceResourcePermission gates. What stays here is what a registry row
        // cannot be: closure actions (route:cache needs class actions) and the login view behind a config switch.
        Route::portalScreens('admin');

        // Platform-owner-only in-app Artisan runner. The controller repeats the
        // platform-admin check on both verbs; POST also has CSRF and throttling.
        Route::get('artisan-runner', [\App\Admin\Controllers\ArtisanRunnerController::class, 'index'])
            ->name('artisan-runner.index');
        Route::post('artisan-runner/execute', [\App\Admin\Controllers\ArtisanRunnerController::class, 'execute'])
            ->middleware('throttle:3,1')
            ->name('artisan-runner.execute');

        if (MultiLanguage::config("show-login-page", true)) {
            Route::get('login', MultiLanguageController::class . '@getLogin');
        }
        // The features' own aliases and closures are
        // in their modules' Routes/admin.php; a redirect to the dashboard for a page deleted long ago is gone.
        // who a typed UID is (<x-panel.user-picker>): any signed-in panel account, throttled; the answer is id, name, uid, avatar only
        Route::get('panel-user-lookup', \App\Admin\Controllers\PanelUserLookupController::class)->middleware(['admin.permission:denyPortalRoles', 'throttle:panel-user-lookup'])->name('panel-user-lookup');
        Route::post('/save-fcm-token', [\App\Http\Controllers\Web\SaveAdminFcmTokenController::class, '__invoke']); // validated
    }
);

// The user profile's switches (earnings transfer, invite code, can play) are the features' own (their Routes/admin.php).
