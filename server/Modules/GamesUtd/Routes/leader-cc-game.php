<?php

use Modules\GamesUtd\Http\Controllers\LeaderCCgameController;

/**
 * The provider's three wallet callbacks. RouteServiceProvider mounts this file twice, under /api and on the bare
 * path, because the provider calls both; one declaration keeps the two mounts the same.
 *
 * LogApiRequestResponse is removed because the bodies carry player tokens.
 *
 * There is no rate limit: every player arrives from the provider's one address, so a limit per address would refuse
 * the whole platform and leave bets unsettled. The gate is the signature (verify.game.signature) and the player's
 * token.
 */
Route::prefix('leader-cc-game')
    ->withoutMiddleware([\App\Http\Middleware\LogApiRequestResponse::class, 'throttle:api', 'throttle'])
    ->middleware(['verify.game.signature'])
    ->group(function () {

        Route::post('get-user-info', [LeaderCCgameController::class, 'userInformation']);
        Route::post('change-balance', [LeaderCCgameController::class, 'updateGameCoin']);
        Route::post('make-up-orders', [LeaderCCgameController::class, 'makeUpOrders']);
    });

/**
 * The second studio's two calls, on the bare root and under /api. The provider adds `/wave/game/userInfo` and
 * `/wave/game/submitFlow` to the base address itself, so the paths cannot be renamed. The gate is
 * VerifyWaveToken: the token this server signed says which player, and the source check (WaveSourceGuard) says the
 * call is the studio's. The limit of calls is per player, inside the wallet,
 * because every player arrives from the provider's addresses. No body log, because the calls carry tokens and
 * amounts.
 */
Route::prefix('wave/game')
    ->withoutMiddleware([\App\Http\Middleware\LogApiRequestResponse::class, 'throttle:api', 'throttle'])
    ->middleware([\Modules\GamesUtd\Http\Middleware\VerifyWaveToken::class])
    ->group(function () {
        Route::get('userInfo', [\Modules\GamesUtd\Http\Controllers\WaveGameController::class, 'userInfo']);
        Route::post('submitFlow', [\Modules\GamesUtd\Http\Controllers\WaveGameController::class, 'submitFlow']);
    });

/*
 * Any other path under the bare /leader-cc-game. HTTP 200 stops the provider's retries, but the body is an ERROR:
 * errorCode 0 would read as a wallet operation that succeeded. Declared after the real callbacks, so they always win.
 */
if (trim((string) Route::getLastGroupPrefix(), '/') === '') {
    Route::prefix('leader-cc-game')
        ->withoutMiddleware([\App\Http\Middleware\LogApiRequestResponse::class, 'throttle:api', 'throttle'])
        ->group(function () {
            Route::any('{any}', function () {
                return response()->json(['errorCode' => 4005, 'errorMsg' => 'unknown path', 'data' => []]);
            })->where('any', '.*');
        });
}
