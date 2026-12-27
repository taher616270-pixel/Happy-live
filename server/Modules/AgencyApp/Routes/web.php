<?php

use Modules\AgencyApp\Http\Controllers\web\RequestAgencyController;
use Modules\AgencyApp\Http\Controllers\web\UserAgencyActionsController;
use Modules\AgencyApp\Http\Controllers\web\RecommendationAgencyController;
use Modules\AgencyApp\Http\Controllers\web\RequestAgencyFilterationController;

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

Route::group([
    'prefix'     => config('admin.route.prefix'),
    'namespace'  => 'web',
    'middleware' => [
        'web',
        'admin',
        'adminIp',
        // 'adminGeneralBan',
        'multiLanguage',
    ],
    'as' => config('admin.route.prefix') . '.',
], function () {
    // No create/store: a request becomes an agency only through AcceptAgencyAction (#139).
    Route::resource('request-agencies', RequestAgencyController::class)->except(['create', 'store']);
    Route::resource('request-agencies-filteration', RequestAgencyFilterationController::class)->except(['create', 'store']);
    Route::resource('recommendation-agencies', RecommendationAgencyController::class);
});

// The agency actions of a user's profile (A4-1, #1241): app/Admin/routes.php registered them with the other profile actions, in this same group.
Route::group([
    'prefix' => 'admin',
    'middleware' => ['web', 'admin', 'admin.rbac'],
], function () {
    Route::post('users/{id}/kick-agency', [UserAgencyActionsController::class, 'kickAgency'])->name('users.kick-agency');
    Route::post('users/{id}/change-agency', [UserAgencyActionsController::class, 'changeAgency'])->name('users.change-agency');
});
