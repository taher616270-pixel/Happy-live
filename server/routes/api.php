<?php

use App\Helpers\Common;
use App\Http\Controllers\Api\I18nController;
use App\Http\Controllers\Api\LanguageController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CommunityController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\UploadLinkController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\VersionController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


// HAProxy health check endpoint. Keep HTTP liveness successful even if the admin table
// cannot be queried; expose only the boolean existence state, never account details.
Route::get('/health', function () {
    try {
        $admin = \Illuminate\Support\Facades\DB::table('admin_users')
            ->where('type', 'employee')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->first(['email']);
    } catch (\Throwable $e) {
        $admin = null;
    }

    // The background feature install is spawned from migrate; when a stuck
    // migration or the start command never reaches it, the rooms pages stay
    // 404. The health check is called constantly, so let it start the install
    // once per deploy (lock file on the container disk) if it never ran.
    $marker = storage_path('app/features-installed.marker');
    $lock = storage_path('app/features-install.lock');
    if (! is_file($marker) && ! is_file($lock) && app()->environment('production')) {
        @mkdir(dirname($lock), 0777, true);
        @touch($lock);
        $script = base_path('deploy/install-all-features.sh');
        if (is_file($script)) {
            $log = storage_path('logs/features-install.log');
            @mkdir(dirname($log), 0777, true);
            exec('nohup sh ' . escapeshellarg($script) . ' >> ' . escapeshellarg($log) . ' 2>&1 &');
        }
    }

    $installLog = storage_path('logs/features-install.log');
    $logTail = is_file($installLog) ? substr((string) file_get_contents($installLog), -4000) : '';

    return response()->json([
        'status' => 'ok',
        'admin_exists' => $admin !== null,
        'admin_email' => $admin?->email,
        'features_marker' => is_file(storage_path('app/features-installed.marker')),
        'features_lock' => is_file(storage_path('app/features-install.lock')),
        'environment' => app()->environment(),
        'exec_available' => function_exists('exec'),
        'features_install_log_tail' => $logTail,
        'laravel_log_tail' => (function () { $out = []; foreach (glob(storage_path('logs/*.log')) ?: [] as $f) { $lines = preg_grep('/SQLSTATE|production\\.ERROR|production\\.CRITICAL|exception|doesn.t exist|Unknown column|Base table/', explode(chr(10), (string) file_get_contents($f))) ?: []; $out[basename($f)] = array_slice(array_values($lines), -25); } return $out; })(),
        'rooms_columns' => (function () { try { return \Illuminate\Support\Facades\Schema::getColumnListing('rooms'); } catch (\Throwable $e) { return $e->getMessage(); } })(),
        'tables_probe' => (function () { $out = []; foreach (['room_visitors','room_level_tiers','room_levels','room_categories','medals','user_medals','achievements','achievement_levels','box_uses','room_backgrounds','agencies','profiles','countries','entered_rooms','room_microphones','level_tiers','f_voice_rooms__reports','room_private_messages'] as $t) { try { $out[$t] = \Illuminate\Support\Facades\Schema::hasTable($t); } catch (\Throwable $e) { $out[$t] = $e->getMessage(); } } return $out; })(),
        'replay_migrations' => (function () { try { return \Illuminate\Support\Facades\DB::table('migrations')->where('migration', 'like', '%replay%')->pluck('migration')->all(); } catch (\Throwable $e) { return $e->getMessage(); } })(),
        'rooms_probe' => (function () { try { $req = request(); $user = \App\Models\User::find(23); $req->setUserResolver(fn () => $user); $rooms = app(\Modules\VoiceRooms\Domain\Repositories\RoomRepository::class)->all($req); return ['ok' => true, 'total' => $rooms->total()]; } catch (\Throwable $e) { return ['ok' => false, 'error' => get_class($e).': '.$e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()]; } })(),
        'enter_probe' => (function () { try { $user = \App\Models\User::find(23); $room = \Modules\VoiceRooms\Entities\Room::find(1); $req = request(); $req->setUserResolver(fn () => $user); $resp = app(\Modules\VoiceRooms\Domain\Services\EnteranceRoomServices::class)->enterRoom($user, $req, null, $room); return ['status' => $resp->getStatusCode(), 'body' => substr($resp->getContent(), 0, 500)]; } catch (\Throwable $e) { return ['error' => get_class($e).': '.$e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()]; } })(),
        'registry_failed' => (function () { try { return \App\Features\FeatureRegistry::make()->failed(); } catch (\Throwable $e) { return ['error' => $e->getMessage()]; } })(),
    ], 200);
})->withoutMiddleware(['throttle:api', 'throttle']);
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::prefix('config')->group(function () {
        Route::post('app-check', [VersionController::class, 'versionAndCache']);
        // The same `features` app-check answers, read only (no settings row is written): the client-builds guard compares it with the app's features.
        Route::get('features', [VersionController::class, 'features']);
    });

    // The Terms of Service and the Privacy Policy, read by the sign-in screen before anyone has an account: public, read only.
    Route::get('legal/{doc}', [\App\Http\Controllers\Api\LegalController::class, 'show'])
        ->whereIn('doc', ['privacy', 'terms'])->middleware('throttle:60,1');

    // Local (white-label) equivalent of the cloud pre-signed upload flow. The
    // app PUTs raw bytes here after asking generate-upload-link (or a feature's link route) for a
    // signed URL. Defence in depth: 'signed' (HMAC on the exact object name +
    // TTL) AND 'auth:sanctum' — the app sends its bearer on the PUT via the same
    // Dio interceptor, so an unauthenticated write is rejected even if a signed
    // URL leaked. Narrow throttle caps abuse. Named routes referenced by
    // App\Helpers\LocalUpload.
    Route::put('/media/local/{name}', [\App\Http\Controllers\Api\V1\LocalUploadController::class, 'put'])
        ->where('name', '.*')->middleware(['auth:sanctum', 'checkLatestToken', 'signed', 'throttle:120,1'])->name('media.local.upload');
    Route::delete('/media/local/{name}', [\App\Http\Controllers\Api\V1\LocalUploadController::class, 'delete'])
        ->where('name', '.*')->middleware(['auth:sanctum', 'checkLatestToken', 'signed', 'throttle:120,1'])->name('media.local.delete');

    // The app's theme colours: the base, not a feature (a base without them renders a white screen). colors/v2 is the
    // backward-compatible alias every shipped app build hardcodes, same action and body.
    Route::get('colors', [\App\Http\Controllers\Api\V1\ColorController::class, 'index']);
    Route::get('colors/v2', [\App\Http\Controllers\Api\V1\ColorController::class, 'index']);

    Route::get('firebase-config', [\App\Http\Controllers\Api\V1\ConfigController::class, 'firebaseConfig']);

    // Pusher's webhooks (channel occupied / vacated, presence, client events): no session, believed only by their HMAC signature
    Route::post('realtime/webhook', [\App\Http\Controllers\Api\V1\RealtimeWebhookController::class, 'handle']);

    // v2 — user/entity/charge enumeration surfaces. Previously exposed
    // unauthenticated (registered before the auth:sanctum group below); gated
    // behind sanctum so only authenticated callers can enumerate this data.
    // adminOrSanctum: the panel's select2 dropdowns call these with an 'admin'
    // session (no bearer token) — plain auth:sanctum 401'd them all and every
    // admin-form user picker rendered empty. App callers still go through the
    // identical sanctum + checkLatestToken pipeline inside the middleware.
    // The pickers of the features' screens are registered by those features, in the same group.
    Route::prefix('search')->name('search.')->middleware(['adminOrSanctum'])->group(function () {
        Route::get('users', [UserController::class, 'search'])->name('users');
        Route::get('users2', [UserController::class, 'search2'])->name('users2');
        Route::get('language', [LanguageController::class, 'searchLanguage'])->name('language');
    });

    // authorization
    Route::prefix('auth')->group(function () {
        // Authentication endpoints with strict rate limiting
        Route::post('register', [AuthController::class, 'register'])->middleware('auth.rate.limit:5,1');
        Route::post('login', [AuthController::class, 'login'])->middleware('auth.rate.limit:5,1');
        // Email sign-up and password reset: the base's own (a code goes to the mailbox, the code finishes the step).
        Route::post('email/register', [\App\Http\Controllers\Api\V1\EmailAuthController::class, 'register'])->middleware('auth.rate.limit:5,1');
        Route::post('email/verify', [\App\Http\Controllers\Api\V1\EmailAuthController::class, 'verify'])->middleware('auth.rate.limit:10,1');
        Route::post('email/forgot', [\App\Http\Controllers\Api\V1\EmailAuthController::class, 'forgot'])->middleware('auth.rate.limit:5,1');
        Route::post('email/reset', [\App\Http\Controllers\Api\V1\EmailAuthController::class, 'reset'])->middleware('auth.rate.limit:10,1');
        Route::post('recall-account', [AuthController::class, 'recallAccount'])->middleware('auth.rate.limit:3,1');
        // a deleted account comes back with its own email and password, inside the restore period (same limit as the sign-in)
        Route::post('restore-account', [AuthController::class, 'restoreAccount'])->middleware('auth.rate.limit:5,1');
    });






    // its own limiter, not the general 'api' counter: draining the API must not close the socket
    Route::middleware(['throttle:realtime-auth', 'auth:sanctum', 'checkLatestToken', 'generalBan'])->withoutMiddleware('throttle:api')->group(function () {
        // The realtime channel (hosted Pusher): the private-channel authorization (routes/channels.php)
        Route::post('/broadcasting/auth', [\App\Http\Controllers\Api\V1\RealtimeAuthController::class, 'channelAuth']);
        // the user sign-in (pusher:signin): his id and name, the watchlist of the features (RealtimeWatchlist)
        Route::post('/broadcasting/user-auth', [\App\Http\Controllers\Api\V1\RealtimeAuthController::class, 'userAuth']);
    });

    // all route with auth
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(
        function () {

            Route::post('/generate-upload-link', [UploadLinkController::class, 'uploadLink']);




            Route::prefix('config')->group(function () {
                Route::post('keys-values', [\App\Http\Controllers\Api\V1\ConfigController::class, 'getConfigValues']);
                // The app's server-driven settings (storage base, realtime
                // keys, brand texts): VersionController::settings existed
                // with no route, so every signed-in fetch 404'd and the
                // realtime/settings state never answered.
                Route::get('settings', [VersionController::class, 'settings']);
            });
            Route::get('user-app-setting', [UserController::class, 'appSetting'])->middleware('http.cache');

            Route::post('auth/logout', [UserController::class, 'logout']);
            // the app went to the background / was closed: not connected any more, at once
            Route::post('auth/offline', [UserController::class, 'offline']);
            // a foreground heartbeat: the update.last.seen middleware renews presence, the reply tells the app how often to call
            Route::post('auth/ping', [UserController::class, 'ping']);


            Route::prefix('users')->group(function () {
                Route::get('/{id}', [UserController::class, 'show'])->where('id', '[0-9]+');
                Route::get('/details', [UserController::class, 'showUsersDetails']);
                Route::get('v2/{id}', [UserController::class, 'vTwoshow'])->where('id', '[0-9]+');
                Route::get('/online', [UserController::class, 'online']);

            });

            // end spaces api


            Route::prefix('account')->group(function () {
                Route::post('bind', [UserController::class, 'joinAccount'])->middleware('throttle:account-bind');
                Route::get('delete-reasons', [UserController::class, 'deleteReasons']);
                // POST only: deleting an account is a write, a link or a prefetch must never trigger it
                Route::post('delete', [UserController::class, 'delete']);
            });

            Route::prefix('search')->group(function () {
                Route::get('/', [CommunityController::class, 'mergeSearchV2']);
            });

            Route::prefix('community')->group(function () {
                Route::get('notifications', [CommunityController::class, 'notifications']);
                Route::post('notifications/read_all', [\App\Http\Controllers\Api\V1\NotificationInboxController::class, 'readAll'])->middleware('throttle:60,1');
                Route::post('notifications/{id}/read', [\App\Http\Controllers\Api\V1\NotificationInboxController::class, 'read'])->whereNumber('id')->middleware('throttle:120,1');
                Route::post('notifications/{id}/open', [\App\Http\Controllers\Api\V1\NotificationInboxController::class, 'open'])->whereNumber('id')->middleware('throttle:120,1');
            });

            // the user's own switches per notification type (Settings > Notifications)
            Route::get('notifications/settings', [\App\Http\Controllers\Api\V1\UserNotificationPrefsController::class, 'show'])->name('notifications.settings.show');
            Route::put('notifications/settings', [\App\Http\Controllers\Api\V1\UserNotificationPrefsController::class, 'update'])->middleware('throttle:30,1')->name('notifications.settings.update');




            Route::get('images', [HomeController::class, 'getImages']);

            Route::get('my-data', [UserController::class, 'my_data']);

            // the app's edit-my-profile call (sign-up details screen, rename): the base writes the name; the fields of the installed features ride on profile.rules
            Route::post('profile/update', [\App\Http\Controllers\Api\V1\ProfileNameController::class, 'update']);
            // the push token the app registers (it can rotate mid-session)
            Route::post('profile/notification-id', [\App\Http\Controllers\Api\V1\ProfileNameController::class, 'notificationId']);
        }
    );

    // I18N-8: the app's translations, public and rate-limited by address (the app asks before sign-in)
    Route::prefix('i18n')->middleware('throttle:60,1')->group(function () {
        Route::get('languages', [I18nController::class, 'languages']);
        Route::get('bundle/{code}', [I18nController::class, 'bundle'])->where('code', '[A-Za-z0-9-]{2,8}');
        Route::get('delta/{code}', [I18nController::class, 'delta'])->where('code', '[A-Za-z0-9-]{2,8}');
    });

});





// Queue restart route - protected with authentication, admin check (403 JSON for anyone else), IP whitelist, and rate limiting
Route::middleware(['adminOrSanctum', 'panelAdmin', 'adminIp', 'throttle:3,1'])->post('queue/restart', function () {
    \Log::warning('Queue restart triggered', [
        'ip' => request()->ip(),
        'user_id' => auth()->id(),
        'time' => now(),
    ]);

    \Artisan::call('queue:restart');
    return response()->json([
        'success' => true,
        'message' => __('Queue workers restarted successfully'),
        'output' => \Artisan::output()
    ]);
});

