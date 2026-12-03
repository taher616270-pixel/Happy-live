<?php

use Illuminate\Support\Facades\Route;
use Modules\Profile\Http\Controllers\GalleryImageController;
use Modules\Profile\Http\Controllers\ProfileController;
use Modules\Profile\Http\Controllers\ProfileReportController;
use Modules\Profile\PersonalData\Http\Controllers\CountryController;
use Modules\Profile\PersonalData\Http\Controllers\MyCountryController;
use Modules\Profile\Social\Http\Controllers\FriendRequestController;
use Modules\Profile\Social\Http\Controllers\FriendSearchController;
use Modules\Profile\Social\Http\Controllers\RelationsController;
use Modules\Profile\Social\Http\Controllers\SocialBlockController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| The profile endpoints, the countries and the signed-in user's country, the follow, friends and visitors endpoints. Loaded by the
| RouteServiceProvider within a group which is assigned the "api" middleware group. The paths are the ones the app already calls.
|
*/

// ---- countries and the user's own country
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
    Route::get('me/country', [MyCountryController::class, 'show']);
    Route::put('me/country', [MyCountryController::class, 'update']);
});

/*
| The countries the apps list and pick from (moved here from routes/api.php as they were: same URLs, middleware and names).
*/
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::prefix('search')->name('search.')->middleware(['adminOrSanctum'])->group(function () {
        Route::get('countries', [CountryController::class, 'searchCountries'])->name('countries');
    });

    Route::prefix('auth')->group(function () {
        Route::get('all-countries', [CountryController::class, 'index']);
    });

    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(function () {
        Route::prefix('countries')->group(function () {
            Route::post('change-request', [CountryController::class, 'changeRequest']);
        });
    });
});

// ---- the profile screen
// Replace one picture of the profile gallery.
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->post('update-user-image/{image_id}', [GalleryImageController::class, 'update_user_multi_images']);

Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'appFeatureEnable:profile'])->group(function () {
    Route::prefix('profile')->group(function () {
        Route::get('get/{id}', [ProfileController::class, 'show']);
        // a report against a person from his profile: five a minute per person, on a limiter of its own (no other route's count is shared with it)
        Route::post('reports', [ProfileReportController::class, 'store'])->middleware('throttle:profile-report');
    });
});

// ---- follow, friends, visitors and the person's own block list
Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'appFeatureEnable:profile'])->group(function () {
    Route::prefix('relations')->group(function () {
        Route::get('/', [RelationsController::class, 'index']);
        Route::post('follow', [RelationsController::class, 'follow']);
        Route::post('un-follow', [RelationsController::class, 'unFollow']);
        // the social feature's own block list
        Route::get('blocked', [SocialBlockController::class, 'index']);
        Route::post('block', [SocialBlockController::class, 'add']);
        Route::post('unblock', [SocialBlockController::class, 'remove']);
        Route::get('blocked/check/{userId}', [SocialBlockController::class, 'check']);
    });

    Route::prefix('profile')->group(function () {
        Route::get('visitors', [RelationsController::class, 'visitors']);
    });

    // friend requests: the one place a request to be friends lives (the chat only shows a button that calls these)
    Route::prefix('friend-requests')->group(function () {
        Route::get('/', [FriendRequestController::class, 'index']);
        Route::post('/', [FriendRequestController::class, 'store'])->middleware('throttle:10,1');
        Route::get('unseen-count', [FriendRequestController::class, 'unseen']);
        Route::post('seen', [FriendRequestController::class, 'seen']);
        Route::get('status/{userId}', [FriendRequestController::class, 'status'])->whereNumber('userId');
        Route::post('unfriend/{userId}', [FriendRequestController::class, 'unfriend'])->whereNumber('userId')->middleware('throttle:10,1');
        Route::post('{id}/accept', [FriendRequestController::class, 'accept'])->whereNumber('id');
        Route::post('{id}/decline', [FriendRequestController::class, 'decline'])->whereNumber('id');
        Route::post('{id}/cancel', [FriendRequestController::class, 'cancel'])->whereNumber('id');
    });

    Route::get('search/user-friends', [FriendSearchController::class, 'index']);
});
