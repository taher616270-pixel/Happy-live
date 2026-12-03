<?php

use Modules\Music\Http\Controllers\MusicController;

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

// Same auth stack as the "all route with auth" group in routes/api.php that
// this prefix used to sit inside of, so moving it here changes no behavior.
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'appFeatureEnable:music'])->group(
    function () {
        Route::prefix('music')->group(function () {
            Route::get('/all', [MusicController::class, 'index']);
            Route::get('/user', [MusicController::class, 'userMusic']);
            Route::delete('{id}/user', [MusicController::class, 'destroyUserMusic']);
            Route::post('/create', [MusicController::class, 'store']);
        });
    }
);
