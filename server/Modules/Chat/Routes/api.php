<?php

use Modules\Chat\Http\Controllers\ChatMessagesController;
use Modules\Chat\Http\Controllers\ChatReactsController;
use Modules\Chat\Http\Controllers\ChatReportController;
use Modules\Chat\Http\Controllers\ChatRoomController;
use Modules\Chat\Http\Controllers\SyncController;

Route::middleware(['auth:sanctum', 'verified','generalBan','update.last.seen','chat.realtime'])->group(function () {

    Route::post('/contacts/match', [\Modules\Chat\Http\Controllers\ContactsController::class, 'match']);

    Route::post('/Chat-room/{id}/read', [ChatRoomController::class, 'markRead'])->whereNumber('id');

    Route::post('/Chat-room/{id}/pin', [ChatRoomController::class, 'pin'])->whereNumber('id');
    Route::post('/Chat-room/{id}/clear', [ChatRoomController::class, 'clear'])->whereNumber('id');

    Route::post('/Chat-room/ensure', [ChatRoomController::class, 'ensure'])->middleware('banned:write');
    Route::delete('/Chat-room/{id}', [ChatRoomController::class, 'destroy'])->name('Chat-room.destroy');
    Route::post('/close-chat', [ChatRoomController::class,'close_Chat']);
    Route::get('/close-chat', [ChatRoomController::class,'close_Chat']);
    Route::get('/user-status/{id}', [ChatRoomController::class,'userStatus'])->whereNumber('id');


    Route::post('/Chat-Message', [ChatMessagesController::class, 'store'])
        ->middleware(['idempotency', 'banned:write', 'throttle:chat-forward']);
    Route::resource('/Chat-Message', ChatMessagesController::class)->only(['update'])->middleware(['banned:write', 'throttle:chat-edit']);
    Route::post('/delete-Chat-Message', [ChatMessagesController::class,'deleteForAll']);
    Route::post('/delete-Chat-Message-ForMe', [ChatMessagesController::class,'deleteForMe']);
    Route::resource('/Chat-Message-React', ChatReactsController::class)->only(['store']);
    Route::post('/invite-room', [ChatRoomController::class,'inviteRoom']);

    Route::get('/chat/link-preview', [\Modules\Chat\Http\Controllers\LinkPreviewController::class, 'show'])
        ->middleware('throttle:30,1')->withoutMiddleware('chat.realtime');

    Route::post('/chat/report', [ChatReportController::class, 'store'])->middleware('throttle:10,1')->withoutMiddleware('chat.realtime');

    Route::prefix('v1')->group(function () {
        Route::get('/sync/rooms', [SyncController::class, 'rooms']);
        Route::get('/rooms/{id}/messages', [SyncController::class, 'messages'])
            ->whereNumber('id');
    });
});


Route::post('/chatVideo', [\Modules\Chat\Http\Controllers\StorageUploadController::class, 'chatVideo'])
    ->middleware(['auth:sanctum', 'checkLatestToken', 'throttle:60,1']);
