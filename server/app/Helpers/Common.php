<?php

namespace App\Helpers;

use App\Models\User;
use App\Traits\HelperTraits\AdminTrait;
use Illuminate\Database\Eloquent\Collection;

class Common
{

    use AdminTrait;

    public static function apiResponse(bool $success, $message, $data = null, $statusCode = null, $paginates = null, $paginationKey = null)
    {
        return \App\Services\Http\ApiResponseService::apiResponse($success, $message, $data, $statusCode, $paginates, $paginationKey);
    }

    /**
     * The `configs` table read cluster (all_configs cache) — moved to
     * AppConfigService. Kept as a
     * delegate: 28 call sites across app/Admin, app/Http, and Blade views.
     */
    public static function getConf($key)
    {
        return \App\Services\AppConfigService::getConf($key);
    }

    /**
     * The cache slot a key's value is memoised in — moved to SettingsService.
     * The protected and spoof-sensitive
     * key sets live in SensitiveKeyGuard; features declare theirs there.
     */
    public static function settingCacheKey(string $key): string
    {
        return \App\Services\SettingsService::settingCacheKey($key);
    }

    /**
     * Drop BOTH cache slots a setting can live in — moved to SettingsService.
     */
    public static function forgetSettingCaches(string $key): void
    {
        \App\Services\SettingsService::forgetSettingCaches($key);
    }

    public static function getSettingValue($key)
    {
        return \App\Services\SettingsService::getSettingValue($key);
    }

    /**
     * White-label resolver — moved to SettingsService.
     *
     * @param string $settingKey settings.key checked first
     * @param string|null $configFallback dot config key (e.g. 'app.senderId')
     * @param string|null $default neutral default when both are empty
     */
    public static function whiteLabel(string $settingKey, ?string $configFallback = null, $default = '')
    {
        return \App\Services\SettingsService::whiteLabel($settingKey, $configFallback, $default);
    }

    /**
     * The flag itself moved to SensitiveKeyGuard  — App\Classes\AppSetting and
     * App\Models\Setting now read it from there directly (it is a public
     * property, not a method, so it cannot be delegated the same way).
     */
    public static function withGuardedKeyWrite(callable $cb)
    {
        return \App\Services\Settings\SensitiveKeyGuard::withGuardedKeyWrite($cb);
    }

    /**
     * Emergency kill-switches a feature declared through SensitiveKeyGuard::protect().
     *
     * Reads BOTH stores because the writers are split: some toggles write the settings DB table
     * while the others write storage/app/settings.json. Engaged if EITHER
     * store says '1'.
     *
     * FAIL-CLOSED: a key missing from both stores reads as ENGAGED. A store
     * that loses these keys must not turn every switch into a no-op (fail-open): for switches that gate a flow
     * the unknown state must stop the flow, never open it. Keys are seeded, so this default only trips if the stores are lost.
     */
    public static function stopSwitch(string $key): bool
    {
        return \App\Services\Settings\SensitiveKeyGuard::stopSwitch($key);
    }

    /**
     * The disk that media MUST be written to and read from so that a stored
     * file is actually reachable by its public URL (getImagePath()).
     *
     * The rule is "use whatever disk is web-served", resolved from config only.
     * The default 'local' disk is the PRIVATE storage/app root and has no `url`,
     * so anything written there 404s; we fall back to 'public'
     * (storage/app/public, served at /storage). A deployment that points the
     * default at a disk which DOES declare a url keeps that disk.
     */
    public static function webDisk(): string
    {
        return \App\Services\Media\MediaFileService::webDisk();
    }

    public static function upload($folder, $file, $disk = null, array $allowedMimes = [], int $maxSizeMB = 10)
    {
        return \App\Services\Media\MediaFileService::upload($folder, $file, $disk, $allowedMimes, $maxSizeMB);
    }

    /**
     * Moved to AppConfigService. Kept
     * as a delegate: ~79 call sites.
     */
    public static function getConfig($name = null)
    {
        return \App\Services\AppConfigService::getConfig($name);
    }

