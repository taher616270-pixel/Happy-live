<?php

use Modules\Emoji\Http\Controllers\web\EmojiController;
use Modules\Emoji\Http\Controllers\web\EmojiCategoryController;

use Illuminate\Support\Facades\Route;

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
        'prefix' => config('admin.route.prefix'),
        'middleware' => [
            'web',
            'admin',
            'admin.access',
            'adminIp',
            //            'adminGeneralBan',
            'multiLanguage',
            'admin.rbac',
        ],
        'as' => config('admin.route.prefix') . '.',
    ],
    function () {
        Route::resource('emojis', EmojiController::class);

        Route::get('/emojis/create/{filter}', [EmojiController::class, 'create']);
        Route::post('/emojis/create', [EmojiController::class, 'store']);

        Route::prefix('emojis')->group(function () {
            Route::get('/{filter?}', [EmojiController::class, 'index']);
        });

        Route::resource('emoji-categories', EmojiCategoryController::class);
    }
);
