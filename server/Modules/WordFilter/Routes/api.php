<?php

use Illuminate\Support\Facades\Route;
use Modules\WordFilter\Http\Controllers\Api\BadWordsController;

// The word filter's list for the app (public, one set for every language, ETag): the server refuses the same words (RejectBannedWords).
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::get('bad-words', [BadWordsController::class, 'index'])->middleware('throttle:60,1');
});
