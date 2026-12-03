<?php

use Modules\Emoji\Http\Controllers\EmojiController;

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
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'appFeatureEnable:emoji'])->group(
    function () {
        Route::prefix('/v2/emojis')->group(function () {
            Route::get('/categories', [EmojiController::class, 'categories']);
            Route::get('/', [EmojiController::class, 'all']);
        });
    }
);
