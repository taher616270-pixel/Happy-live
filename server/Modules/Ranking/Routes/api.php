<?php

use Illuminate\Support\Facades\Route;
use Modules\Ranking\Http\Controllers\RankingController;

// The same two URLs, behind the same middleware, that routes/api.php served from Api\V1\RankingController / UserController.
Route::prefix(config('app.api_prefix'))
    ->middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])
    ->group(function () {
        Route::prefix('ranking')->group(function () {
            Route::post('/', [RankingController::class, 'ranking2']);
            Route::get('/top_user_ranking', [RankingController::class, 'topUserRanking']);
        });
    });
