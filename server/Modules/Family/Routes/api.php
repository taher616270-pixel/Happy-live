<?php

use Illuminate\Support\Facades\Route;
use Modules\Family\Http\Controllers\Api\FamilyController;
use Modules\Family\Http\Controllers\Api\FamilyReportController;
use Modules\Family\Http\Controllers\Api\FamilySearchController;

// The families are for a signed-in user; the admin form's "users who have no family yet" picker is in the search group
// (admin session or sanctum).
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::prefix('search')->name('search.')->middleware(['adminOrSanctum'])->group(function () {
        Route::get('users4', [FamilySearchController::class, 'usersWithoutFamily'])->name('users4');
    });

    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::prefix('families')->middleware(['appFeatureEnable:families'])->group(function () {
            Route::get('all', [FamilyController::class, 'index']);
            Route::get('show/{id}', [FamilyController::class, 'show']);
            Route::post('create', [FamilyController::class, 'store']);
            Route::post('ranking', [FamilyController::class, 'ranking']);
            Route::post('edit/{id}', [FamilyController::class, 'update']);
            Route::post('join', [FamilyController::class, 'join']);
            Route::get('delete/{id}', [FamilyController::class, 'destroy']);
            Route::post('remove_user', [FamilyController::class, 'removeUser']);
            Route::post('req_list', [FamilyController::class, 'req_list']);
            Route::post('take_action', [FamilyController::class, 'RequestFamilyAction']);
            Route::post('change_user_type', [FamilyController::class, 'changeFamilyUserType']);
            Route::post('getMembersList', [FamilyController::class, 'getMembersList']);
            Route::post('exitFamily', [FamilyController::class, 'exitFamily']);
            Route::post('report', [FamilyReportController::class, 'store'])->middleware('throttle:10,1');
        });
    });
});
