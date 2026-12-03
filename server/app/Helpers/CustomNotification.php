<?php

namespace App\Helpers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Cache;
use App\Services\UserCounterServices;
use App\Support\LocalizedText;

class CustomNotification
{
    /**
     * Panel-authored app title for a user's language. Reads app_title_{code}
     * and walks the shared fallback chain, so adding app_title_tr in the panel
     * is picked up with no code change (previously it was ar-or-else-en).
     */
    public static function appName($lang)
    {
        // getSettingValue() reads the cache and falls back to the settings table: a bare Cache::get() answered null
        // on a cold cache (a fresh worker, a flush), and the callers then printed config('app.name_*') - the
        // framework's own "Laravel" / "لارافيل" - on a customer's push.
        return LocalizedText::fromReader(
            fn (string $code) => self::brandOrNull(\App\Services\SettingsService::getSettingValue("app_title_{$code}")),
            $lang ?: app()->getLocale()
        ) ?? self::brandOrNull(Cache::get('app_title'));
    }

    /**
     * The name to print on anything a customer or their users can see, for a language: the panel's title, else the name this deploy
     * set in its env (APP_NAME_EN / APP_NAME / APP_NAME_AR), else an empty string. NEVER the framework's own "Laravel" (what
     * config('app.name') answers when nothing is set): callers that used to write `appName($l) ?? config('app.name')` printed it.
     */
    public static function appNameOrBrand(?string $lang = null): string
    {
        $lang = $lang ?: app()->getLocale();
        $fromEnv = config('app.name_' . $lang . '_from_env');   // name_en_from_env / name_ar_from_env; no key for another language

        return self::appName($lang)
            ?? self::brandOrNull($fromEnv)
            ?? self::brandOrNull(config('app.name_en_from_env'))
            ?? self::brandOrNull(config('app.name_from_env'))
            ?? '';
    }

    /** The framework's default app name is never a customer's brand: it counts as "not set". */
    private static function brandOrNull($value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        if ($value === '') {
            return null;
        }

        // the defaults config/app.php ships (APP_NAME_EN / APP_NAME_AR unset); a name the deploy set itself is a brand
        $frameworkDefaults = ['Laravel'];
        if (! config('app.name_ar_from_env')) {
            $frameworkDefaults[] = (string) config('app.name_ar');
        }

        return in_array($value, $frameworkDefaults, true) ? null : $value;
    }

    /**
     * @param mixed $recipient
     * @param string $body already rendered in the recipient's language
     * @param User $userSender
     * @param $tokens_notification
     * @return void
     */
    public function sendNotificationWithImage(mixed $recipient, string $body, User $userSender, string $title, string $messageType, $data): void
    {
        $firebaseBody = $body;
        $data['image'] = getDriverUrl() . '/' . \App\Support\Avatar::of($userSender);
        $icon = \App\Support\Avatar::of($userSender);
        $tokens_notification = $recipient?->notification_id;

        if (!$userSender->is_logout)
            Common::send_firebase_notification($tokens_notification, self::appNameOrBrand($recipient?->lan), $firebaseBody, $icon, $data, messageType: $messageType);
        Common::sendOfficialMessage($recipient?->id, title: $body, content: $title, titleAr: $body, fromUserId: $userSender->id);
    }

    /** tells the user's app that an official message arrived (the unread counter of the official-messages tab) */
    public function officialMessagesCounter(User $user): void
    {
        (new UserCounterServices)->eventUser($user, 'official-messages');
    }

    /**
     * One rendering per enabled language. 'en' and 'ar' are always included
     * because Common::sendOfficialMessage() stores those two columns; the rest
     * come from the panel, so a new language gets its push text automatically.
     */
    function multiLang(string $key, array $replace = []): array
    {
        $locales = array_unique(array_merge(\App\Models\Language::enabledCodes(), ['en', 'ar']));
        $translations = [];

        foreach ($locales as $locale) {
            $translations[$locale] = Lang::get($key, $replace, $locale);
        }

        return $translations;
    }

    public function sendTranslated($user, $title, $body, $replace)
    {
        $currentLang = app()->getLocale();
        $notificationToken = $user->notification_id;

        $translatedTitle = $this->multiLang($title);
        $translatedBody = $this->multiLang($body, $replace);

        // $currentLang can now be any enabled language; multiLang() covers all
        // of them, but the ?? keeps this safe if a locale is set outside the
        // middleware (queued jobs, console commands).
        $title = $translatedTitle[$currentLang] ?? $translatedTitle['en'];
        $bodyText = $translatedBody[$currentLang] ?? $translatedBody['en'];

        Common::sendOfficialMessage($user->id, content: $bodyText, title: $translatedTitle['en'], titleAr: $translatedTitle['ar']);
        (new UserCounterServices)->eventUser($user, 'official-messages');

        if (!$user->is_logout) {
            if ($notificationToken !== null && $notificationToken !== '') {
                \App\Jobs\SendPushToTokenJob::dispatch((string) $notificationToken, (string) $title, (string) $bodyText);
            }
        }
    }

}
