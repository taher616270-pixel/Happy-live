<?php

use Illuminate\Support\Facades\Route;
use Modules\AdvancedLogin\Http\Controllers\AccountLinksController;
use Modules\AdvancedLogin\Http\Controllers\SocialCallbackController;

Route::get('login-social/{type}/callback', SocialCallbackController::class)
    ->where('type', '[a-z]{1,16}')
    ->middleware('throttle:60,1')
    ->name('login-social.callback');

// how the signed-in person's account signs in and what else it can be linked to (their own, no id in the request)
Route::middleware('appFeatureEnable:advanced_login')->prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->get('account/links', [AccountLinksController::class, 'index']);
});
