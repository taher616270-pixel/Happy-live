<?php

use Illuminate\Support\Facades\Route;
use Modules\GamesUtd\Http\Controllers\CoinGameArchiveReportController;

// Outside /admin the '*' permission does not match by path, so it is asked for by name.
Route::middleware(['admin', 'admin.permission:check,*'])->get('/coin-game-archive-report', [CoinGameArchiveReportController::class, 'htmlReport'])->name('coin-game-archive-report');
