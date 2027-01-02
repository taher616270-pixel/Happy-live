<?php

use Modules\Targets\Http\Controllers\Api\UnitTargetController;

// The host's own unit counter. Same uri, same pipeline as before the target systems became an add-on of agencies.
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::prefix('agencies')->middleware(['appFeatureEnable:agencies', 'appFeatureEnable:targets'])->group(function () {
            Route::get('unit-target', [UnitTargetController::class, 'progress']);
        });
    });
});
