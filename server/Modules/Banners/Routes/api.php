<?php

use Illuminate\Support\Facades\Route;
use Modules\Banners\Http\Controllers\BannerController;
use Modules\Banners\Http\Controllers\HomeCarouselController;

// The same two URLs, behind the same middleware, that routes/api.php served.
Route::prefix(config('app.api_prefix'))
    ->middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])
    ->group(function () {
        Route::prefix('home_carousels')->group(function () {
            Route::get('/', [HomeCarouselController::class, 'index']);
        });

        Route::prefix('banners')->group(function () {
            Route::get('/', [BannerController::class, 'index2']);
        });
    });
