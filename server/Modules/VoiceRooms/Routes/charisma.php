<?php

use Illuminate\Support\Facades\Route;
use Modules\VoiceRooms\Charisma\Http\CharismaLevelsController;
use Modules\VoiceRooms\Charisma\Http\CharismaResetController;
use Modules\VoiceRooms\Charisma\Http\CharismaStatusController;

/*
 * The charisma of a room (a setting of the rooms): the same uris, verbs and middleware the charisma add-on had, so the apps already
 * out keep calling them. Loaded by CharismaRegistrar under the api prefix, and not at all while the old add-on module still answers them.
 */
Route::middleware(['auth:sanctum', 'appFeatureEnable:charizma', 'update.last.seen'])->group(function () {
    Route::prefix('charisma')->group(function () {
        Route::post('/change-status', [CharismaStatusController::class, 'changeStatus']);
    });
});

Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::prefix('charisma-levels')->middleware(['module.on:VoiceRooms', 'charisma.badge'])->group(function () {
            Route::get('/', [CharismaLevelsController::class, 'index']);
        });
        Route::prefix('charisma')->group(function () {
            Route::post('/reset', [CharismaResetController::class, 'reset']);
        });
    });
});
