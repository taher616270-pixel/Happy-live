<?php

use Modules\AgencyApp\Http\Controllers\Api\V2\AgencyAppController;
use Modules\AgencyApp\Http\Controllers\Api\V2\AgencyController;
use Modules\AgencyApp\Http\Controllers\Api\V2\Dashboard\AgencyHostInviteController;
use Modules\AgencyApp\Http\Controllers\Api\V2\Dashboard\AgencyAppController as ApiAgencyAppController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// the app asks whether the host agency is on (not behind the agencies switch: the switch is what it asks about)
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->get('app_feature', [\Modules\AgencyApp\Http\Controllers\Api\AppFeatureController::class, 'show']);

Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'appFeatureEnable:agencies' ,'update.last.seen'])->group(function () {
    Route::post('create-agency', [AgencyAppController::class, 'createAgency']);
    Route::post('action-request-agency', [AgencyAppController::class, 'actionRequestAgency']);
    Route::get('all-agency-request', [AgencyAppController::class, 'allAgencyRequest']);
    // the screens of a host agency's owner and managers are closed while it is suspended (agency.owner.active); its hosts' are not
    Route::get('agency-last-thirty-day', [AgencyAppController::class, 'agency_last_thirty_day'])->middleware('agency.owner.active');
    Route::get('agency-total-reports', [AgencyAppController::class, 'agency_total_reports'])->middleware('agency.owner.active');
    Route::post('cancel-request-createAgency', [AgencyAppController::class, 'cancel_request_createAgency']);
    Route::get('agency-request-info', [AgencyAppController::class, 'agency_request_info']);
    // Route::get('user-agency-information', [AgencyAppController::class, 'user_agency_information']);
    Route::prefix('agencies')->group(function () {
        Route::post('request-leave-agency', [AgencyAppController::class, 'leave_agency']);
        Route::post('history-data-agency', [AgencyAppController::class, 'historyDataAgency'])->middleware('agency.owner.active');
        Route::get('wallet-log', [AgencyAppController::class, 'walletLog']);
        Route::get('agency-wallet-log', [AgencyAppController::class, 'agencyWalletLog'])->middleware('agency.owner.active');
        // Route::post('make-user-as-operator', [AgencyAppController::class, 'make_user_handling_requests']);
        Route::post('kick-of-agency', [AgencyAppController::class, 'kick_of_agency'])->middleware('agency.owner.active');
        Route::post('/filter', [AgencyAppController::class, 'agency_filter']);
        Route::post('host-reports', [AgencyAppController::class, 'dailyReport']);//host center
    });

    //dashboard
    Route::get('agency-data', [ApiAgencyAppController::class, 'agency_data'])->middleware('agency.owner.active');
    Route::get('host-report/{id}', [ApiAgencyAppController::class, 'host_report'])->middleware('agency.owner.active');
    Route::post('host-daily-report', [ApiAgencyAppController::class, 'host_daily_report'])->middleware('agency.owner.active');
    Route::post('/host-daily-export-data', [ApiAgencyAppController::class, 'host_daily_export_data'])->middleware('agency.owner.active');
    Route::post('/invite-user-to-hostAgency', [AgencyHostInviteController::class, 'invite_user_to_hostAgency'])->middleware('agency.owner.active');
    Route::get('/get-invite-agency', [AgencyHostInviteController::class, 'agencyHostInvitation']);
    Route::post('/action-invite-agency', [AgencyHostInviteController::class, 'actionInvitation']);
    Route::post('/host-agency-edit', [ApiAgencyAppController::class, 'host_agency_edit'])->middleware('agency.owner.active');
});

// U3 (wave 6): the host's time card and the agency owner's information card were routes of routes/api.php pointing at the base's
// HomeController / UserController. Same uris, names and middleware.
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::get('user-agency-information', [\Modules\AgencyApp\Http\Controllers\Api\HostCardsController::class, 'agencyInformation'])->middleware('agency.owner.active');
        Route::prefix('user_info')->group(function () {
            Route::post('getTimes', [\Modules\AgencyApp\Http\Controllers\Api\HostCardsController::class, 'getTimes']);
        });
    });
});

