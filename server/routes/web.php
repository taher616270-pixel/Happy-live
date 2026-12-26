<?php

// A load-test surface was removed (security): its
// stress-test/* routes carried no auth and minted a Sanctum service
// token for any user id in the request body. APP_ENV was the only barrier.

use App\Admin\Controllers\AuthController;
use App\Http\Controllers\AppSettingsController;
use App\Http\Controllers\Api\V1\ConfigController;
use App\Http\Controllers\SettingsController;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Container/platform liveness probe: no database, settings, translations, session or cache access.
Route::get('/health', fn () => response('OK', 200))
    ->withoutMiddleware('web')
    ->name('health');

// Voice rooms 1.5.251 shipped pictures: the binaries travel base64 in
// deploy/voice-rooms-binaries (text-only push route) and the live host's
// filesystem is not writable by the web user, so they can never be
// published into public/ there. Serve the verified bytes at the addresses
// the app asks for; a real published file still wins before Laravel.
Route::get('/images/{dir}/{file}', function (string $dir, string $file) {
    $wanted = [
        'room-defaults/background.webp' => 'Modules/VoiceRooms/Resources/public/images/room-defaults/background.webp',
        'room-defaults/seat.png' => 'Modules/VoiceRooms/Resources/public/images/mic-defaults/seat.png',
        'room-defaults/lock_seat.png' => 'Modules/VoiceRooms/Resources/public/images/mic-defaults/lock_seat.png',
        'mic-defaults/seat.png' => 'Modules/VoiceRooms/Resources/public/images/mic-defaults/seat.png',
        'mic-defaults/lock_seat.png' => 'Modules/VoiceRooms/Resources/public/images/mic-defaults/lock_seat.png',
    ]["{$dir}/{$file}"] ?? null;
    abort_if($wanted === null, 404);
    $manifest = json_decode((string) @file_get_contents(base_path('app/Support/VoiceRoomsBinaries/manifest.json')), true);
    foreach (is_array($manifest) ? $manifest : [] as $entry) {
        if (($entry['path'] ?? null) === $wanted) {
            $data = base64_decode((string) @file_get_contents(base_path((string) $entry['data'])));
            abort_unless(hash('sha256', $data) === ($entry['sha256'] ?? null), 404);

            return response($data, 200, [
                'Content-Type' => str_ends_with($file, '.webp') ? 'image/webp' : 'image/png',
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }
    }
    // mic pictures ship as plain files in the module
    $plain = base_path($wanted);
    abort_unless(is_file($plain), 404);

    return response()->file($plain, ['Cache-Control' => 'public, max-age=86400']);
})->where(['dir' => 'room-defaults|mic-defaults', 'file' => '[A-Za-z0-9._-]+'])->withoutMiddleware('web')->name('voice-rooms.shipped-picture');

// Owner-sent gift files ship base64 in app/Support/OwnerGiftFiles (the
// text-only push route; panel uploads die with the container disk) and are
// served at the catalog addresses. See OwnerGiftCatalog.
Route::get('/images/gifts/{file}', function (string $file) {
    $types = ['neon-city-ride.mp4' => 'video/mp4', 'neon-city-ride.png' => 'image/png'];
    abort_unless(isset($types[$file]), 404);
    $data = base64_decode((string) @file_get_contents(base_path('app/Support/OwnerGiftFiles/' . $file . '.b64')));
    abort_if($data === '', 404);

    // The web player streams the clip and asks for byte ranges; without a
    // length and range answers it can stall before the first frame.
    $size = strlen($data);
    $headers = [
        'Content-Type' => $types[$file],
        'Cache-Control' => 'public, max-age=86400',
        'Accept-Ranges' => 'bytes',
    ];
    $range = (string) request()->header('Range', '');
    if (preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $m) && ($m[1] !== '' || $m[2] !== '')) {
        $start = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
        $end = $m[1] === '' || $m[2] === '' ? $size - 1 : min($size - 1, (int) $m[2]);
        abort_if($start >= $size || $start > $end, 416, '', ['Content-Range' => 'bytes */' . $size]);
        $slice = substr($data, $start, $end - $start + 1);
        $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
        $headers['Content-Length'] = (string) strlen($slice);

        return response($slice, 206, $headers);
    }
    $headers['Content-Length'] = (string) $size;

    return response($data, 200, $headers);
})->where('file', '[A-Za-z0-9._-]+')->withoutMiddleware('web')->name('owner-gift.file');

Route::get('/images/special_message.svga', function () {
    $manifest = json_decode((string) @file_get_contents(base_path('app/Support/VoiceRoomsBinaries/manifest.json')), true);
    foreach (is_array($manifest) ? $manifest : [] as $entry) {
        if (($entry['path'] ?? null) === 'public/images/special_message.svga') {
            $data = base64_decode((string) @file_get_contents(base_path((string) $entry['data'])));
            abort_unless(hash('sha256', $data) === ($entry['sha256'] ?? null), 404);

            return response($data, 200, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'public, max-age=86400']);
        }
    }
    abort(404);
})->withoutMiddleware('web')->name('voice-rooms.special-message');

