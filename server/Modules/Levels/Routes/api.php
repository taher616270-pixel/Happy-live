<?php

use Illuminate\Support\Facades\Route;
use Modules\Levels\Http\Controllers\Api\LevelBadgesController;
use Modules\Levels\Http\Controllers\Api\UserLevelsController;

// Same uri, middleware and order as when this was a route of the VIP module.
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'appFeatureEnable:levels', 'update.last.seen'])->group(function () {
    Route::get('levels/badges', [LevelBadgesController::class, 'badges']);
    // the three level pictures of the users of a screen, one batch (the identity row)
    Route::get('levels/identity', [\Modules\Levels\Http\Controllers\Api\LevelIdentityController::class, 'images']);
    // every level picture by id (the key of a user's `lv` attribute), with an ETag
    Route::get('levels/catalog', [\Modules\Levels\Http\Controllers\Api\LevelCatalogController::class, 'catalog']);
    // the levels screens of the app (until 2026-10-27 routes of the base routes/api.php, answered by UserController)
    Route::get('user-levels', [UserLevelsController::class, 'userLevels']);
    Route::get('users/level', [UserLevelsController::class, 'userLevelDetails']);
});
