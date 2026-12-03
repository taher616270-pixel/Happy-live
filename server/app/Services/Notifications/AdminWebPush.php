<?php

namespace App\Services\Notifications;

use App\Services\SettingsService;

/**
 * The panel bell's browser side of Firebase Web Push: which Firebase WEB app the browser registers with, read from the Firebase tab of the
 * third-party settings (the env file's FIREBASE_* values answer for an install that has not saved the tab yet).
 */
final class AdminWebPush
{
    /** the keys the browser cannot register without: a missing one turns the permission button off and nothing else */
    private const REQUIRED = ['apiKey', 'projectId', 'messagingSenderId', 'appId', 'vapidKey'];

    /** @return array{apiKey:string, authDomain:string, projectId:string, storageBucket:string, messagingSenderId:string, appId:string, vapidKey:string} */
    public static function browserConfig(): array
    {
        $setting = static fn (string $key): string => trim((string) (SettingsService::getSettingValue($key) ?? ''));
        // one Firebase project backs all platforms: the web sender and project reuse the Android ones when left blank (as /firebase-config does)
        $first = static fn (string ...$values): string => collect($values)->first(fn ($v) => $v !== '') ?? '';

        return [
            'apiKey' => $first($setting('firebase_app_web_api_key'), $setting('firebase_web_api_key'), (string) config('firebase.apiKey')),
            'authDomain' => $first($setting('firebase_auth_domain'), (string) config('firebase.authDomain')),
            'projectId' => $first($setting('firebase_app_web_project_id'), $setting('firebase_app_android_project_id'), (string) config('firebase.projectId')),
            'storageBucket' => $first($setting('firebase_app_web_bucket'), $setting('firebase_app_android_bucket'), (string) config('firebase.storageBucket')),
            'messagingSenderId' => $first($setting('firebase_app_web_sender_id'), $setting('firebase_app_android_sender_id'), (string) config('firebase.messagingSenderId')),
            'appId' => $first($setting('firebase_app_web_app_id'), (string) config('firebase.appId')),
            'vapidKey' => $first($setting('firebase_app_web_vapid_key'), (string) config('firebase.vapid_key')),
        ];
    }

    /** every key the browser needs is filled */
    public static function configured(): bool
    {
        $config = self::browserConfig();
        foreach (self::REQUIRED as $key) {
            if ($config[$key] === '') {
                return false;
            }
        }

        return true;
    }
}
