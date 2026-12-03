<?php

use Illuminate\Support\Facades\Route;
use Modules\Mall\Http\Controllers\Api\BagSectionsController;
use Modules\Mall\Http\Controllers\Api\MallController;
use Modules\Mall\Http\Controllers\Api\MyStoreController;
use Modules\Mall\Http\Controllers\Api\PackController;
use Modules\Mall\Http\Controllers\Api\PrivacyPacksController;
use Modules\Mall\Http\Controllers\Api\ProfileFrameWareController;
use Modules\Mall\Http\Controllers\Api\WabbleController;

/*
|--------------------------------------------------------------------------
| API Routes of the store
|--------------------------------------------------------------------------
|
| The mall group (what is on sale of a kind, buying, sending as a gift, the best sellers) was a group of routes/api.php; same uris,
| names and middleware, in the same order, loaded by MallServiceProvider inside the "api" prefix and group.
| The user's privacy-pack switches and the intro list (U3, wave 6) used to be routes of routes/api.php pointing at the base's
| HomeController / UserController.
*/

Route::prefix(config('app.api_prefix'))->group(function () {
    Route::get('/image-intro/{id}', [PrivacyPacksController::class, 'imageIntro']);
});

Route::prefix(config('app.api_prefix'))->middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
    Route::prefix('mall')->middleware(['appFeatureEnable:mall'])->group(function () {
        Route::get('wares', [MallController::class, 'index']);
        Route::post('buy', [MallController::class, 'buyWare'])->middleware('idempotent:mall.buy_ware,headerless');
        Route::post('send', [MallController::class, 'sendWare'])->middleware('idempotent:mall.send_ware');
        Route::get('wabbleAll', [WabbleController::class, 'all']);
    });
});

// The bag (until 2026-11-03 the routes of the inventory feature): same uris, middleware and names; the bag switch is gone with the feature.
Route::prefix(config('app.api_prefix'))->middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
    Route::prefix('user_info')->group(function () {
        Route::get('my_pack', [PackController::class, 'my_pack']);
        Route::post('use_pack_item', [PackController::class, 'usePackItem']);
        Route::post('takeOff', [PackController::class, 'takeOff']);
        Route::get('bag_sections', [BagSectionsController::class, 'index']);
    });
    Route::post('send_pack', [PackController::class, 'sendPack']);
    Route::get('profile-frame-wares', [ProfileFrameWareController::class, 'index']);
});

// The store's own read (until 2026-10-23 in the base routes/api.php): same uri and middleware.
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::get('my-store', MyStoreController::class)->middleware('http.cache');
    });
});
