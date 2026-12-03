<?php

use Illuminate\Support\Facades\Route;
use App\Admin\Controllers\LegacyPanelRedirectController;
use Modules\PaymentGateways\Admin\Controllers\ManagerSettingController;
use Modules\PaymentGateways\Http\Controllers\Panel\AgentRequestController;
use Modules\PaymentGateways\Http\Controllers\Panel\AgentRequestHistoryController;
use Modules\PaymentGateways\Http\Controllers\Panel\ChargeAgenciesController;
use Modules\PaymentGateways\Http\Controllers\Panel\ChargeAgencyController;
use Modules\PaymentGateways\Http\Controllers\Panel\ChargeCountryController;

// mounted by ChargingAgentsServiceProvider inside the admin group (prefix, web + admin middleware, route names admin.*)
Route::get('create-payment-gateways', [ManagerSettingController::class, 'createPaymentGateway'])->name('create-payment-gateway');
Route::post('store-payment-gateways', [ManagerSettingController::class, 'storePaymentGateway'])->name('store-payment-gateway');
Route::put('update-payment-gateways/{id}', [ManagerSettingController::class, 'UpdatePaymentGateway'])->name('update-payment-gateway');
Route::get('edit-payment-gateways/{id}', [ManagerSettingController::class, 'editPaymentGateway'])->name('edit-payment-gateway');
Route::post('delete-payment-gateways/{id}', [ManagerSettingController::class, 'deletePaymentGateway'])->name('delete-payment-gateway');

// the agents' pages: without the table (taken off by hand) they answer 404
Route::middleware(['charging-agents'])->group(function () {
    Route::resource('agent-earning-withdrawal-requests', AgentRequestController::class)->only(['index', 'show']);
    Route::resource('charge-country', ChargeCountryController::class);
    Route::resource('agency-country', ChargeAgencyController::class);
    Route::post('charge-agency/{agency}/status', [ChargeAgenciesController::class, 'switchStatus'])->whereNumber('agency')->name('charge-agency.switch-status');
    Route::post('charge-agency/{agency}/trusted', [ChargeAgenciesController::class, 'switchTrusted'])->whereNumber('agency')->name('charge-agency.switch-trusted');
    Route::resource('charge-agency', ChargeAgenciesController::class)->except(['destroy']);
    // phase 4: the old names keep answering (bookmarks, open tabs, a form posted across the deploy): GET 302 during the transition, a write 308 (see LegacyPanelRedirectController)
    foreach (['agent-salary-requests' => 'agent-earning-withdrawal-requests'] as $old => $new) {
        Route::match(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], $old . '/{path?}', [LegacyPanelRedirectController::class, '__invoke'])
            ->defaults('to', '/' . config('admin.route.prefix') . '/' . $new)->where('path', '.*'); // legacy-alias
    }
    Route::resource('agent-requests-history', AgentRequestHistoryController::class)->only(['index', 'show']);
});
