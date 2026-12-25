<?php

use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomOwnerChargeController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\Room\EnteranceController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\Room\MicrophoneController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomCategoryController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomAdminsController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomLifecycleController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomListController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomMembersController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomModerationController;
use Modules\VoiceRooms\Http\Controllers\RoomSettingController;
use Illuminate\Support\Facades\Route;
use Modules\VoiceRooms\Gifts\Http\Controllers\RoomGiftController;
use Modules\VoiceRooms\Http\Controllers\RoomLevelBadgesController;

// The voice rooms' API: the rooms, their seats, the room categories and the room settings. Same uri, middleware and
// order as when these were routes of routes/api.php (the Room Boom, Music, Emoji and Charizma add-ons own theirs).
// The engine's signed webhook (POST /api/utd-stream-webhook): the signature is checked against the rooms' own callback secret.
Route::post('utd-stream-webhook', [\Modules\VoiceRooms\Http\Controllers\Api\V1\UtdStreamWebhookController::class, 'handle'])
    ->middleware(['verify.utdstream.webhook']);

Route::prefix(config('app.api_prefix'))->group(function () {
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen', 'appFeatureEnable:voice_rooms'])->group(function () {
        // the one call the app makes to the engine through the server: the token mint (the kits talk to the engine directly)
        Route::prefix('stream')->group(function () {
            Route::post('token', [\Modules\VoiceRooms\Http\Controllers\Api\V1\UtdStreamController::class, 'token']);
        });

        Route::prefix('rooms')->group(function () {
            Route::get('level-badges', [RoomLevelBadgesController::class, 'index']);
            // a person reports another person from inside a room: ten a minute at most, counted apart from the other routes
            Route::post('report-user', [\Modules\VoiceRooms\Http\Controllers\Api\V1\RoomReportController::class, 'store'])->middleware('throttle:voice-rooms-report');
        });

        // the rank sheet of one room (the app has always called this uri; the ranking feature knows no room, so the rooms answer it)
        Route::post('ranking/one-room', [\Modules\VoiceRooms\Http\Controllers\Api\V1\RoomRankController::class, 'board']);

        // the person's room-effect switches (gift animation, entrance effect, announcement banner)
        Route::post('change-room-effect', [\Modules\VoiceRooms\Http\Controllers\Api\V1\RoomEffectController::class, 'flip']);

        // a gift sent inside a room or a live: a combo is a burst of taps, so the shared per-IP throttle:api (90 a minute for every caller behind one IP) is not the limit here; the send has its own, per user
        if (class_exists(\Modules\Gifts\Services\SendGiftService::class)) Route::prefix('gifts')->group(function () {
            Route::post('/send', [RoomGiftController::class, 'gift_queue_cp'])->middleware(['banned:send_gift', 'idempotent:gift.send,inline', 'throttle:120,1'])->withoutMiddleware(['throttle:api']);
        });

        // rooms api
        Route::post('check-room', [RoomLifecycleController::class, 'check_room']);

        Route::prefix('rooms')->group(function () {
            Route::get('/room-user', [RoomListController::class, 'userRooms']);
            Route::get('/mine', [RoomListController::class, 'mine']);
            Route::get('/user/{id}', [RoomListController::class, 'userRoom']);
            Route::get('/', [RoomListController::class, 'index'])->middleware('http.cache');
            Route::post('/create', [RoomLifecycleController::class, 'store'])->middleware('banned:open_room');
            Route::get('/{id}', [RoomListController::class, 'show'])->where('id', '[0-9]+');
            Route::get('/{owner_id}/extra-data', [RoomListController::class, 'extraRoomData']);
            Route::get('/extra-data', [RoomListController::class, 'extraDataRoom']);
            Route::post('/{owner_id}/send-private-comment', [RoomModerationController::class, 'sendPrivateComment']);
            Route::post('charge_dollar_for_owner', [RoomOwnerChargeController::class, 'charge_co_for_owner'])->middleware('idempotent:charge.room_owner_dollar');
            Route::post('{room_id}/disable-writing', [RoomModerationController::class, 'disable_writing']);
            Route::post('/{id}/edit', [EnteranceController::class, 'update']);
            Route::post('firstOfRoom', [RoomLifecycleController::class, 'firstOfRoom']);
            Route::post('admins', [RoomAdminsController::class, 'getAdmins']);
            Route::post('remove_pass', [RoomLifecycleController::class, 'removeRoomPass']);
            Route::post('quit_room', [RoomMembersController::class, 'quit_room_2']);
            //                Route::post('quit_room_2', [RoomMembersController::class, 'quit_room_2']);
            Route::post('getRoomUsers', [RoomMembersController::class, 'getRoomUsers']);
            Route::post('add_admin_to_room', [RoomAdminsController::class, 'is_admin']);
            Route::post('kick_out_of_room', [RoomMembersController::class, 'out_room']);
            Route::post('remove_admin', [RoomAdminsController::class, 'remove_admin']);
            Route::post('update_admin_permissions', [RoomAdminsController::class, 'update_admin_permissions']);
            Route::post('black-list', [RoomModerationController::class, 'blackList']);
            Route::post('remove-block', [RoomModerationController::class, 'removeBlock']);
            Route::post('add-block', [RoomModerationController::class, 'addBlock']);
            Route::post('{Room}/comment_status', [RoomModerationController::class, 'commentStatus']);
            Route::post('{Room}/chat_tabs', [RoomModerationController::class, 'chatTabs'])->where('Room', '[0-9]+');
            Route::post('/check-admin-owner', [RoomAdminsController::class, 'adminOwner']);

            // Microphone

            Route::post('liveTime', [MicrophoneController::class, 'lifeTime']);
            Route::post('up-microphone', [MicrophoneController::class, 'upMicrophone2'])->middleware('banned:mic');
            //                Route::post('up-microphone2', [MicrophoneController::class, 'upMicrophone2']);
            Route::post('leave-microphone', [MicrophoneController::class, 'goMicrophone2']);
            //                Route::post('leave-microphone2', [MicrophoneController::class, 'goMicrophone2']);
            Route::post('kick_microphone', [MicrophoneController::class, 'kickMicrophone']);
            Route::post('mute_microphone', [MicrophoneController::class, 'mute_microphone2']);
            //                Route::post('mute_microphone2', [MicrophoneController::class, 'mute_microphone2']);
            Route::post('unmute_microphone', [MicrophoneController::class, 'unmute_microphone2']);
            //                Route::post('unmute_microphone2', [MicrophoneController::class, 'unmute_microphone2']);
            Route::post('lock_microphone_place', [MicrophoneController::class, 'shut_microphone2']);
            //                Route::post('lock_microphone_place2', [MicrophoneController::class, 'shut_microphone2']);
            Route::post('unlock_microphone_place', [MicrophoneController::class, 'open_microphone2']);
            //                Route::post('unlock_microphone_place2', [MicrophoneController::class, 'open_microphone2']);
            Route::post('enter_room', [EnteranceController::class, 'enter_room']);
            Route::post('invite-user', [EnteranceController::class, 'invite_user']);
        });
        Route::post('change_room_mode', [RoomLifecycleController::class, 'changeMode']);
        Route::post('rooms/change-mic-mode', [RoomLifecycleController::class, 'changeMicMode']);

        Route::get('/room-countries', [RoomListController::class, 'room_countries']);

        Route::prefix('room_category')->group(function () {
            Route::get('types', [RoomCategoryController::class, 'getTypes']);
        });

        Route::get('room_settings', [RoomSettingController::class, 'show']);
    });
});

// The panel's room pickers (formerly in the base routes/api.php search group): same uris, names and middleware.
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::prefix('search')->name('search.')->middleware(['adminOrSanctum'])->group(function () {
        Route::get('users7', [\Modules\VoiceRooms\Http\Controllers\Api\RoomOwnerPickersController::class, 'usersAudioRoom'])->name('users7');
    });
});
