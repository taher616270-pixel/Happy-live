<?php

use Illuminate\Support\Facades\Route;

/*
 * The wallet's panel routes that are not registry screens.
 */
// The URLs of this feature's dashboard cards.
\App\Admin\Support\DashboardCardRoutes::register([
    ['dashboard/finance/cards', 'financeCards'],
    ['dashboard/finance/tables', 'financeTables'],
    ['dashboard/finance/chart', 'financeChartIndex'],
    ['dashboard/wallet-logs/ajax', 'ajaxWalletLogs', 'wallet-logs.ajax'],
]);


/*
 * The dollar wallet's panel routes that are not registry screens (closures, legacy aliases, the profile's switch).
 */
Route::group([
    'prefix' => config('admin.route.prefix'),
    'middleware' => ['web', 'admin', 'admin.access', 'adminIp', 'multiLanguage', 'admin.rbac'],
    'as' => config('admin.route.prefix') . '.',
], function () {
    Route::get('requests-for-get-salary', fn () => redirect(admin_url('withdrawal-requests')));
    Route::get('requests-for-get-salary-history', fn () => redirect(admin_url('withdrawal-requests-log')));
    Route::get('wallet-withdrawal', fn () => redirect(admin_url('withdrawal-requests')));
});

// the user profile's switch
Route::group([
    'prefix' => 'admin',
    'middleware' => ['web', 'admin', 'admin.rbac'],
], function () {
    Route::post('users/{id}/deduct-balance', \Modules\Wallet\Admin\Controllers\DeductBalanceController::class)->whereNumber('id')->name('users.deduct-balance');
    Route::post('users/{id}/toggle-earnings-transfer', \Modules\Wallet\Admin\Controllers\EarningsTransferSwitchController::class)->name('users.toggle-earnings-transfer');
    Route::post('users/{id}/toggle-transfer-salary', [\App\Admin\Controllers\LegacyPanelRedirectController::class, '__invoke'])->defaults('to', '/' . config('admin.route.prefix') . '/users/{id}/toggle-earnings-transfer')->whereNumber('id'); // legacy-alias
});