// A hashed panel bundle that a deploy replaced: a page cached before it still asks for the old address (see PanelAssets::currentFileFor).
Route::get('/build/panel/{file}', function (string $file) {
    $current = \App\Admin\Support\PanelAssets::currentFileFor($file);
    abort_if($current === null, 404);

    return response()->file($current, ['Cache-Control' => 'public, max-age=300', 'Content-Type' => str_ends_with($file, '.css') ? 'text/css; charset=UTF-8' : 'application/javascript; charset=UTF-8']);
})->where('file', '[A-Za-z0-9._-]+')->withoutMiddleware('web')->name('panel.bundle.stale'); // a public asset: no session, no cookie

// the panels' private realtime channels (the notification bells): the staff session, not an app token
Route::post('/panel-broadcasting/auth', [\App\Http\Controllers\PanelRealtimeAuthController::class, 'auth'])->middleware('throttle:120,1')->name('panel.broadcasting.auth');

Route::get('/page/{name}', [\App\Http\Controllers\PublicPageController::class, 'show'])->middleware(['localization', \App\Http\Middleware\PublicPageHeaders::class])->name('public.page');

// The five fixed public pages live in `pages` (Settings > Pages) and are served by one controller, the same one as /page/{name}; the
// old links stay because the stores and the e-mails point at them. Google Play requires the privacy policy, the child-safety standards
// and the account-deletion page at public URLs and refuses the release without them.
foreach ([
    '/privacy-policy' => ['privacy', 'public.privacy-policy'],
    '/terms-of-service' => ['terms', 'public.terms-of-service'],
    '/about-us' => ['about', 'public.about-us'],
    '/child-safety' => ['child-safety', 'public.child-safety'],
    'delete-account' => ['delete-account', 'public.delete-account'],
] as $uri => [$page, $routeName]) {
    Route::get($uri, fn () => app(\App\Http\Controllers\PublicPageController::class)->fixed($page))->middleware(\App\Http\Middleware\PublicPageHeaders::class)->name($routeName);
}

Route::get('/', fn (\Illuminate\Http\Request $request) => app(\App\Contracts\HomePage::class)->response($request));

// Override Grid Sortable Route for Octane compatibility (outside admin group)
Route::post('admin/_grid-sortable_', [\App\Admin\Controllers\OctaneGridSortableController::class, 'sort'])
    ->middleware(['web', 'admin'])
    ->name('laravel-admin-grid-sortable');

Route::group(
    [
        'prefix' => config('admin.route.prefix'),
        'namespace' => config('admin.route.namespace'),
        'middleware' => [
            'web',
            'admin',
            'adminIp',
            //            'adminGeneralBan',
            'multiLanguage',
        ],
        'as' => config('admin.route.prefix') . '.',
    ],
    function () {
        Route::post('android-setting', [AppSettingsController::class, 'android'])->name('android-setting');
        Route::post('ios-setting', [AppSettingsController::class, 'ios'])->name('ios-setting');
        Route::post('huawi-setting', [AppSettingsController::class, 'hawawi'])->name('huawi-setting');

        Route::post('postAddSitin', [AppSettingsController::class, 'postAddSitin'])->name('postAddSitin');
        // the configs saver the features' settings screens post to: the keys it takes are the features' ('config.writable_key' slot)
        Route::post('update-configs', [ConfigController::class, 'updateConfigs'])->name('update-configs');
        // the third-party settings saver (the Firebase identity, and each feature's own login / video-library / rollout keys: 'settings.third_party_key' slot)
        Route::post('update-third-party-settings', [ConfigController::class, 'updateThirdPartySettings'])->name('update-third-party-settings');

        Route::post('/app-settings/update', [SettingsController::class, 'update'])->name('app.settings.update');
        Route::post('/app-config/update', [SettingsController::class, 'updateAppConfig'])->name('app-config.update');
        Route::post('/app-config/login-video', [SettingsController::class, 'storeLoginVideo'])->name('app-config.login-video.store');
        Route::post('/app-config/login-video/delete', [SettingsController::class, 'destroyLoginVideo'])->name('app-config.login-video.destroy');
        Route::post('/app-config/loader', [SettingsController::class, 'storeLoader'])->name('app-config.loader.store');
        Route::post('/app-colors/update', [\App\Http\Controllers\PanelColorsController::class, 'update'])->name('app-colors.update');
        Route::post('/app-colors/reset', [\App\Http\Controllers\PanelColorsController::class, 'reset'])->name('app-colors.reset');
        Route::post('/app-icons/update', [\App\Http\Controllers\AppIconsController::class, 'update'])->name('app-icons.update');
        Route::post('/app-icons/reset', [\App\Http\Controllers\AppIconsController::class, 'reset'])->name('app-icons.reset');

        Route::resource('auth/users', 'AdminUserController')->names([
            'index' => 'auth.users.index',
            'create' => 'auth.users.create',
            'store' => 'auth.users.store',
            'show' => 'auth.users.show',
            'edit' => 'auth.users.edit',
            'update' => 'auth.users.update',
            'destroy' => 'auth.users.destroy',
        ]);

    }
);


