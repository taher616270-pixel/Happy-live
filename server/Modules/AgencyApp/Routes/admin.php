<?php

use Illuminate\Support\Facades\Route;

/*
 * The agencies' panel routes that are not registry screens (closures, legacy aliases, exports): until 2026-10-23 they sat in the base
 * route files (app/Admin/routes.php, routes/web.php). Same uris, names, verbs and middleware as there.
 */

// the platform admin's group (app/Admin/routes.php)
Route::group([
    'prefix' => config('admin.route.prefix'),
    'middleware' => ['web', 'admin', 'admin.access', 'adminIp', 'multiLanguage', 'admin.rbac'],
    'as' => config('admin.route.prefix') . '.',
], function () {
    Route::get('userTarget/{path?}', function (?string $path = null) {
        return redirect(admin_url('host-earnings'), 301);
    })->where('path', '.*')->name('user_targets');
    Route::get('sallaries_history', fn () => redirect(admin_url('withdrawals-log') . (request()->getQueryString() ? '?' . request()->getQueryString() : ''))); // legacy-alias
    // Phase 4 renames: the old URIs keep answering so bookmarks and open tabs survive. GET answers 301; a write answers 308, because a 301 would turn the POST into a GET.
    Route::get('sallaries/{path?}', [\App\Admin\Controllers\LegacyPanelRedirectController::class, '__invoke'])->defaults('to', '/' . config('admin.route.prefix') . '/agency-wallets')->where('path', '.*'); // legacy-alias
    Route::get('salaries-v2/{path?}', [\App\Admin\Controllers\LegacyPanelRedirectController::class, '__invoke'])->defaults('to', '/' . config('admin.route.prefix') . '/target-earnings')->where('path', '.*'); // legacy-alias
    Route::get('remaining-diamond-settings', fn () => redirect(admin_url('agency-settings')));

    // the closure that sat inside the ag/ group (names agency.*, web-agency-feature)
    Route::prefix('ag')->name('agency.')->middleware('web-agency-feature')->group(function () {
        Route::get('/userTarget', fn () => redirect(admin_url('host-earnings'), 301))->name('userTarget');
    });
});

// the web stack of routes/web.php
Route::middleware(['web', 'throttle:40,1'])->group(function () {
    Route::middleware(['admin'])->get('download-charge-agency/{agencyId}', function ($agencyId) {
        return \Maatwebsite\Excel\Facades\Excel::download(new \Modules\AgencyApp\Exports\AgencyCharge($agencyId), 'shipping_agency.xlsx');
    });
    Route::middleware(['admin'])->get('download-charge-agency-transactions/{agencyId}', function ($agencyId) {
        return \Maatwebsite\Excel\Facades\Excel::download(new \Modules\AgencyApp\Exports\AgencyChargeTransactions($agencyId), 'shipping_agency.xlsx');
    });

    Route::middleware(['admin'])->get('/admin/agency-export-report', [\Modules\AgencyApp\Http\Controllers\Admin\AgencyExportController::class, 'usersAgencyTargets'])->name('agency-export-report');
    Route::middleware(['admin'])->get('/charge-agency-export-report', [\Modules\AgencyApp\Http\Controllers\Admin\AgencyExportController::class, 'chargeAgencies'])->name('charge-agency-export-report');

    Route::group([
        'prefix' => config('admin.route.prefix'),
        'middleware' => ['web', 'admin', 'adminIp', 'multiLanguage'],
        'as' => config('admin.route.prefix') . '.',
    ], function () {
        Route::post('send-request-transfer-salary', [\App\Admin\Controllers\LegacyPanelRedirectController::class, '__invoke'])->defaults('to', '/' . config('admin.route.prefix') . '/send-request-transfer-earnings'); // legacy-alias
    });
});

// The URLs of this feature's dashboard cards (until 2026-10-27 rows of the base config/portal_screens.php): same uris, names and middleware.
\App\Admin\Support\DashboardCardRoutes::register([
    ['statistics/agency-target', 'agencyTarget'],
    ['statistics/comparison-agencies-target', 'comparisonAgencyTarget'],
    ['statistics/agency-stats', 'getStats'],
]);
