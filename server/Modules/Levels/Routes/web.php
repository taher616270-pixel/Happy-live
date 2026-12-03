<?php

use Illuminate\Support\Facades\Route;
use Modules\Levels\Admin\Controllers\LevelIntervalController;
use Modules\Levels\Admin\Controllers\LevelGrantController;
use Modules\Levels\Admin\Controllers\RewardLevelHistoryController;
use Modules\Levels\Admin\Controllers\RewardLevelIntervalController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::group(
    [
        'prefix'     => config('admin.route.prefix'),
        'middleware' => [
            'web',
            'admin',
            'adminIp',
            //            'adminGeneralBan',
            'multiLanguage',
        ],
        'as'         => config('admin.route.prefix') . '.',
    ],
    function () {
        Route::resource('level-intervals', LevelIntervalController::class);
        Route::resource('winner-level-intervals', RewardLevelHistoryController::class);
        Route::get('winner-level-intervals-rewards/{user_id}/{level_interval_id}', [RewardLevelHistoryController::class, 'getRewards']);

        Route::prefix('reward_level_interval/{level_interval_id}')->group(function () {
            Route::get('/', [RewardLevelIntervalController::class, 'index']);
            Route::get('/create', [RewardLevelIntervalController::class, 'create']);
            Route::post('/', [RewardLevelIntervalController::class, 'store']);
            Route::get('/{id}', [RewardLevelIntervalController::class, 'show'])->where('id', '[0-9]+');
            Route::get('/{id}/edit', [RewardLevelIntervalController::class, 'edit'])->where('id', '[0-9]+');
            Route::put('/{id}', [RewardLevelIntervalController::class, 'update'])->where('id', '[0-9]+');
            Route::delete('/{id}', [RewardLevelIntervalController::class, 'destroy'])->where('id', '[0-9]+');
        });
    }
);

// Grant level points by hand (the only way a panel user gives exp): its own permission, checked in the action.
Route::group([
    'prefix' => config('admin.route.prefix'),
    'middleware' => ['web', 'admin', 'admin.access', 'adminIp', 'multiLanguage', 'admin.rbac'],
], function () {
    Route::get('/level-grants', [LevelGrantController::class, 'page']);
    // the XP rates / sources / curve generator: the page of the Levels menu (the last item), its save actions are the screen routes of feature.json
    Route::get('/level-settings', [\Modules\Levels\Admin\Controllers\LevelSettingsController::class, 'page'])->name('level-settings');
    Route::post('/level-grants/preview', [LevelGrantController::class, 'preview']);
    Route::post('/level-grants', [LevelGrantController::class, 'grant']);
    // the Rewards button of a level row: makes the level's interval on the first press, then opens its reward editor
    Route::post('/level-rewards/{tier}', [\Modules\Levels\Admin\Controllers\LevelRewardOpenController::class, 'open'])->whereNumber('tier')->name('level-rewards.open');
    // the old address of the charge ladder page: it is a tab of the level list now
    Route::get('/charge-vips', [\Modules\Levels\Admin\Controllers\LevelRewardOpenController::class, 'chargeAddress']);
});
