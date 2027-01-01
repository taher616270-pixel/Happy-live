<?php

use Modules\Vip\Http\Controllers\Api\VipController;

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

Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(
    function () {

        Route::get('vip/identity', \Modules\Vip\Http\Controllers\Api\VipIdentityController::class)->middleware(['appFeatureEnable:vip']);
        Route::get('vip/catalog', \Modules\Vip\Http\Controllers\Api\VipCatalogController::class)->middleware(['appFeatureEnable:vip']);

        Route::prefix('vips')->middleware(['appFeatureEnable:vip'])->group(function () {
            Route::get('/theme-settings', [VipController::class, 'background']);
            Route::get('/list', [VipController::class, 'vipList']);
            Route::get('/user/list', [VipController::class, 'vipUserList']);
            Route::post('/buyVip', [VipController::class, 'buyVip'])->middleware('idempotent:vip.buy,headerless');
            Route::post('/use', [VipController::class, 'vip_use']);
            Route::post('/send-to-user', [VipController::class, 'vip_send']);
            Route::get('/settings', [VipController::class, 'settings']);
            Route::post('/settings/switch', [VipController::class, 'settingsSwitch']);
            Route::get('/gifts', [VipController::class, 'gifts']);
            Route::get('/recipient', [VipController::class, 'recipient'])->middleware('throttle:vip-recipient');
        });
    }
);