    public static function send_firebase_notification($tokens, $title, $body, $icon = '', $data = [], $messageType = null, $user = null, $action = '', $type = '', $id = '', $notification_type = 'user_notification')
    {
        // the selected push provider sends (Firebase unless the panel chose another): the 80 callers keep this name and signature
        if ($tokens == null) {
            return null;
        }
        $tokens = $tokens instanceof \Illuminate\Support\Collection ? $tokens->all() : (array) $tokens;

        return app(\App\Services\Notifications\PushProviders::class)->send(array_values($tokens), (string) $title, (string) $body, (array) $data, [
            'icon' => $icon, 'messageType' => $messageType, 'user' => $user, 'action' => $action, 'type' => $type, 'id' => $id, 'notification_type' => $notification_type,
        ]);
    }

    public static function sendOfficialMessage($user_id, $content = '', $title = '', $type = 1, $sub_type = null, $titleAr = null, string $image = null, $fromUserId = null, ?string $notificationType = null)
    {
        return \App\Services\Notifications\FirebaseNotificationService::sendOfficialMessage($user_id, $content, $title, $type, $sub_type, $titleAr, $image, $fromUserId, $notificationType);
    }

    public static function firebaseCredentials()
    {
        return \App\Services\Notifications\FirebaseNotificationService::firebaseCredentials();
    }

    public static function fcmSendUrl(): ?string
    {
        return \App\Services\Notifications\FirebaseNotificationService::fcmSendUrl();
    }

    /**
     * getSettingValue() with an explicit cache bypass in front of it — moved
     * to SettingsService.
     */
    public static function getSettingsValue($key, $forceRefresh = true)
    {
        return \App\Services\SettingsService::getSettingsValue($key, $forceRefresh);
    }

    /**
     * The area ids in scope for the signed-in admin ([] = unrestricted, [0] = nothing): what AdminRecordScope::scopedIds() answers.
     * Identity comes from the authenticated admin, never from a client-supplied session value or parameter.
     */
    public static function areaIds(): array
    {
        return app(\App\Contracts\AdminRecordScope::class)->scopedIds();
    }

    /** A thin call to the AdminRecordScope contract; no scope logic of its own. */
    public static function areaIdsFor($adminId): array
    {
        return app(\App\Contracts\AdminRecordScope::class)->scopedIdsFor($adminId);
    }

    public static function filteredAreaIds(): array
    {
        return app(\App\Contracts\AdminRecordScope::class)->filteredScopedIds();
    }

    /** A thin call to the AdminRecordScope contract; no scope logic of its own. */
    public static function isAreaInAdminScope($areaId): bool
    {
        return app(\App\Contracts\AdminRecordScope::class)->isIdInScope($areaId);
    }

    /**
     * Validate an uploaded image/GIF file before processing.
     *
     * Every decision here is taken on the file's CONTENT. The client filename
     * is not read at all: this used to gate on getClientOriginalExtension(),
     * which is how an animated GIF renamed .png walked through - the extension
     * said "png", so the callers' animated-avatar paywall never
     * fired and the file still landed on disk as a real .gif.
     *
     * Deliberately NOT an extension<->mime equality check. image_picker on
     * Android re-encodes what it hands us - ImageResizer picks PNG or JPEG from
     * bitmap.hasAlpha() - while keeping the ORIGINAL name, so an opaque
     * photo.png comes back as JPEG bytes still called .png. Space covers are
     * picked with imageQuality: 85, i.e. always through that re-encode, so an
     * equality rule would reject a large share of legitimate Android uploads.
     * The extension needs no authority anyway: MediaFileService::upload and
     * MediaFileService::uploadProfileUser both name the stored file from this same mime.
     *
     * `mime` and `extension` in the result are the verified values - callers
     * making a policy decision (paywalls, per-format limits) must read those,
     * never the upload's name.
     *
     * @param mixed  $file    UploadedFile
     * @param string $context the label the caller gives what it uploads (general when none)
     * @return array ['valid' => bool, 'error' => string|null, 'mime' => string|null, 'extension' => string|null]
     */
    public static function validateMedia($file, string $context = 'general'): array
    {
        return \App\Services\Media\MediaFileService::validateMedia($file, $context);
    }

}
