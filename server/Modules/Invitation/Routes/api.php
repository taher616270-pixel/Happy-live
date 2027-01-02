<?php

use Illuminate\Support\Facades\Route;
use Modules\Invitation\Http\Controllers\InvitationController;

// The five URLs the app calls (the other five of the old eleven had no caller anywhere and are gone).
Route::prefix(config('app.api_prefix'))
    ->middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])
    ->group(function () {
        Route::get('explain-invitation', [InvitationController::class, 'explain'])->name('create-code-invitation'); // the name the route manifest contract pins
        Route::get('user-earn-from-invitation', [InvitationController::class, 'earnFromInvitation']);
        Route::get('add-code-invitation', [InvitationController::class, 'addCode']);
        Route::get('/invitations/summary', [InvitationController::class, 'summary']);
        Route::post('/invitations/extract', [InvitationController::class, 'extract']);
    });
