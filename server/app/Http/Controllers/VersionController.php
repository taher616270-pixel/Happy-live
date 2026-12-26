<?php

namespace App\Http\Controllers;

use App\Facades\UserHandling;
use App\Helpers\CacheHelper;
use App\Helpers\Common;
use App\Models\Setting;
use App\Models\User;
use App\Services\AppFeatureService;
use App\Services\RealtimeGate;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VersionController extends Controller
{
    /** GET config/features: the `features` key of app-check, nothing else, no write. */
    public function features(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['features' => \App\Features\AppCheckFeatures::make()->payload(false, null, null)['features']]);
    }

    public function versionAndCache(Request $request)
    {
        $version = $request->version;
        $versionName = $request->version_name;

        $osPrefix = $request->OS == 'Huawei' ? 'huawei' : ($request->OS == 'IOS' ? 'ios' : 'android');

        $versionNames = json_decode(settings()->get($osPrefix . '_version_names') ?? '[]', true);
        if (!is_array($versionNames)) $versionNames = [];

        // Only persist the version-names map when this build is genuinely new
        // (or its name changed). The old code wrote on EVERY request, turning the
        // client open endpoint into a constant settings.json writer and a prime
        // source of the lost-update race. Reads/response data are unchanged.
        if ($versionName !== null && intval($version) > 0) {
            $versionKey = strval(intval($version));
            if (($versionNames[$versionKey] ?? null) !== $versionName) {
                $versionNames[$versionKey] = $versionName;
                settings()->set($osPrefix . '_version_names', json_encode($versionNames));
            }
        }

        $existingCurrent = intval(settings()->get($osPrefix . '_current_version') ?? 0);
        $newCurrent = max($existingCurrent, intval($version));
        if ($newCurrent !== $existingCurrent) {
            settings()->set($osPrefix . '_current_version', $newCurrent);
        }
        if (isset($versionNames[strval($newCurrent)])
            && settings()->get($osPrefix . '_current_version_name') !== $versionNames[strval($newCurrent)]) {
            settings()->set($osPrefix . '_current_version_name', $versionNames[strval($newCurrent)]);
        }

        $currentVersion  = settings()->get($request->OS == 'Huawei' ? 'huawei_current_version' : ($request->OS == 'IOS' ? 'ios_current_version' : 'android_current_version'));

        /*if ($version > $currentVersion){
            return Common::apiResponse(false, __('api_responses.disabled_version'));
        }*/
        [$isAuth, $user] = $this->isAuth();
        $settings = $this->getSettingsArray();
        $appUrl = '';
        if ($user) {
            try {
                if ($request->OS == 'Android' && $user->android_version != $version) {
                    DB::table('users')->where('id', $user->id)->update(['android_version' => intval($version)]);
                } else if ($request->OS == 'IOS' && $user->ios_version != $version) {
                    DB::table('users')->where('id', $user->id)->update(['ios_version' => intval($version)]);
                } else if ($request->OS == 'Huawei' && $user->huawei_version != $version) {
                    DB::table('users')->where('id', $user->id)->update(['huawei_version' => intval($version)]);
                }
            } catch (\Exception $e) {
            }
            try {
                \App\Support\UserActivityDays::record((int) $user->id, $request->OS, $version);
            } catch (\Throwable $e) {
                report($e);   // a failed activity row must never fail the app-open check
            }
        }

        $links = [
            'Android' => $settings['android_link'] ?? null,
            'IOS'     => $settings['ios_link'] ?? null,
            'Huawei'  => $settings['huawei_link'] ?? null,
        ];

        $appUrl = $links[$request->OS] ?? null;

        $isBan          = $this->haveBan($user);
        $isIntroUpdated = $this->isUpdated('intro_updated_at', @$request->intro_time);
        $isExtraUpdated = $this->isUpdated('extra_updated_at', @$request->extra_time);

        // The colours have one version (colors_updated_at) and three flags that compare it with the stamp the phone keeps for each. The shipped app
        // sends the one stamp it stored with the colours answer under all three names; the first builds sent only color_time, and read it as "the
        // colours changed". color_time used to be compared with a second number that every save of the app's settings page moved, a colour in the
        // save or not, so a changed support number sent every phone for the colours again. ground_updated_at, which the background flag read, is
        // retired too: nothing writes it any more, so reading it answered false for every phone, whatever the panel saved.
        $isColorTimeUpdated = $this->isUpdated('colors_updated_at', @$request->color_time);
        $ground = $this->isUpdated('colors_updated_at', @$request->ground_time);
        $colorsUpdate = $this->isUpdated('colors_updated_at', @$request->colors_updated_time);

        $featureParts = \App\Support\VersionPayload::all(['request' => $request, 'signed_in' => $isAuth]);



        $data = [
            'is_auth'         => $isAuth && !$isBan,
            // Show the update prompt ONLY when the user is below the admin-set
            // minimum version. Previously this keyed off `current_version`, which
            // auto-bumps (line ~36) to the highest build ANY user/tester reports —
            // so a single newer build made everyone on the live store version see a
            // spurious "update" prompt even while on the latest published release.
            'is_last_version' => (int)$version >= (int) settings()->get($osPrefix . '_min_version'),
            'is_force'        => $this->isForce($version, $request->OS, $settings),
            'cache_update' => [
                'intro' => $isIntroUpdated,
                'extras' => $isExtraUpdated,
                'colors' =>  $colorsUpdate,
                'background' => $ground,
                'color_time'  => $isColorTimeUpdated,
                // the app icons the admin uploaded changed since the phone fetched them (icons_time = the icons_version it holds)
                'icons' => $this->isUpdated(\App\Support\AppIcons::VERSION_KEY, @$request->icons_time),
                // the flags of the features' own catalogues: their 'app_check_cache' parts
                ...\App\Support\UserPayload::extras(null, 'app_check_cache', null, ['request' => $request, 'signed_in' => $isAuth]),
                //the asset lists of the answer
            ],
            // the flags of the features are the features' own VersionPayload parts, added below
            'app_url' => @$appUrl,
            // the ways to reach customer service (Settings > Brand > Contact information), the same three the ban answer carries in ban.support
            'support' => \App\Support\ContactInfo::all(),
            'is_dark_mode_enabled' => (bool) ($settings['is_dark_mode_enabled'] ?? false),
            // developer switch (Settings > App Updates): the release app prints its [JOIN_TT] room-join timing log while true; off by default
            'join_timeline' => (string) ($settings['join_timeline'] ?? '0') === '1',
            'is_body_theme_enabled' => (bool) ($settings['is_body_theme_enabled'] ?? false),
            'background_body_theme' => [
                'type' => $settings['background_body_theme'] ?? 'color',
                // no colour of its own: the app paints a body theme only from an image or from a gradient of two stops or more, and
                // answers a missing stop with its own palette's gradient (a fixed white here was a colour written into the server)
                'gradient_one' => $settings['background_body_theme_color_one'] ?? '',
                'gradient_two' => $settings['background_body_theme_color_two'] ?? '',
                'gradient_three' => $settings['background_body_theme_color_three'] ?? '',
                'image' => $settings['background_body_theme_image'] ?? '',
            ],
        ];

        // What the features that are on this server add to the check (an old server, or one without the feature, sends none of it): each one registers its own VersionPayload parts.
        $data += $featureParts;
        foreach (\App\Support\VersionPayload::nested(['request' => $request, 'signed_in' => $isAuth]) as $parent => $children) {
            $data[$parent] = array_merge((array) ($data[$parent] ?? []), $children);
        }

        // The login screen's background video (public, additive keys; null = the app keeps its own background)
        $data += \App\Support\LoginBackgroundVideo::payload();

        // the app's loading icon (additive key `branding.loader`; type default = the app draws its own)
        $data = array_merge($data, [
            'branding' => array_merge((array) ($data['branding'] ?? []), \App\Support\BrandLoader::payload()['branding']),
        ]);

        // the same icon as one flat key for the app's loading indicator ('' = its own spinner)
        $data['loading_animation_url'] = \App\Support\BrandLoader::animationUrl();

        // N4 (App Go): additive only, the keys above are frozen (AppCheckShapeTest)
        $data += \App\Features\AppCheckFeatures::make()->payload($data['is_auth'], $version, $request->input('manifest_etag'));

        // a forced update: the dialog's title and text (app_update_required) in the request's language; absent when no update is forced
        if ($data['is_force']) {
            $data['update_notice'] = \App\Services\Notifications\Notifier::renderSafely('app_update_required', app()->getLocale());
        }

        //update current version for user

        return response()->json($data);
    }

    private function isAuth(): array
    {

        $user = Auth::guard('sanctum')->user();
        return [$user != null, $user];
    }

    private function haveBan($user): bool
    {
        if (! $user instanceof \App\Models\User) return false;

        return UserHandling::haveBan($user, \request());
    }

    /**
     * isUpdated() for a catalog the app keeps locally and renders by id: an
     * absent client time means the app holds no copy (the time is stamped only
     * after a successful download), so a signed-in caller must fetch one. A
     * signed-out caller cannot (the catalog endpoints are behind auth:sanctum).
     */
    public function isMissingOrUpdated(string $key, $time, bool $signedIn): bool
    {
        if ($time === null || $time === '' || (int) $time === 0) {
            return $signedIn;
        }

        return $this->isUpdated($key, $time);
    }

    /**
     * @param $key
     * @param $time
     * @return bool
     */
    public function isUpdated($key, $time): bool
    {
        // Absent client time (fresh install, an old build that never sent this
        // key, or a brand-new section the client doesn't yet persist) means "I
        // don't know my time" — NOT "force a refetch". Returning true here was
        // the bug: it pushed the whole fleet to refetch the asset lists on
        // every cold start. The safe default is false: only refetch when the
        // client gives a time AND the server's published value is strictly newer.
        if ($time === null || $time === '' || (int) $time === 0) {
            return false;
        }

        $time = (int) $time;
        if ($time > 9999999999) {
            // Convert milliseconds to seconds
            $time = (int) ($time / 1000);
        }

        $serverUpdatedAt = settings()->get($key);
        if ($serverUpdatedAt === null) {
            // Server never published a timestamp for this section -> nothing new.
            return false;
        }

        return (int) $serverUpdatedAt > $time;
    }

    /** @param array<string, mixed> $settings the stored settings of the panel (getSettingsArray), where the Store URLs are kept */
    private function isForce($version, $OS, array $settings)
    {
        $isForce     = false;
        $minKey      =
            $OS == 'Huawei' ? 'huawei_min_version' : ($OS == 'IOS' ? 'ios_min_version' : 'android_min_version');
        $requiredKey =
            $OS == 'Huawei' ? 'huawei_update_required' : ($OS == 'IOS' ? 'ios_update_required' : 'android_update_required');
        $linkKey     =
            $OS == 'Huawei' ? 'huawei_link' : ($OS == 'IOS' ? 'ios_link' : 'android_link');

        // Blocking depends only on the "forced update" switch: off = nobody is blocked whatever the minimum is;
        // on = every version below the minimum is forced. This keeps an unpublished version from blocking all users.
        // A forced update with no Store URL locks the user inside a dialog whose one button opens that URL: the panel refuses to turn the switch on without one,
        // and a switch saved on before that rule (or a URL emptied after) is not obeyed here either.
        if (settings()->get($requiredKey) == 1 && trim((string) ($settings[$linkKey] ?? '')) !== '' && $version < settings()->get($minKey)) $isForce = true;

        return $isForce;
    }

    /**
     * @return mixed
     */
    public function getSettingsArray()
    {
        $settings = Cache::get('all_settings');
        if (!$settings) {
            $settings = CacheHelper::cacheSettings();
        }

        if (!$settings) {
            return [];
        }

        return $settings->whereIn('key', [...['background_body_theme','background_body_theme_image','background_body_theme_color_three','background_body_theme_color_two','background_body_theme_color_one','is_dark_mode_enabled','is_body_theme_enabled','default_screen','huawei_link','ios_link','android_link','join_timeline'], ...\App\Support\FeatureRegistrations::appSettings()])->pluck('value', 'key')->toArray();
    }



    public function settings()
    {
        $data = RealtimeGate::publicConfig() + [
            // which outside services are set up on this server (the keys of App\Support\ExternalServices), so a screen that leans on one can say so instead of failing
            'services' => \App\Support\ExternalServices::publicMap(),
            // White-label per-app values the client applies at runtime. Unlike
            // privacy/support below, storage_url is NOT admin-set: it is the
            // SAME .env-derived base every server-side image URL is built from
            // (getDriverUrl(), see StorageHelper) — always populated, never ''
            // by default, so a fresh deploy needs no panel step for images.
            'storage_url' => self::resolveStoragePublicUrl(),
            'privacy_policy_url' => Common::getConf('privacy_policy_url') ?: '',
            'support_whatsapp' => \App\Support\ContactInfo::whatsapp() ?? '',
            // In-app content screens (About Us + Privacy Policy), bilingual and
            // admin-editable from the Brand settings panel (Settings table). The
            // SINGLE panel-managed source for both screens — a clone ships blank
            // and shows nothing until its admin fills them. No brand/client name
            // is ever hardcoded in the app.
            // the same texts in the READER's language (with the fallback: his language, the default language, English, Arabic): what the app should read;
            // the `_ar` / `_en` pairs below are the old keys, kept (with the same texts) until the app has moved to these
            'about_us' => \App\Support\LegalDocuments::textFor('about_us'),
            'app_title' => (string) \App\Services\SettingsService::brandName(app()->getLocale()),
            'privacy_policy' => \App\Support\LegalDocuments::textFor('privacy_policy'),
            'terms_of_service' => \App\Support\LegalDocuments::textFor('terms_of_service'),
            'about_us_ar' => \App\Support\LegalDocuments::textFor('about_us', 'ar'),
            'about_us_en' => \App\Support\LegalDocuments::textFor('about_us', 'en'),
            // Panel-managed app display name (Brand settings -> Application
            // Titles). The client prefers this over its native label so the
            // admin's brand name wins everywhere in-app without a rebuild.
            'app_title_ar' => Common::getSettingValue('app_title_ar') ?: '',
            'app_title_en' => Common::getSettingValue('app_title_en') ?: '',
            // the base ships a general text for both (LegalDocuments); {app_name} in it is the panel's app title
            'privacy_policy_ar' => \App\Support\LegalDocuments::textFor('privacy_policy', 'ar'),
            'privacy_policy_en' => \App\Support\LegalDocuments::textFor('privacy_policy', 'en'),
            'terms_of_service_ar' => \App\Support\LegalDocuments::textFor('terms_of_service', 'ar'),
            'terms_of_service_en' => \App\Support\LegalDocuments::textFor('terms_of_service', 'en'),
            // developer switch (panel: For Developers > App Kit Library): the app shows its kit library row in the Me page while true
            'app_kit_library' => \App\Admin\Controllers\AppKitLibraryController::enabled(),
            // The Agora voice layer's public project id (empty = the layer is
            // off and rooms keep the UTD engine). The App Certificate is a
            // server secret and is never sent.
            'agora_app_id' => (string) config('agora.app_id', ''),
            // {language code: version of that language's app texts}: the app fetches /api/i18n/delta/{code}?since=<its version> when one differs
            'i18n_versions' => (object) \App\Support\I18n\AppBundle::versions(),
            // the icons the admin uploaded in place of the app's own {key: link} (the others are the pictures bundled in the app) and their version
            'app_icons' => (object) \App\Support\AppIcons::urls(),
            'icons_version' => \App\Support\AppIcons::version(),
        ] + \App\Support\UserPayload::extras(null, 'app_settings', null);
        return Common::apiResponse(true, '', $data);
    }

    /**
     * Public base URL media is served from. Delegates to getDriverUrl() (the
     * .env-derived default filesystem disk URL) — the ONE source every
     * absolute image URL in this codebase is built from. There is no
     * panel-editable override any more: a mismatch between this value and
     * where files are actually served from broke every image for a live
     * client (see README "Storage & Media").
     */
    private static function resolveStoragePublicUrl(): string
    {
        $base = getDriverUrl();
        if (is_string($base) && $base !== '') {
            return rtrim($base, '/') . '/';
        }

        return '';
    }
}
