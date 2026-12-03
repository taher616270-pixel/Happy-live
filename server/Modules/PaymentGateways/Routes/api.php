<?php

use Illuminate\Support\Facades\Route;
use Modules\PaymentGateways\Http\Controllers\Api\CoinController;

/*
|--------------------------------------------------------------------------
| Coin packages and the purchase start (mounted by PaymentGatewaysServiceProvider under api/, the api group)
|--------------------------------------------------------------------------
| The switch (appFeatureEnable:payment_gateways) closes what is OFFERED (the package list and a new purchase). It never closes a
| callback of a gateway: a payment in flight must still settle after the owner closed the switch. The purchase history is a read.
*/

Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
    Route::prefix('coins')->group(function () {
        Route::get('/list', [CoinController::class, 'coinList']);
        Route::post('/buyCoins', [CoinController::class, 'buyCoins'])->middleware('appFeatureEnable:payment_gateways');
        Route::get('/payment', [CoinController::class, 'paymentCoin'])->middleware('appFeatureEnable:payment_gateways');
    });
});

// The user's charge history and coin log (until 2026-10-23 in the base routes/api.php): same uris and middleware.
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::post('charge_history', [\Modules\PaymentGateways\Http\Controllers\Api\ChargeHistoryController::class, 'chargeHistory']);
        Route::post('user-charge-coins', [\Modules\PaymentGateways\Http\Controllers\Api\ChargeHistoryController::class, 'userChargeCoins']);
        Route::get('trxs', [\Modules\Wallet\Http\Controllers\Api\CoinReportController::class, 'trxLog']);
    });
});
