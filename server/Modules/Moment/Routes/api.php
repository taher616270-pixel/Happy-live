<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Moment\Http\Controllers\MomentController;
use Modules\Moment\Http\Controllers\MomentFeedController;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;
use Modules\Moment\Http\Controllers\ReportController;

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

Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'appFeatureEnable:moments' ,'update.last.seen','moment.allowed'])->group(
    function () {
        Route::get('moments/feed', [MomentFeedController::class, 'feed']);
        Route::get('moments/search', [MomentFeedController::class, 'search']);
        Route::post('moment/{id}/view', [MomentController::class, 'recordView']);
        Route::post('moment/{id}/share', [MomentController::class, 'recordShare'])->whereNumber('id')->middleware('throttle:30,1');
        Route::apiResource('/moment', 'MomentController')->only(['index', 'store', 'destroy'])->middleware('banned:moments');
         Route::get('moments/users/{id}/gifts',  [MomentUserGiftsController::class, 'userGift']);
        Route::apiResource('moment/{moment_id}/comment', 'MomentUserCommentController')->only(['index', 'store', 'destroy'])->middleware('banned:moments');
        Route::apiResource('moment/{moment_id}/like', 'MomentUserLikesController')->only(['index', 'store'])->middleware('banned:moments');
        // the paid send carries the idempotency guard (#209); `store` is the route name the app's contract recorded
        Route::post('moment/{moment_id}/gift', [MomentUserGiftsController::class, 'store'])
            ->middleware(['moment.gift_ban', 'idempotent:moment.gift'])
            ->name('store');
        Route::post('moment/{moment_id}/report', [ReportController::class, 'store']);
    }
);
