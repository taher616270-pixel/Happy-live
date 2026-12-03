<?php

use Illuminate\Support\Facades\Route;
use Modules\Ranking\Http\Controllers\RankingBoardController;
use Modules\Ranking\Http\Controllers\RankingFramesController;

Route::group(
    [
        'prefix' => config('admin.route.prefix'),
        'middleware' => ['web', 'admin', 'adminIp', 'multiLanguage'],
        'as' => config('admin.route.prefix') . '.',
    ],
    function () {
        Route::get('ranking-board', [RankingBoardController::class, 'index'])->name('ranking-board.index');
        Route::get('ranking-frames', [RankingFramesController::class, 'index'])->name('ranking-frames.index');
        Route::post('ranking-frames/update', [RankingFramesController::class, 'update'])->name('ranking-frames.update');
        Route::post('ranking-frames/reset', [RankingFramesController::class, 'reset'])->name('ranking-frames.reset');
    }
);
