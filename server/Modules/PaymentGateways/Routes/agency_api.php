<?php

use Illuminate\Support\Facades\Route;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgencyInfoController;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgencyPaymentMethodsController;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentsController;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentLookupsController;
use Modules\PaymentGateways\Http\Controllers\Api\PaymentGetWayController;

// the picker of the charging screens (the same group the other search lookups are in: the admin panel or a signed-in user)
Route::prefix('search')->name('search.')->middleware(['adminOrSanctum', 'appFeatureEnable:payment_gateways'])->group(function () {
    Route::get('charges', [ChargeAgentsController::class, 'charges'])->name('charges');
});

Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'appFeatureEnable:payment_gateways'])->group(function () {

    Route::prefix('payment-gateway')->group(function () {
        Route::get('/', [PaymentGetWayController::class, 'index']);
    });
});

// the charging agent's own card (read and edit). The same middleware the two routes always had: the frozen API contract lists it, and they were never behind the charge_agency switch.
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'charging-agents'])->prefix('agencies')->group(function () {
    Route::get('/get-info/{agency?}', [ChargeAgencyInfoController::class, 'get_info']);
    Route::post('/update-info', [ChargeAgencyInfoController::class, 'update_info']);

    // the agent's own payment methods (a free name and a picture); the agency is the signed-in owner's, never named by the request
    Route::prefix('payment-methods')->group(function () {
        Route::get('/', [ChargeAgencyPaymentMethodsController::class, 'index']);
        Route::post('/', [ChargeAgencyPaymentMethodsController::class, 'store']);
        Route::post('/reorder', [ChargeAgencyPaymentMethodsController::class, 'reorder']);
        Route::post('/{id}', [ChargeAgencyPaymentMethodsController::class, 'update'])->where('id', '[0-9]{1,18}');
        Route::delete('/{id}', [ChargeAgencyPaymentMethodsController::class, 'destroy'])->where('id', '[0-9]{1,18}');
    });
});

// the lookups of the charging screens (the agents list, the countries, the agent's own history)
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'appFeatureEnable:payment_gateways'])->group(function () {
    Route::get('charge-country', [ChargeAgentLookupsController::class, 'charge_country']);

    Route::prefix('agencies')->middleware('charging-agents')->group(function () {
        Route::post('search-agent', [ChargeAgentLookupsController::class, 'searchAgent']);
        Route::get('charge-agent-history', [ChargeAgentLookupsController::class, 'chargeCoForUserHistory']);
    });
});

// The agent's charging (until 2026-10-23 in the base routes/api.php): same uris, middleware and idempotency keys.
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::prefix('agencies')->middleware(['charging-agents', 'appFeatureEnable:payment_gateways'])->group(function () {
            Route::post('charge_co_for_users', [\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class, 'sendMoneyFoeHost'])->middleware('idempotent:charge.send_money');
            Route::get('charge_co_for_usersHistory', [\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class, 'chargeCoForUsersHistory']);
            Route::post('charge_dollar_for_owner', [\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class, 'ChargeDollarForOwner'])->middleware('idempotent:charge.dollar_for_owner');
            Route::get('charge_dollar_for_OwnerHistory', [\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class, 'chargeDollarHistory']);
            Route::post('charge_to', [\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class, 'chargeTo'])->middleware('idempotent:charge.to');
            Route::get('charge-rates', [\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class, 'chargeRates']);
            Route::post('charge-agency', [\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class, 'chargeFromAgencyToAnother'])->middleware('idempotent:charge.agency_to_another');

            // the agency tops its balance up by a transfer the admin approves, and takes coins out through methods the admin set (owner 2026-11-18)
            Route::get('topup/methods', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyTopupController::class, 'methods']);
            Route::get('topup/methods/{id}/products', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyTopupController::class, 'products'])->whereNumber('id');
            Route::post('topup/requests', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyTopupController::class, 'store'])->middleware(['idempotent:agency.topup', 'throttle:20,1']);
            Route::get('topup/requests', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyTopupController::class, 'index']);
            Route::get('withdraw/overview', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyWithdrawController::class, 'overview']);
            Route::get('withdraw/methods', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyWithdrawController::class, 'methods']);
            Route::post('withdraw/quote', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyWithdrawController::class, 'quote'])->middleware('throttle:30,1');
            Route::post('withdraw/requests', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyWithdrawController::class, 'store'])->middleware(['idempotent:agency.withdraw', 'throttle:20,1']);
            Route::get('withdraw/requests', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyWithdrawController::class, 'index']);
            // the home of the agency: what a typed ID is, the figures of a period, the latest movements
            Route::get('resolve', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyResolveController::class, 'resolve'])->middleware('throttle:30,1');
            Route::get('stats', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyActivityController::class, 'stats'])->middleware('throttle:60,1');
            Route::get('activity', [\Modules\PaymentGateways\Http\Controllers\Api\AgencyActivityController::class, 'index'])->middleware('throttle:60,1');
        });

        Route::post('search-user-agency', [\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class, 'getUserAgency'])->middleware('charging-agents');
    });
});
