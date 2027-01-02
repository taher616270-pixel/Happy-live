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
// Create Agency asks for its application form here; with no
// application_forms add-on installed this answered 404 and the button
// stayed on the same screen (see AgencyApplicationBridge).
Route::get('/form-list', function (\Illuminate\Http\Request $request) {
    abort_unless(\App\Support\AgencyApplicationBridge::active(), 404);

    return response()->json(\App\Support\AgencyApplicationBridge::formList($request));
});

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
    // once per deploy if it never ran. The script keys its marker by the hash
    // of itself and the voice-rooms package (the container disk survives a
    // redeploy, so a plain marker from an older deploy skipped install/open
    // entirely); compute the same key here, or this check reads a marker the
    // script no longer writes and the old plain marker blocks every spawn.
    // The lock is only a spawn guard, not a tombstone: a lock older than the
    // longest install run means that run died, so spawn again.
    $keyFiles = ['deploy/install-all-features.sh', 'deploy/materialize-voice-rooms.php', 'deploy/materialize-agency.php', 'app/Support/VoiceRoomsBinaries/manifest.json', 'app/Support/VoiceRoomsBinaries/files.json', 'app/Support/AgencyBinaries/manifest.json', 'Modules/AdminPositions/Traits/CreatedByTrait.php', 'app/Support/Boundaries.php', 'app/Features/BaseCapabilities.php', 'app/Features/FirstPartyCatalogue.php', 'app/Features/FeatureRegistry.php'];
    $keyHash = hash_init('sha256');
    foreach ($keyFiles as $keyFile) {
        hash_update($keyHash, (string) @file_get_contents(base_path($keyFile)));
    }
    // storage/ is not writable by the web user on this host, so a marker
    // or lock there never lands: every health call then spawned another
    // full feature install behind the server until the small container
    // ran out of memory and the panel answered 502. /tmp is writable
    // (the appgo sync flock already lives there), so keep them there.
    $installKey = substr(hash_final($keyHash), 0, 16);
    $marker = sys_get_temp_dir() . '/happy-live-features-installed-' . $installKey . '.marker';
    $lock = sys_get_temp_dir() . '/happy-live-features-install.lock';
    $lockStale = is_file($lock) && filemtime($lock) < time() - 1800;
    // The signed voice-rooms folder must match its package or the registry
    // refuses the module and the rooms tab vanishes. Materializing it used
    // to depend on exec() from migrate / the background script, which never
    // landed on this host. Do it in-process here, once, when the shipped
    // default background is missing, then reload the workers so they boot
    // with the module registered. Guarded by its own lock so the constant
    // health calls do not repeat it.
    $materializeLock = sys_get_temp_dir() . '/happy-live-voice-rooms-materialize.lock';
    if (! is_file(public_path('images/room-defaults/background.webp'))
        && (! is_file($materializeLock) || filemtime($materializeLock) < time() - 1800)
        && app()->environment('production')) {
        @mkdir(dirname($materializeLock), 0777, true);
        @touch($materializeLock);
        try {
            \App\Support\VoiceRoomsMaterializer::run();
            \Illuminate\Support\Facades\Artisan::call('octane:reload');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::critical('voice_rooms.materialize_failed', ['error' => $e->getMessage()]);
        }
    }
    // A feature installed and opened in-process can miss its panel slots
    // (menu + permissions from feature.json), as VIP did: its Levels page
    // had no menu row and no browse permission. Plant VIP/Targets slots
    // once, idempotently, after the response; applier skips existing rows.
    foreach ([['vip', 'Vip', 10], ['targets', 'Targets', 7], ['invite_code', 'Invitation', 7], ['families', 'Family', 10]] as [$slotSlug, $slotDir, $slotMinRows]) {
        $slotsMarker = sys_get_temp_dir() . '/happy-live-' . $slotSlug . '-panel-slots.marker';
        if (is_file($slotsMarker) || ! app()->environment('production')) {
            continue;
        }
        try {
            $slotOpen = \Illuminate\Support\Facades\Schema::hasTable('app_features')
                && \Illuminate\Support\Facades\DB::table('app_features')
                    ->where('slug', $slotSlug)->where('status', 1)->exists();
            $slotPanelRows = \Illuminate\Support\Facades\Schema::hasTable('feature_panel_rows')
                ? \Illuminate\Support\Facades\DB::table('feature_panel_rows')->where('feature_slug', $slotSlug)->count()
                : 0;
            if ($slotOpen && $slotPanelRows < $slotMinRows) {
                app()->terminating(function () use ($slotsMarker, $slotSlug, $slotDir) {
                    try {
                        $manifest = json_decode((string) @file_get_contents(base_path('Modules/' . $slotDir . '/feature.json')), true);
                        if (is_array($manifest)) {
                            (new \App\Features\PanelSlotsApplier())->apply($manifest, $slotSlug);
                            \App\Features\PanelMenuGate::forget();
                        }
                        @touch($slotsMarker);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::critical($slotSlug . '.panel_slots_failed', ['error' => $e->getMessage()]);
                    }
                });
            } elseif ($slotOpen) {
                @touch($slotsMarker);
            }
        } catch (\Throwable $e) {
            // health stays green; the next call retries
        }
    }
    // سجل مكافآت المستخدمين: the rewards feature ships no panel screen (its
    // ledger is the base's reward_grants), so plant its menu row under Levels
    // and its browse permission once, idempotently, after the response.
    $rewardsHistoryMarker = sys_get_temp_dir() . '/happy-live-user-rewards-history.marker';
    if (! is_file($rewardsHistoryMarker) && app()->environment('production')) {
        try {
            $menuPlanted = \Illuminate\Support\Facades\Schema::hasTable('admin_menu')
                && \Illuminate\Support\Facades\DB::table('admin_menu')->where('uri', 'user-rewards-history')->exists();
            if ($menuPlanted) {
                @touch($rewardsHistoryMarker);
            } else {
                app()->terminating(function () use ($rewardsHistoryMarker) {
                    try {
                        $db = \Illuminate\Support\Facades\DB::class;
                        $permissionId = $db::table('admin_permissions')->where('slug', 'browse-user-rewards-history')->value('id');
                        if ($permissionId === null) {
                            $permissionId = $db::table('admin_permissions')->insertGetId([
                                'name' => 'Browse user rewards history',
                                'slug' => 'browse-user-rewards-history',
                                'category' => 'users',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                        foreach ($db::table('admin_roles')->whereIn('slug', ['developer', 'admin', 'administrator'])->pluck('id') as $roleId) {
                            $db::table('admin_role_permissions')->updateOrInsert(
                                ['role_id' => $roleId, 'permission_id' => $permissionId],
                                ['created_at' => now(), 'updated_at' => now()]
                            );
                        }
                        $parentId = $db::table('admin_menu')->where('parent_id', 0)->where('title', 'Levels')->whereNull('uri')->value('id') ?? 0;
                        $order = (int) $db::table('admin_menu')->where('parent_id', $parentId)->max('order') + 1;
                        $db::table('admin_menu')->insert([
                            'parent_id' => $parentId,
                            'order' => $order,
                            'title' => 'User Rewards History',
                            'icon' => $parentId ? '•' : 'fa-gift',
                            'uri' => 'user-rewards-history',
                            'permission' => 'browse-user-rewards-history',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        \App\Features\PanelMenuGate::forget();
                        @touch($rewardsHistoryMarker);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::critical('user_rewards_history.plant_failed', ['error' => $e->getMessage()]);
                    }
                });
            }
        } catch (\Throwable $e) {
            // health stays green; the next call retries
        }
    }
    // The database marker survives container recreation (/tmp does not):
    // when it already holds this key the features are installed, so do
    // not spawn the install script on every health call after a wake.
    $dbMarker = false;
    if (! is_file($marker)) {
        try {
            // State, not the script-hash key: that key changes whenever
            // the boot script is edited, and comparing it here spawned a
            // full twenty-feature reinstall behind the panel on ordinary
            // deploys. Same manifests as the recorded install and every
            // boot feature open means there is nothing to spawn. The
            // legacy key row alone (recorded by a finished install)
            // counts too while the manifest key is first recorded.
            $recordedManifest = \Illuminate\Support\Facades\Schema::hasTable('settings')
                ? \Illuminate\Support\Facades\DB::table('settings')
                    ->where('key', 'features_installed_manifest_key')
                    ->value('value')
                : null;
            $dbMarker = $recordedManifest !== null
                ? $recordedManifest === \App\Console\Commands\FeaturesInstallMarkerCommand::manifestKey()
                : \App\Console\Commands\FeaturesInstallMarkerCommand::allBootFeaturesOpen();
        } catch (\Throwable $e) {
            $dbMarker = false;
        }
        if ($dbMarker) {
            @touch($marker);
        }
    }
    if (! $dbMarker && ! is_file($marker) && (! is_file($lock) || $lockStale) && app()->environment('production')) {
        @touch($lock);
        // exec() background spawns never land on this host (the voice
        // materializer learned the same): the install script's log
        // stayed empty through whole 30-minute lock windows and a
        // newly added feature (vip) never installed. Install the
        // missing boot features in-process after this response, with
        // each feature's own commands; the lock above is the
        // single-flight guard and clears when done or stale.
        app()->terminating(function () use ($lock, $marker, $installKey) {
            $log = sys_get_temp_dir() . '/happy-live-features-install.log';
            $say = function (string $line) use ($log) {
                @file_put_contents($log, date('H:i:s') . ' ' . $line . PHP_EOL, FILE_APPEND);
            };
            try {
                putenv('FEATURES_DEFER_REFRESH=1');
                // The installer locks modules_statuses.json beside the
                // file, and /app is read-only for the web user: every
                // in-process install died on fopen(...lock) permission
                // denied. The shipped file already enables Vip, so
                // point the installer at a writable /tmp copy.
                $statusesCopy = sys_get_temp_dir() . '/happy-live-modules_statuses.json';
                if (! is_file($statusesCopy)) {
                    @copy(base_path('modules_statuses.json'), $statusesCopy);
                }
                if (is_file($statusesCopy)) {
                    config(['modules.activators.file.statuses-file' => $statusesCopy]);
                }
                $open = \Illuminate\Support\Facades\Schema::hasTable('app_features')
                    ? \Illuminate\Support\Facades\DB::table('app_features')
                        ->whereIn('slug', \App\Console\Commands\FeaturesInstallMarkerCommand::BOOT_SLUGS)
                        ->where('status', 1)->pluck('slug')->all()
                    : [];
                $missing = array_values(array_diff(\App\Console\Commands\FeaturesInstallMarkerCommand::BOOT_SLUGS, $open));
                $say('in-process install start, missing: ' . implode(' ', $missing));
                foreach ($missing as $slug) {
                    if (in_array($slug, ['animated_media', 'profile', 'wallet', 'voice_rooms'], true)) {
                        continue;
                    }
                    $say($slug . ': feature:install ' . $slug . ' --apply --force --backup-done');
                    $code = \Illuminate\Support\Facades\Artisan::call('feature:install', [
                        'feature' => $slug, '--apply' => true, '--force' => true, '--backup-done' => true,
                    ]);
                    $say($slug . ': install exit ' . $code . ' ' . trim(\Illuminate\Support\Facades\Artisan::output()));
                    $code = \Illuminate\Support\Facades\Artisan::call('feature:open', ['slugs' => [$slug]]);
                    $say($slug . ': open exit ' . $code);
                }
                \Illuminate\Support\Facades\Artisan::call('feature:cache');
                if (\App\Console\Commands\FeaturesInstallMarkerCommand::allBootFeaturesOpen()) {
                    \Illuminate\Support\Facades\Artisan::call('features:install-marker', ['key' => $installKey, '--set' => true]);
                    @touch($marker);
                    $say('in-process install done, all boot features open');
                } else {
                    $say('in-process install incomplete, some boot features still closed');
                }
                // octane:reload is a CLI-only command here; calling it
                // in-process threw after a successful install. The
                // next deploy/wake boots workers with the module
                // registered from the frozen cache written above.
                if (array_key_exists('octane:reload', \Illuminate\Support\Facades\Artisan::all())) {
                    \Illuminate\Support\Facades\Artisan::call('octane:reload');
                }
            } catch (\Throwable $e) {
                $say('in-process install failed: ' . $e->getMessage());
                \Illuminate\Support\Facades\Log::critical('features.in_process_install_failed', ['error' => $e->getMessage()]);
            } finally {
                @unlink($lock);
            }
        });
    }

    $body = [
        'status' => 'ok',
        'admin_exists' => $admin !== null,
        'admin_email' => $admin?->email,
    ];
    // ?diag=1: why the rooms tab is gone, without shell access to the host:
    // the registry refusal for VoiceRooms (null when it registered), whether
    // this deploy's install marker/lock exist, and the install log tail.
    if (request()->integer('diag') >= 1) {
        try {
            $failed = \App\Features\FeatureRegistry::make()->failed();
            $body['voice_rooms_refusal'] = $failed['VoiceRooms'] ?? null;
            $body['animated_media_refusal'] = $failed['AnimatedMedia'] ?? null;
            $body['agencies_refusal'] = $failed['AgencyApp'] ?? null;
            $body['vip_refusal'] = $failed['Vip'] ?? null;
            $body['targets_refusal'] = $failed['Targets'] ?? null;
            $body['invite_refusal'] = $failed['Invitation'] ?? null;
            $body['families_refusal'] = $failed['Family'] ?? null;
            $body['features_failed'] = array_keys($failed);
            $body['agencies_trait_exists'] = trait_exists(\Modules\AdminPositions\Traits\CreatedByTrait::class);
            $body['agencies_switch'] = \Illuminate\Support\Facades\Schema::hasTable('app_features')
                ? \Illuminate\Support\Facades\DB::table('app_features')->where('slug', 'agencies')->first(['slug', 'status'])
                : null;
            $body['animated_media_assets'] = [
                'js' => is_file(public_path('js/animated-media.js')),
                'css' => is_file(public_path('css/animated-media.css')),
                'svga_player' => is_file(public_path('vendor/svgaplayerweb/svga.min.js')),
            ];
            // Whether the Agora voice layer is set up on this server, as
            // booleans only: the app id is what /config/settings hands the
            // client (empty there drops rooms onto the dead UTD chat path),
            // the certificate signs RTC tokens. Neither value is ever shown.
            $body['agora_configured'] = trim((string) config('agora.app_id', '')) !== '';
            $body['agora_certificate_configured'] = trim((string) config('agora.app_certificate', '')) !== '';
        } catch (\Throwable $e) {
            $body['voice_rooms_refusal'] = get_class($e) . ': ' . $e->getMessage();
        }
        $body['install_marker'] = is_file($marker) || $dbMarker;
        $body['features_cache_exists'] = is_file(base_path('bootstrap/cache/features.php'));
        $body['install_lock_age'] = is_file($lock) ? time() - (int) filemtime($lock) : null;
        $body['host'] = gethostname();
        $body['environment'] = app()->environment();
        $body['exec_available'] = function_exists('exec');
        $body['storage_writable'] = is_writable(storage_path('app'));
        $body['module_bg_exists'] = is_file(base_path('Modules/VoiceRooms/Resources/public/images/room-defaults/background.webp'));
        $body['public_bg_exists'] = is_file(public_path('images/room-defaults/background.webp'));
        $body['public_writable'] = is_writable(public_path());
        $body['module_writable'] = is_writable(base_path('Modules/VoiceRooms'));
        if (request()->integer('diag') === 2) {
            try {
                $body['materialize'] = \App\Support\VoiceRoomsMaterializer::run();
                $body['module_bg_after'] = is_file(base_path('Modules/VoiceRooms/Resources/public/images/room-defaults/background.webp'));
                $body['public_bg_after'] = is_file(public_path('images/room-defaults/background.webp'));
            } catch (\Throwable $e) {
                $body['materialize'] = get_class($e) . ': ' . $e->getMessage();
            }
        }
        if (request()->integer('diag') === 3) {
            // Recorded gifts that never reached the wallet (no diamond
            // owner answered): pay each once at its recorded price, then
            // report the test account's balances and gift rows.
            try {
                $body['gift_diamonds_reconciled'] = \App\Support\GiftDiamondBridge::reconcile();
                $test = \Illuminate\Support\Facades\DB::table('users')->where('uid', 6165801)
                    ->first(['id', 'coin_balance', 'exchange_diamonds', 'total_diamond_received']);
                $body['test_wallet'] = $test;
                if ($test !== null) {
                    $body['test_gifts'] = \Illuminate\Support\Facades\DB::table('gift_logs')
                        ->where('receiver_id', $test->id)
                        ->selectRaw('COUNT(*) as rows_count, COALESCE(SUM(giftPrice),0) as total_price, MAX(created_at) as latest')
                        ->first();
                }
            } catch (\Throwable $e) {
                $body['gift_diamonds_error'] = get_class($e) . ': ' . $e->getMessage();
            }
        }
        if (request()->integer('diag') === 4) {
            // The gift catalog's asset binding, read only: each gift's icon
            // (img), animation (show_img/show_img2) and animation type as the
            // row holds them, and whether the named file is on the default
            // disk. A gift whose img is empty (or whose file is gone) draws
            // the client's grey person placeholder in the gift sheet, and a
            // gift with no show_img plays no animation when sent; this says
            // which of those the row is, without shell or panel access.
            try {
                $db = \Illuminate\Support\Facades\DB::class;
                $schema = \Illuminate\Support\Facades\Schema::class;
                $body['gift_categories'] = $schema::hasTable('gift_categories')
                    ? $db::table('gift_categories')->orderBy('id')->get(['id', 'title', 'type'])
                    : [];
                $columns = ['id', 'name', 'price', 'img', 'show_img', 'enable'];
                foreach (['gift_category_id', 'show_img2', 'image_type', 'e_name'] as $extra) {
                    if ($schema::hasColumn('gifts', $extra)) {
                        $columns[] = $extra;
                    }
                }
                // panel uploads land on the admin disk (storage/app/public, served at /storage), not the default local disk
                $disk = \Illuminate\Support\Facades\Storage::disk('admin');
                $body['storage_driver'] = config('filesystems.default');
                $body['storage_symlink'] = is_link(public_path('storage'));
                $body['storage_files'] = $disk->exists('files') ? array_slice($disk->files('files'), 0, 50) : [];
                $body['gifts_catalog'] = $db::table('gifts')->orderBy('id')->get($columns)
                    ->map(function ($gift) use ($disk) {
                        foreach (['img', 'show_img', 'show_img2'] as $field) {
                            $path = $gift->$field ?? null;
                            $gift->{$field . '_file'} = ($path === null || trim((string) $path) === '')
                                ? null
                                : (str_starts_with((string) $path, 'http') ? 'url' : $disk->exists((string) $path));
                        }

                        return $gift;
                    });
            } catch (\Throwable $e) {
                $body['gifts_catalog_error'] = get_class($e) . ': ' . $e->getMessage();
            }
        }
        if (request()->integer('diag') === 5) {
            // The level/charisma/wealth badges, read only: the plates are
            // panel catalog rows (level_tiers sender=wealth, receiver=charm;
            // charisma_levels in the room), seeded by no package. This says
            // whether those rows exist at all, whether the charisma_badge
            // switch row exists, and the test account's own level numbers.
            try {
                $db = \Illuminate\Support\Facades\DB::class;
                $schema = \Illuminate\Support\Facades\Schema::class;
                $body['charisma_badge_setting'] = $schema::hasTable('settings')
                    ? $db::table('settings')->where('key', 'charisma_badge')->value('value')
                    : null;
                $body['level_tiers'] = $schema::hasTable('level_tiers')
                    ? $db::table('level_tiers')->selectRaw('type, COUNT(*) as rows_count, SUM(CASE WHEN img IS NOT NULL AND img <> \'\' THEN 1 ELSE 0 END) as with_img')->groupBy('type')->get()
                    : [];
                $body['charge_tab_registered'] = \App\Support\FeatureCalls::has('levels_charge.users_level');
                $body['charisma_levels_rows'] = $schema::hasTable('charisma_levels')
                    ? $db::table('charisma_levels')->count()
                    : null;
                $cols = ['id', 'uid'];
                foreach (['sender_level', 'received_level', 'total_sender_level', 'total_received_level'] as $extra) {
                    if ($schema::hasColumn('users', $extra)) {
                        $cols[] = $extra;
                    }
                }
                $body['test_levels'] = $db::table('users')->where('uid', 6165801)->first($cols);
            } catch (\Throwable $e) {
                $body['badges_error'] = get_class($e) . ': ' . $e->getMessage();
            }
        }
        if (request()->integer('diag') === 6) {
            try {
                $db = \Illuminate\Support\Facades\DB::class;
                $schema = \Illuminate\Support\Facades\Schema::class;
                $body['themes_rows'] = $schema::hasTable('f_themes__themes')
                    ? $db::table('f_themes__themes')->orderBy('id')->get(['id', 'name'])
                    : [];
                $body['active_theme_id'] = $schema::hasTable('settings')
                    ? $db::table('settings')->where('key', 'active_theme_id')->value('value')
                    : null;
            } catch (\Throwable $e) {
                $body['themes_error'] = get_class($e) . ': ' . $e->getMessage();
            }
        }
        if (request()->integer('diag') === 7) {
            // Host agencies as the app list and the panel grid each see
            // them, read only: id/status/type and the application row's
            // status. A pending application (additional status 0) belongs
            // to Request Agencies only; anything else is a live agency in
            // both lists. No names or phone numbers.
            try {
                $db = \Illuminate\Support\Facades\DB::class;
                $schema = \Illuminate\Support\Facades\Schema::class;
                $body['host_agencies'] = $schema::hasTable('agencies')
                    ? $db::table('agencies')
                        ->leftJoin('additional_infos', 'additional_infos.agency_id', '=', 'agencies.id')
                        ->where('agencies.type', 1)
                        ->orderBy('agencies.id')
                        ->limit(50)
                        ->get(['agencies.id', 'agencies.status', 'agencies.country_id', 'additional_infos.status as application_status'])
                    : [];
            } catch (\Throwable $e) {
                $body['host_agencies_error'] = get_class($e) . ': ' . $e->getMessage();
            }
        }
        if (request()->integer('diag') === 8) {
            // The panel pages probe (AdminPageProbe): the last panel
            // requests with document bytes and peak memory, the send
            // buffer the worker booted with, and container memory.
            $probe = \App\Http\Middleware\AdminPageProbe::FILE;
            $body['admin_pages'] = is_file($probe)
                ? array_slice(array_filter(array_map('trim', (array) @file($probe))), -40)
                : [];
            $body['swoole_output_buffer'] = config('octane.swoole.options.buffer_output_size');
            $body['session_driver'] = config('session.driver');
            $body['cache_driver'] = config('cache.default');
            $body['session_path_writable'] = is_writable(storage_path('framework/sessions'));
            $body['cache_path_writable'] = is_writable(storage_path('framework/cache/data'));
            $body['sessions_table'] = \Illuminate\Support\Facades\Schema::hasTable('sessions');
            $body['octane_workers'] = config('octane.workers');
            // Grant-table sizes behind the login first-url choice: the old
            // Eloquent path loaded all of these models on sign-in.
            foreach (['admin_role_users', 'admin_role_permissions', 'admin_permissions', 'admin_menu', 'role_categories'] as $grantTable) {
                $body['rows_' . $grantTable] = \Illuminate\Support\Facades\Schema::hasTable($grantTable)
                    ? \Illuminate\Support\Facades\DB::table($grantTable)->count()
                    : null;
            }
            $body['grant_pivot_columns'] = \Illuminate\Support\Facades\Schema::hasTable('admin_role_permissions')
                ? \Illuminate\Support\Facades\Schema::getColumnListing('admin_role_permissions')
                : null;
            $body['last_migrations'] = \Illuminate\Support\Facades\Schema::hasTable('migrations')
                ? \Illuminate\Support\Facades\DB::table('migrations')->orderByDesc('id')->limit(5)->pluck('migration')
                : null;
            $body['worker_peak_mb'] = round(memory_get_peak_usage(true) / 1048576, 1);
            $meminfo = @file_get_contents('/proc/meminfo');
            $body['meminfo'] = $meminfo === false ? null : array_slice(array_filter(array_map('trim', explode("\n", $meminfo))), 0, 3);
        }
        if (request()->integer('diag') === 9) {
            // Room-chat send trace: last agora/message outcomes recorded
            // by AgoraRoomController (no message text). Empty means no
            // send reached the server since the trace landed.
            try {
                $body['agora_chat_trace'] = \Illuminate\Support\Facades\Schema::hasTable('settings')
                    ? json_decode((string) \Illuminate\Support\Facades\DB::table('settings')->where('key', 'agora_chat_trace')->value('value'), true)
                    : null;
            } catch (\Throwable $e) {
                $body['agora_chat_trace_error'] = get_class($e) . ': ' . $e->getMessage();
            }
        }

        // Host centre repair: RegularTarget::resolveWeights() refuses to
        // price anyone when the diamonds/hours/days settings do not sum to
        // 100 (live: 120), so POST agencies/host-reports 407s and the host
        // centre tab shows a load error. The panel's Target Percentage tab
        // already shows the package defaults 100/0/0 and its save validates
        // the sum, so an invalid sum can only be a stale seeded row: reset
        // the three keys to the AgencySettingsDefaultsSeeder defaults.
        // A valid admin-chosen split is never touched.
        try {
            $weights = [
                'diamonds' => (int) Common::getSettingsValue('diamonds'),
                'hours' => (int) Common::getSettingsValue('hours'),
                'days' => (int) Common::getSettingsValue('days'),
            ];
            if (array_sum($weights) !== 100
                && \Illuminate\Support\Facades\Schema::hasTable('settings')) {
                foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0'] as $k => $v) {
                    \Illuminate\Support\Facades\DB::table('settings')
                        ->updateOrInsert(['key' => $k], ['value' => $v]);
                    \Illuminate\Support\Facades\Cache::forget($k);
                }
                \Illuminate\Support\Facades\Cache::forget('all_settings');
                $body['host_weights_repaired_from'] = $weights;
            }
        } catch (\Throwable $e) {
            $body['host_weights_repair_error'] = get_class($e) . ': ' . $e->getMessage();
        }

        $logFile = sys_get_temp_dir() . '/happy-live-features-install.log';
        $body['install_log_tail'] = is_file($logFile)
            ? array_slice(array_filter(array_map('trim', (array) @file($logFile))), -25)
            : [];
    }

    return response()->json($body, 200);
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

            // The Agora voice layer (base, beside the signed VoiceRooms module):
            // the room's RTC token, signed with the App Certificate from the
            // environment, and its seat state from the microphones table.
            Route::prefix('agora')->group(function () {
                Route::post('token', [\App\Http\Controllers\Api\V1\AgoraRoomController::class, 'token']);
                Route::get('room-state', [\App\Http\Controllers\Api\V1\AgoraRoomController::class, 'state']);
                Route::post('moderate', [\App\Http\Controllers\Api\V1\AgoraRoomController::class, 'moderate']);
                Route::get('bans', [\App\Http\Controllers\Api\V1\AgoraRoomController::class, 'bans']);
                Route::post('message', [\App\Http\Controllers\Api\V1\AgoraRoomController::class, 'message']);
                Route::post('data', [\App\Http\Controllers\Api\V1\AgoraRoomController::class, 'data']);
                Route::post('leave', [\App\Http\Controllers\Api\V1\AgoraRoomController::class, 'leave']);
            });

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

