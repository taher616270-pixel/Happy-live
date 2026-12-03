<?php

use Illuminate\Support\Facades\Route;
use Modules\Gifts\Http\Controllers\Api\GiftCategoryController;
use Modules\Gifts\Http\Controllers\Api\GiftController;
use Modules\Gifts\Http\Controllers\Api\GiftLogController;
use Modules\Gifts\Http\Controllers\Api\PlaceGiftController;
use Modules\Gifts\Http\Controllers\Api\SupportersController;

/*
| API routes of the gifts feature. Loaded by GiftsServiceProvider inside the "api" prefix and middleware group, so every uri,
| middleware and order here is the one these routes had in the base's routes/api.php.
*/

Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::prefix('gifts')->group(function () {
            Route::get('/v2', [GiftController::class, 'getByCategory']);
            // a gift sent at a place the gifts do not name (the place registers itself: gift_place.<kind>); its own limit per user, a combo is a burst of taps
            Route::post('/v2/send', [PlaceGiftController::class, 'send'])->middleware(['banned:send_gift', 'idempotent:gift.place_send', 'throttle:120,1'])->withoutMiddleware(['throttle:api']);
        });
        Route::prefix('gift-categories')->group(function () {
            Route::get('/', [GiftCategoryController::class, 'index']);
        });

        Route::get('my_gifts', [GiftLogController::class, 'giftLogsList']);
        Route::get('get-users-support', [SupportersController::class, 'supporters']);
    });
});
