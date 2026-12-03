<?php

use Illuminate\Support\Facades\Route;
use Modules\Wallet\Http\Controllers\Api\CoinsLogController;
use Modules\Wallet\Http\Controllers\Api\UsersWalletController;
use Modules\Wallet\Http\Controllers\Api\WalletController;

// Same uri, middleware and order as when this was a route of the base's authenticated v1 group.
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
    Route::get('coins-log', [CoinsLogController::class, 'index']);
});

// The coin reports.
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::get('/coin-reports', [\Modules\Wallet\Http\Controllers\Api\CoinReportController::class, 'index']);
        Route::get('/event-coin-reports', [\Modules\Wallet\Http\Controllers\Api\CoinReportController::class, 'eventCoins']);
    });
});


// The dollar wallet's API (api/wallets/*): transfers between users, profits and the dollar log.
Route::group(['prefix' => 'wallets', 'middleware' => ['auth:sanctum', 'checkLatestToken', 'generalBan']], function () {
    Route::post('/transfer', [UsersWalletController::class, 'transferToUser']);

    Route::get('/profits', [WalletController::class, 'getProfitsByType']);
    Route::get('/latest-operations', [WalletController::class, 'getLatestOperations']);

    Route::get('/getTemplate', [WalletController::class, 'getTemplate']);
    Route::get('/transactions', [WalletController::class, 'getWalletTransactions']);
    Route::get('history', [WalletController::class, 'history']);
});

// The user diamond: every user's own diamonds (balance and price, the exchange for coins, the ledger).
Route::group(['prefix' => 'wallets/user-diamonds', 'middleware' => ['auth:sanctum', 'checkLatestToken', 'generalBan']], function () {
    Route::get('/', [\Modules\Wallet\Http\Controllers\Api\UserDiamondsController::class, 'show']);
    Route::get('/quote', [\Modules\Wallet\Http\Controllers\Api\UserDiamondsController::class, 'quote']);
    Route::post('/convert', [\Modules\Wallet\Http\Controllers\Api\UserDiamondsController::class, 'exchange']);
    Route::post('/exchange', [\Modules\Wallet\Http\Controllers\Api\UserDiamondsController::class, 'exchange']);
    Route::get('/log', [\Modules\Wallet\Http\Controllers\Api\UserDiamondsController::class, 'log']);
});
