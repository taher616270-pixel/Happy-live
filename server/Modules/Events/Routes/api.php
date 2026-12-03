<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\Controllers\EventHubController;

Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'appFeatureEnable:events'])->group(function () {
    Route::get('events', [EventHubController::class, 'index']);
});
