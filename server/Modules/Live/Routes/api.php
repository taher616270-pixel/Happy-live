<?php

use Illuminate\Support\Facades\Route;
use Modules\Live\Http\Controllers\Api\StreamAdminsController;
use Modules\Live\Http\Controllers\Api\StreamModerationController;
use Modules\Live\Http\Controllers\Api\StreamsController;
use Modules\Live\Http\Controllers\Api\LiveTapsController;

/*
|--------------------------------------------------------------------------
| Live API routes
|--------------------------------------------------------------------------
| Mounted like routes/api.php is (prefix api, the api group), with the same stack the rooms group has.
| The feature's switch is the app_features row 'live': a closed switch answers like any closed feature.
*/

// The engine's signed webhook for the broadcast alone: the signature is checked against the live callback secret.
Route::post('live-utd-stream-webhook', [\Modules\Live\Http\Controllers\Api\LiveStreamWebhookController::class, 'handle'])
    ->middleware([\Modules\Live\Http\Middleware\VerifyLiveStreamWebhook::class]);

Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
    Route::prefix('live/streams')->middleware(['appFeatureEnable:live'])->group(function () {
        Route::get('/', [StreamsController::class, 'index']);
        Route::get('/friends', [StreamsController::class, 'friends']);
        Route::get('/followed', [StreamsController::class, 'followed']);
        Route::get('/countries', [StreamsController::class, 'countries']);
        Route::get('/options', [StreamsController::class, 'options']);
        Route::post('/', [StreamsController::class, 'start']);
        Route::post('/end', [StreamsController::class, 'end']);
        Route::patch('/{stream_id}', [StreamsController::class, 'update'])->whereNumber('stream_id');
        Route::get('/{stream_id}/admins', [StreamAdminsController::class, 'index'])->whereNumber('stream_id');
        Route::post('/{stream_id}/admins', [StreamAdminsController::class, 'store'])->whereNumber('stream_id');
        Route::patch('/{stream_id}/admins/{user_id}', [StreamAdminsController::class, 'update'])->whereNumber(['stream_id', 'user_id']);
        Route::delete('/{stream_id}/admins/{user_id}', [StreamAdminsController::class, 'destroy'])->whereNumber(['stream_id', 'user_id']);
        // the host (or an admin with the power) puts a person out: a kick is out for `minutes`, a ban is out until it is lifted
        Route::post('/{stream_id}/kick', [StreamModerationController::class, 'kick'])->whereNumber('stream_id');
        Route::get('/{stream_id}/bans', [StreamModerationController::class, 'bans'])->whereNumber('stream_id');
        Route::delete('/{stream_id}/bans/{user_id}', [StreamModerationController::class, 'unban'])->whereNumber(['stream_id', 'user_id']);
        Route::post('/{stream_id}/enter', [StreamsController::class, 'enter'])->whereNumber('stream_id');
        Route::post('/{stream_id}/token', [StreamsController::class, 'token'])->whereNumber('stream_id');
        // Live tap-hearts aggregation (batched client counts).
        Route::post('/taps', [LiveTapsController::class, 'store'])->middleware('throttle:120,1');
    });
    // A report against a person inside a broadcast: five a minute per person, on a limiter of its own (the tap hearts' count is not shared with it).
    Route::post('live/reports', [\Modules\Live\Http\Controllers\Api\LiveReportsController::class, 'store'])->middleware(['appFeatureEnable:live', 'throttle:live-report']);
});

// The panel's live-room picker (until 2026-10-23 in the base routes/api.php search group): same uri, name and middleware.
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::prefix('search')->name('search.')->middleware(['adminOrSanctum'])->group(function () {
        Route::get('users8', [\Modules\Live\Http\Controllers\Api\StreamOwnerPickersController::class, 'usersLiveRoom'])->name('users8');
    });
});
