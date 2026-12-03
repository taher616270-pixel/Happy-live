<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\ConfigValuesRequest;
use App\Models\Config;
use App\Helpers\Common;
use Illuminate\Http\Request;
use App\Services\ConfigService;
use App\Services\SettingsService;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config as LaravelConfig;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Auth\Permission;

class ConfigController extends Controller
{

    protected $configService;
    public $permission_config_name = 'update_setting_button';

    /**
     * Fields every admin form posts that are NOT settings: CSRF + the redirect
     * bookkeeping read at the bottom of updateThirdPartySettings. Ignored, never
     * stored. `redirect_to` used to be persisted as a configs row by
     * updateConfigs (a feature's settings form posts it).
     */
    private const CONTROL_KEYS = ['_token', '_method', 'redirect_to', 'current_tab', 'inner_tab_type'];

    /**
     * The ONLY configs rows update-configs may write: the keys the installed features register ('config.writable_key' panel
     * slot: key, positive?) from the forms that post here. Before a list the loop wrote ANY posted key, so one form gated by
     * 'edit-update_setting_button' ("Update setting button" in the seeder - read as a button, handed out freely) could set
     * an exchange-rate key, shared (the app's shared_key) or a server credential, and Cache::forever() below made the poisoned value stick.
     * A key marked positive prices a real purchase and has no "off" value: a 0, a blank, a negative or a stray word stored there does not
     * disable it - it sells it - so it is rejected at the writer.
     */
    /**
     * The ONLY keys update-third-party-settings may write: the base's own below (the app's Firebase identity, read by /firebase-config; the
     * sign-up mail switch) and the keys the installed features register ('settings.third_party_key' panel slot: key, secret?, store?).
     * store 'configs' is a configs row; anything else is a settings row. A secret is never pre-filled in its
     * form, so a blank submit keeps the stored value.
     * (The engine credentials are not here: each feature keeps its own in the settings table and saves them from its own screen.)
     */

    /**
     * The ONLY configs rows getConfigValues (POST /config/keys-values, auth:sanctum, any logged-in user) may return: the public keys the installed
     * features register ('public_config_keys' of UserPayload). Everything else in the `configs` table (the engine secrets, provider keys, ...)
     * is a server credential and must never reach a client, no matter what it asks for. The allowlist filters BEFORE the lookup, so a
     * secret name can never be looked up.
     */

    /**
     * A value this form owns but cannot accept. Same shape as
     * rejectUnknownKeys(): nothing is written, and the admin is told why
     * instead of being shown a "Saved" toast over an unchanged field.
     */
    private function rejectInvalidAmount(Request $request, string $key, $value)
    {
        $message = __('Rejected: :key must be a whole number greater than zero. Received: :value. A price of zero does not switch the feature off - it gives it away; leave it unset to keep the feature closed.', [
            'key' => $key,
            'value' => $value === null || $value === '' ? '(empty)' : (string) $value,
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => false, 'message' => $message], 422);
        }

        admin_error(__('Not saved'), $message);

