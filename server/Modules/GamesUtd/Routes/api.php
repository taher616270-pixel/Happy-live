<?php

use Illuminate\Support\Facades\Route;
use Modules\GamesUtd\Http\Controllers\StudioController;

/*
 * The app's side of the games studios, mounted under /api and for a signed-in player. `studios` lists the open
 * studios by number with the ids of their games; `studios/launch` makes the link and the token of a game that opens
 * through this server.
 */
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'appFeatureEnable:games'])->prefix('games-utd')->group(function () {
    Route::get('studios', [StudioController::class, 'index']);
    Route::get('studios/held', [StudioController::class, 'held']);
    // The answer holds a live game token, so it is never written to the request log.
    Route::post('studios/launch', [StudioController::class, 'launch'])->withoutMiddleware([\App\Http\Middleware\LogApiRequestResponse::class]);
});
