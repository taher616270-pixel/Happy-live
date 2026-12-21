<?php

use Illuminate\Support\Facades\Route;

// The "can play" switch of the user profile.
Route::group([
    'prefix' => 'admin',
    'middleware' => ['web', 'admin', 'admin.rbac'],
], function () {
    Route::post('users/{id}/toggle-can-play', \Modules\GamesUtd\Http\Controllers\Web\CanPlaySwitchController::class)->name('users.toggle-can-play');
});

// The dashboard cards of the games.
\App\Admin\Support\DashboardCardRoutes::register([
    ['statistics/game-summary', 'gameSummary'],
    ['statistics/game-top-games', 'gameTopGames'],
    ['statistics/game-top-users', 'gameTopUsers'],
]);