        return Redirect::back();
    }

    /**
     * Refuse the WHOLE submit, loudly, and write nothing. Silently dropping the
     * stray key would leave the admin looking at a "Saved" toast over a form
     * that did not save, so the rejection names the keys instead.
     */
    private function rejectUnknownKeys(Request $request, array $unknown)
    {
        return $this->refuseSave($request, __('Rejected: these fields are not editable from this form: :fields', ['fields' => implode(', ', $unknown)]));
    }

    /** nothing was written: say why (422 for an ajax / json call, an error box and back for the form) */
    private function refuseSave(Request $request, string $message)
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => false, 'message' => $message], 422);
        }

        admin_error(__('Not saved'), $message);

        return Redirect::back();
    }

    public function __construct(ConfigService $configService)
    {
        $this->configService = $configService;
    }

    public function getConfigValues(ConfigValuesRequest $request)
    {
        $configs = [];
        if (isset($request['keys'])) {
            // Allowlist filters BEFORE Common::getConfFromKey runs, so a
            // secret name can never be looked up.
            $keys = array_values(array_intersect($request['keys'], array_keys(\App\Support\UserPayload::extras(null, 'public_config_keys', null))));

            // No extra cache layer here: a feature controller's store charges
            // the features' prices are charged straight off
            // Common::getConf()/getConfig(), i.e. the `all_configs` rememberForever
            // cache, which admin saves flush immediately (Cache::forget('all_configs')
            // in updateConfigs / updateThirdPartySettings). A prior 300s
            // Cache::remember wrapped around getConfFromKey() here had its own key
            // ('config_keys_<hash>') that nothing ever flushed, so this endpoint could
            // show a price up to 5 minutes stale while the charge used the fresh one.
            // getConfFromKey() itself only reads the already-cached all_configs array —
            // two keys, no DB hit — so dropping the wrapper costs nothing and makes
            // shown price track charged price exactly.
            $configs = \App\Services\AppConfigService::getConfFromKey($keys);

            $configs = $configs->flatMap(function ($value) {
                return [
                    $value->name => $value->value,
                ];
            });
        }
        if ($request['enable-special'] == 1) {
            $configs['wapel_num']  =  0;   // The wabble has no count of uses any more (kept for the old app builds)
            $user                  = $request->user();
            // what the installed features add for the signed-in user: nothing registered = nothing added
            foreach (\App\Support\UserPayload::extras(null, 'config_values_special', $user) as $name => $value) {
                $configs[$name] = $value;
            }
        }
        // always an object ({}), also when no key was found: the app reads data[<key>]
        return Common::apiResponse(true, 'config returned success', (object) collect($configs)->all(), 200);
    }



    public function index()
    {
        $data = $this->configService->getAllConfigs();
        return Common::apiResponse(1, '', $data);
    }

    /**
     * Read a Firebase Setting value, falling back to $default (or '') when the
     * stored value is null/empty. Cached 300s under the bare key (the same key
     * SettingObserver flushes on save) — mirrors ColorController::colorSetting.
     */
    private function firebaseSetting(string $key, string $default = ''): string
    {
        // same bare cache key
        // (every firebase_* key here is a plain identifier, never in
        // the protected or spoof-sensitive sets) as the old
        // Cache::remember(300s). SettingObserver::saved() already forgets
        // this slot on every write, so the 300s TTL was redundant insurance
        // against staleness the observer already covers.
        $value = SettingsService::getSettingValue($key);

        return ($value !== null && trim((string) $value) !== '') ? (string) $value : $default;
    }

    /**
     * Public app-facing Firebase client config (Crashlytics / Auth / Firestore).
     * Per-platform identity read from the SETTINGS table so a white-label clone
     * configures its own Firebase from the panel. android.apiKey / iOS bucket etc.
     * fall back to the existing firebase_web_api_key / firebase_auth_domain where
     * sensible so a setup that only filled the SMS card still returns a usable key.
     */
    public function firebaseConfig()
    {
        $data = Cache::remember('firebase_config', 300, function () {
            $webApiKey  = $this->firebaseSetting('firebase_web_api_key');
            $authDomain = $this->firebaseSetting('firebase_auth_domain');
            // One Firebase project backs all platforms: senderId/projectId are
            // shared, so web/iOS reuse the android values when their own field is
            // blank. databaseURL is the single admin Realtime DB key, emitted on
            // every section (the Dart store reads it per-section). storageBucket
            // falls back to a shared bucket so a setup that only filled the SMS
            // card still gets Storage instead of '' (which the store nulls out).
            $databaseUrl   = $this->firebaseSetting('firebase_database_uri');
            $sharedSender  = $this->firebaseSetting('firebase_app_android_sender_id');
            $sharedProject = $this->firebaseSetting('firebase_app_android_project_id');
            $sharedBucket  = $this->firebaseSetting('firebase_app_android_bucket');

            $androidBucket = $this->firebaseSetting('firebase_app_android_bucket', $sharedBucket);
            $iosBucket     = $this->firebaseSetting('firebase_app_ios_bucket', $sharedBucket);
            $webBucket     = $this->firebaseSetting('firebase_app_web_bucket', $sharedBucket);

            return [
                'android' => [
                    'apiKey'            => $this->firebaseSetting('firebase_app_android_api_key', $webApiKey),
                    'appId'             => $this->firebaseSetting('firebase_app_android_app_id'),
                    'messagingSenderId' => $sharedSender,
                    'projectId'         => $sharedProject,
                    'storageBucket'     => $androidBucket,
                    'databaseURL'       => $databaseUrl,
                ],
                'ios' => [
                    'apiKey'            => $this->firebaseSetting('firebase_app_ios_api_key', $webApiKey),
                    'appId'             => $this->firebaseSetting('firebase_app_ios_app_id'),
                    'messagingSenderId' => $this->firebaseSetting('firebase_app_ios_sender_id', $sharedSender),
                    'projectId'         => $this->firebaseSetting('firebase_app_ios_project_id', $sharedProject),
                    'storageBucket'     => $iosBucket,
                    'databaseURL'       => $databaseUrl,
                ],
                // Web section (kIsWeb path in the Dart store). Reuses the shared
                // project's senderId/projectId; a clone only needs to fill the
                // web apiKey + appId (its own Firebase web app) from the panel.
                'web' => [
                    'apiKey'            => $this->firebaseSetting('firebase_app_web_api_key', $webApiKey),
                    'appId'             => $this->firebaseSetting('firebase_app_web_app_id'),
                    'messagingSenderId' => $this->firebaseSetting('firebase_app_web_sender_id', $sharedSender),
                    'projectId'         => $this->firebaseSetting('firebase_app_web_project_id', $sharedProject),
                    'storageBucket'     => $webBucket,
                    'databaseURL'       => $databaseUrl,
                    'authDomain'        => $authDomain,
                    'measurementId'     => $this->firebaseSetting('firebase_app_web_measurement_id'),
                ],
                'authDomain'       => $authDomain,
                'databaseURL'      => $databaseUrl,
            ];
        });

        // What each sign-in method on this server tells the app (email: emailAuthEnabled); asked per request because an
        // extension's switch can change, so it stays out of the cached block above.
        foreach (app(\App\Support\Auth\AuthMethodRegistry::class)->available() as $method) {
            $data = array_merge($data, $method->clientConfig());
        }

        // read live, outside the 5-minute cache: a switch the owner flips in the panel must change the app's next screen at once
        $data['emailRegisterVerification'] = \App\Http\Controllers\Api\V1\EmailAuthController::verificationRequired();

        return Common::apiResponse(true, '', $data, 200);
    }

    public function updateConfigs(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_config_name);
        }

        $payload = $request->except(self::CONTROL_KEYS);

        $slots = \App\Admin\Support\PanelSlots::all('config.writable_key');
        $unknown = array_values(array_diff(array_keys($payload), array_column($slots, 'key')));
        if ($unknown) {
            // Checked before the first write so a mixed submit cannot leave the
            // allowed half stored and the caches primed.
            return $this->rejectUnknownKeys($request, $unknown);
        }

        // Same rule, same reason: before the first write, so a submit carrying
        // a good key_a and a free key_b stores neither.
        foreach (array_column(array_filter($slots, fn (array $slot) => ! empty($slot['positive'])), 'key') as $amountKey) {
            if (!array_key_exists($amountKey, $payload)) {
                continue;
            }
            $amount = $payload[$amountKey];
            if (!is_numeric($amount) || (float) $amount <= 0 || (float) $amount != floor((float) $amount)) {
                return $this->rejectInvalidAmount($request, $amountKey, $amount);
            }
        }

        foreach ($payload as $key => $value) {
            if (!is_null($value)) {
                Config::updateOrCreate(['name' => $key], ['value' => $value]);

                Cache::forget($key);
                Cache::forever($key, $value);
            }
        }

        // Invalidate only the config-related caches (not the whole store)
        Cache::forget('all_configs');
        Cache::forget('pusher_config');

        // Re-prime all_configs from DB so the redirected page has fresh data
        \App\Helpers\CacheHelper::cacheConfig();

        admin_success(__('Saved Successfully'));
        return Redirect::back();
    }

    public function updateThirdPartySettings(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-settings');
        }

        $keys = array_values(array_diff(array_keys($request->all()), self::CONTROL_KEYS));
        $updatedKeys = [];

        // The settings-table keys the base reads itself. A feature's own (its login, its video library) are its
        // 'settings.third_party_key' slot; storage_url is derived server-side
        // from getDriverUrl(), never panel-set. firebase_service_account_json is written only by NotificationSettingsController, which
        // validates and encrypts it; firebase_project_name is retired. A submit carrying any of them is refused whole below.
        $settingsKeys = [
            // Firebase APP identity (Crashlytics / Auth / Firestore) - per-platform client config the app reads from /firebase-config.
            // Plain identifiers, not server secrets: a blank submit overwrites with blank.
            'firebase_app_android_api_key', 'firebase_app_android_app_id', 'firebase_app_android_sender_id', 'firebase_app_android_project_id', 'firebase_app_android_bucket',
            'firebase_app_ios_api_key', 'firebase_app_ios_app_id', 'firebase_app_ios_sender_id', 'firebase_app_ios_project_id', 'firebase_app_ios_bucket',
            // Firebase WEB app identity + Realtime Database URI (served by /firebase-config)
            'firebase_database_uri',
            'firebase_app_web_api_key', 'firebase_app_web_app_id', 'firebase_app_web_sender_id', 'firebase_app_web_project_id', 'firebase_app_web_bucket', 'firebase_app_web_measurement_id',
            // the Web Push (VAPID) public key of the panel bell: a public key, read by the panel's own pages, never by /firebase-config
            'firebase_app_web_vapid_key',
            // sign-up by email: whether a new address is confirmed with a code first (the mail server itself is the host's: account-mail:configure)
            'email_register_verification',
            // Pusher (the realtime service): App ID, key and cluster are identifiers, the secret is kept when its box posts blank
            'pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster', 'pusher_encryption_master_key',
        ];
        $secretKeys = ['pusher_secret', 'pusher_encryption_master_key'];
        $configKeys = [];
        foreach (\App\Admin\Support\PanelSlots::all('settings.third_party_key') as $slot) {
            if (($slot['store'] ?? 'settings') === 'configs') {
                $configKeys[] = $slot['key'];
                continue;
            }
            $settingsKeys[] = $slot['key'];
            if (! empty($slot['secret'])) {
                $secretKeys[] = $slot['key'];
            }
        }

        $unknown = array_values(array_diff($keys, $settingsKeys, $configKeys));
        if ($unknown) {
            // Checked before the first write: a submit carrying one stray key is
            // refused whole, so neither the settings table, the configs table nor
            // the caches move. This is also what closes the stray-key
            // leak this method used to only Log::warning('WRONG ROUTE!') about —
            // the selector that posted it was removed, so the key
            // now arrives only from something that is not a live form.
            return $this->rejectUnknownKeys($request, $unknown);
        }

        // the encryption master key must be base64 of 32 bytes: a bad one saved quietly would answer 503 on every encrypted channel later. A blank box keeps the saved key.
        $masterKey = trim((string) $request->input('pusher_encryption_master_key', ''));
        if ($masterKey !== '' && ! \App\Services\RealtimeGate::validMasterKey($masterKey)) {
            return $this->refuseSave($request, __('The encryption master key must be base64 text that decodes to exactly 32 bytes (for example the output of: openssl rand -base64 32). Nothing was saved.'));
        }

        // the cluster is part of the host the server calls (api-<cluster>.pusher.com): only a plain name is saved. A blank box is allowed (it clears the row).
        $cluster = trim((string) $request->input('pusher_cluster', ''));
        if ($cluster !== '' && ! \App\Services\RealtimeGate::validCluster($cluster)) {
            return $this->refuseSave($request, __('The cluster must be a short name of lower-case letters, digits and hyphens, like eu or mt1. Nothing was saved.'));
        }

        foreach ($keys as $key) {
            // Optional fields arrive as null (ConvertEmptyStringsToNull), but
            // configs.value is NOT NULL under MySQL strict mode — a raw null
            // would abort the save mid-loop, leaving the form half-written.
            $value = $request->input($key) ?? '';

            if (in_array($key, $settingsKeys, true)) {
                if (in_array($key, $secretKeys, true) && trim((string) $value) === '') {
                    continue; // keep the existing secret
                }
                // SettingObserver::saved() already forgets this
                // key's cache slot on every Setting save; the manual
                // forget+put here duplicated that, and Cache::put(...,
                // now()->addYear()) is exactly the "plants a year-old value"
                // risk that appears if the observer's
                // coverage and this hand-written copy ever disagree.
                // $settingsKeys is the Firebase-identifier list above plus the features' registered
                // credential keys - never a guarded key - so a plain
                // set() is safe with no withGuardedKeyWrite wrapper needed.
                (new SettingsService())->set($key, (string) $value);
                $updatedKeys[] = $key;
                continue;
            }

            Config::updateOrCreate(
                ['name' => $key],
                ['value' => $value]
            );

            $updatedKeys[] = $key;
            Cache::forget($key);
        }

        Cache::forget('all_configs');

        // Re-cache all_configs immediately from DB so the redirected page has fresh data
        // This is critical for Octane: Common::getConfig() uses Cache::get('all_configs')
        // which does NOT auto-repopulate like rememberForever does.
        \App\Helpers\CacheHelper::cacheConfig();

        if (method_exists(Cache::store('octane'), 'flush')) {
            Cache::store('octane')->flush();
        }

        $redirectUrl = url('admin/settings');

        if ($request->has('current_tab')) {
            $redirectUrl .= '?tab=' . $request->current_tab;
            if ($request->has('inner_tab_type')) {
                $redirectUrl .= '&type=' . $request->inner_tab_type;
            }
        } elseif ($request->has('redirect_to')) {
            return Redirect::to($request->redirect_to);
        }

        return redirect($redirectUrl);
    }
}
