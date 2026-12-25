<?php

use Illuminate\Support\Facades\Route;
use Modules\VoiceRooms\SpecialMessage\SpecialMessageController;

/*
 * The paid special message of a room (a part of the rooms): the same uri, verb and middleware the add-on had, so the apps already out
 * keep calling it. Loaded by SpecialMessageRegistrar under the api prefix, and not at all while the old add-on module still answers it.
 */
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'appFeatureEnable:special_message'])->group(function () {
        Route::post('/special-message', [SpecialMessageController::class, 'send']);
    });
});