// <panel>/auth/setting lives in the scoped portal's own routes (Portal\
// AuthController@getSetting, behind portal.type). A duplicate here pointed to a
// non-existent class and, registering later, shadowed the working module route.

// Switches LogApiRequestResponse's full request/response recording on for these
// user ids (an empty list switches it off). POST so the web group's CSRF check
// applies; platform admins only via AdminRbacGuard's bare-mount rule; the call is
// recorded in admin_operation_log by the 'admin' group's admin.log.
Route::middleware(['admin'])->post('request-log-toggle', function (\Illuminate\Http\Request $request) {
    $data = $request->validate([
        'ids'        => ['present', 'array'],
        'ids.*'      => ['integer', 'min:1'],
        'header_log' => ['sometimes', 'boolean'],
    ]);

    $ids = array_values(array_map('intval', $data['ids']));
    $headerLog = (bool) ($data['header_log'] ?? false);

    settings()->set('debug_ids', $ids);
    settings()->set('header_log', $headerLog);

    return response()->json(['debug_ids' => $ids, 'header_log' => $headerLog]);
});

Route::middleware(['admin'])->get('get-setting/{key}', function ($key) {
    return settings()->get($key);
});

// In your web.php
Route::get('/deeplink/{target?}', [\App\Http\Controllers\General\DeepLinkController::class, 'index']);

// The panel as an installable app: its manifest (brand name, logo, colours from the settings) and the square icons it points at; public, nothing private in them.
Route::get('/manifest.json', [\App\Admin\Controllers\PwaController::class, 'manifest'])->name('manifest.json');
Route::get('/pwa-icon/{size}.png', [\App\Admin\Controllers\PwaController::class, 'icon'])->whereNumber('size')->name('pwa.icon');


Route::middleware(['admin'])->get('/octane', function () {
    Cache::store('octane')->clear();

    return 'Octane Swoole memory cache cleared!';
});

// Both queue routes change process state, so they are POST (CSRF-checked) and platform-admin only (AdminRbacGuard::OPS_SUPER_ONLY).
Route::middleware(['admin'])->post('/restart-queues', function () {
    try {
        Artisan::call('queue:restart');
        return "✅ Artisan queue:restart signaled successfully.";
    } catch (\Exception $e) {
        return "❌ Failed to signal queue:restart: " . $e->getMessage();
    }
});


Route::middleware(['admin'])->post('/queue-control/{queue}', function ($queue) {

    // Hard allow-list of the queues the supervisor programs serve (docker/*-supervisor.conf).
    // NEVER pass free-form input to the shell: $queue is matched against this static
    // enum and additionally escaped, so command injection is impossible.
    $allowedQueues = [
        'default', 'notification', 'notification_heavy',
        'heavy1', 'heavy2', 'heavy3',
        'optimization-images',
    ];
    // the queues the installed features serve ('queue.name' panel slot: name)
    $allowedQueues = array_merge($allowedQueues, array_column(\App\Admin\Support\PanelSlots::all('queue.name'), 'name'));

    if (!in_array($queue, $allowedQueues, true)) {
        return response()->json(['error' => __('Unknown queue.')], 422);
    }

    $safeQueue = escapeshellarg($queue);

    $check = shell_exec('ps aux | grep ' . escapeshellarg("queue:work --queue={$queue}") . ' | grep -v grep');

    if ($check) {
        $output = [];
        $returnVar = 0;
        exec('php artisan queue:restart 2>&1', $output, $returnVar);
        return response()->json([
            'action' => 'restarted',
            'queue' => $queue,
            'return_code' => $returnVar,
            'output' => $output
        ]);
    } else {
        $output = [];
        $returnVar = 0;
        exec('php artisan queue:work --queue=' . $safeQueue . ' --tries=1 2>&1 &', $output, $returnVar);

        return response()->json([
            'action' => 'started',
            'queue' => $queue,
            'return_code' => $returnVar,
            'output' => $output
        ]);
    }
});


// The Queue Monitor is a panel screen: admin/queue-monitor and admin/queue-monitor/status (config/portal_screens.php, row admin-queue-monitor).

// Android App Links. Package + signing fingerprint come from config/applinks.php (env), never the repo; 404 when unset.
Route::get('.well-known/assetlinks.json', \App\Http\Controllers\Web\AssetLinksController::class)->name('assetlinks');
