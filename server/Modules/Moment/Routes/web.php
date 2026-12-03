<?php

use Modules\Moment\Http\Controllers\web\MomentController;
use Modules\Moment\Http\Controllers\web\ReportMomentController;

Route::group(
    [
        'prefix'     => config('admin.route.prefix'),
        'namespace'  => 'web',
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
        Route::resource('report-moments', ReportMomentController::class)->middleware('moment.allowed');
        Route::resource('moments', MomentController::class)->middleware('moment.allowed');
        Route::post('moments/{moment_id}/comments/{comment_id}/delete', [MomentController::class, 'destroyComment'])->name('delete-moment-comment')->middleware('moment.allowed');
        Route::get('moment-gallery/{id}', [MomentController::class, 'momentGallery'])->middleware('moment.allowed');
        // POST (it deletes a moment and closes its report); it used to be a GET outside the web/adminIp group
        Route::post('delete-moment/{moment_id}/{id}', [\Modules\Moment\Http\Controllers\MomentController::class, 'destroy_dash'])->name('delete-moment')->middleware('appFeatureEnable:moments');
    }
);