// the agencies routes that used to sit in routes/api.php (the charging routes of the same prefix are the payment gateways')
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::get('/agency-badges', [\Modules\AgencyApp\Http\Controllers\Admin\AgencySettingsController::class, 'badges']);
        Route::prefix('agencies')->middleware(['appFeatureEnable:agencies'])->group(function () {
            Route::post('join_request', [AgencyController::class, 'joinRequest']);
            // a suspended agency's owner and managers read none of it either (owner 11-13: he cannot get in); its hosts are not touched
            Route::get('show', [AgencyController::class, 'view'])->middleware('agency.owner.active');
            Route::get('details/{id}', [AgencyController::class, 'agencyDetails'])->where('id', '[1-9][0-9]*')->middleware('agency.owner.active');
            Route::get('admins/{id}', [AgencyController::class, 'admin'])->where('id', '[1-9][0-9]*')->middleware('agency.owner.active');
            Route::get('target-details/{id}', [AgencyController::class, 'agencyTargetDetails'])->where('id', '[1-9][0-9]*')->middleware('agency.owner.active'); //target
            Route::get('all-targets', [AgencyController::class, 'allTargets']); // all target tiers (host targets screen)
            Route::get('stars/{id}', [AgencyController::class, 'star'])->where('id', '[1-9][0-9]*')->middleware('agency.owner.active');
            Route::get('heroes/{id}', [AgencyController::class, 'heroes'])->where('id', '[1-9][0-9]*')->middleware('agency.owner.active');
            Route::post('showAllusers', [AgencyController::class, 'agencyMembers'])->middleware('agency.owner.active');
            Route::get('show-agency-request', [AgencyController::class, 'showAgencyRequest'])->middleware('agency.owner.active');
            Route::get('show_request', [AgencyController::class, 'show_request'])->middleware('agency.owner.active');
            Route::post('actions_request', [AgencyController::class, 'Accept_request'])->middleware('agency.owner.active');
            Route::get('list_options_his', [AgencyController::class, 'list_options_his'])->middleware('agency.owner.active');
            Route::post('historyAgancy', [AgencyController::class, 'historyAgencySearch'])->middleware('agency.owner.active');
            Route::post('history-agency', [AgencyController::class, 'historyAgencySearch'])->middleware('agency.owner.active');
            Route::post('make-user-as-operator', [AgencyController::class, 'make_user_handling_requests'])->middleware('agency.owner.active');
            Route::get('history/{id}', [AgencyController::class, 'history'])->where('id', '[1-9][0-9]*')->middleware('agency.owner.active');
            Route::post('{id}', [AgencyController::class, 'update'])->where('id', '[0-9]+')->middleware('agency.owner.active');
            Route::get('charges', [AgencyController::class, 'agenciesCharge'])->middleware('agency.owner.active');
            Route::get('old-agencies', [AgencyController::class, 'gitOldAgencies']);
        });
    });
});

// The panel's agency pickers (until 2026-10-23 in the base routes/api.php search group): same uris, names and middleware.
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::prefix('search')->name('search.')->middleware(['adminOrSanctum'])->group(function () {
        Route::get('users3', [\Modules\AgencyApp\Http\Controllers\Api\UserPickersController::class, 'userAgency'])->name('users3');
        Route::get('users5', [\Modules\AgencyApp\Http\Controllers\Api\UserPickersController::class, 'userAgencyShipping'])->name('users5');
        Route::get('app-manger', [\Modules\AgencyApp\Http\Controllers\Api\UserPickersController::class, 'userAgency'])->name('app-manger');
        Route::get('app-manager', [\Modules\AgencyApp\Http\Controllers\Api\UserPickersController::class, 'userAgency'])->name('app-manager');
        Route::get('agencies', [\Modules\AgencyApp\Http\Controllers\Api\UserPickersController::class, 'agencies'])->name('agencies');
        Route::get('country-agencies', [\Modules\AgencyApp\Http\Controllers\Api\UserPickersController::class, 'countryAgencies'])->name('country-agencies');
        Route::get('host-agency', [\Modules\AgencyApp\Http\Controllers\Api\UserPickersController::class, 'hostAgencies'])->name('hostAgency');
    });
});

// the host's month statistics (until 2026-10-27 in the base routes/api.php): same uri and middleware
Route::prefix(config('app.api_prefix'))->middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
    Route::get('user-statistics', [\Modules\AgencyApp\Http\Controllers\Api\UserStatisticController::class, 'user_statistic']);
});

// The diamond exchange and the diamond tab (until 2026-10-30 the wallet's): same uris and middleware.
Route::prefix(config('app.api_prefix'))->middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
    Route::prefix('exchange')->group(function () {
        Route::get('/list', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeList']);
        Route::get('/v2/list', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeSettingNumber']);
        Route::post('/make', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeSave']);
        Route::post('/v2/make', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeCoin']);
        Route::get('/logs', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeLogs']);
    });
});

Route::group(['prefix' => 'wallets', 'middleware' => ['auth:sanctum', 'checkLatestToken', 'generalBan']], function () {
    Route::prefix('exchange')->group(function () {
        Route::get('/list', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeList']);
        Route::get('/v2/list', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeSettingNumber']);
        Route::post('/make', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeSave']);
        Route::post('/v2/make', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeCoin']);
        Route::get('/logs', [\Modules\AgencyApp\Http\Controllers\Api\ExchangeController::class, 'exchangeLogs']);
    });
    Route::get('diamonds-statistic', [\Modules\AgencyApp\Http\Controllers\Api\DiamondStatisticController::class, 'diamondsStatistic']);
});
