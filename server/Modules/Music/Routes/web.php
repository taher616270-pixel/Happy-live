<?php

use Modules\Music\Http\Controllers\web\UserMusicController;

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
            'multiLanguage',
            'admin.rbac',
        ],
        'as' => config('admin.route.prefix') . '.',
    ],
    function () {
        // User-uploaded music moderation (owner 2026-09-05). Index + destroy
        // only: there is no create/edit/show surface for content an app user
        // authored, so no route is registered for one. destroy() is gated by
        // MainController's delete-user-music check AND EnforceResourcePermission.
        Route::get('/user-music', [UserMusicController::class, 'index'])->name('user-music.index');
        Route::delete('/user-music/{id}', [UserMusicController::class, 'destroy'])->name('user-music.destroy');
    }
);
