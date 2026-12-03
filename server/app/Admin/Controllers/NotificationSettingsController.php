<?php

namespace App\Admin\Controllers;

use App\Helpers\Common;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use App\Support\FcmTestPush;
use App\Support\FirebaseServiceAccount;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\Cache;

/**
 * Aggregated notification settings screen: the push
 * notification keys of a white-label client, configured from the panel -
 * never from code or env:
 *
 *  - firebase_service_account_json: THE source of truth for FCM. Validated
 *      on save, stored encrypted, never shown back - only its project_id and
 *      client_email. The FCM project id is always derived from it
 *      (\App\Services\Notifications\FirebaseNotificationService::firebaseProjectId()).
 *  - firebase_project_name: retired. It was never read by the send path and
 *      held misleading values (a brand name). Shown read-only as the
 *      derived project; its DB row is left untouched.
 *  - firebase_database_uri: \App\Services\Notifications\FirebaseNotificationService::fireBaseFactory().
 *  - notification_default_image: default push image, falls back to app logo.
 *
 * Writes go through the Setting model so SettingObserver flushes the
 * white-label caches + the /firebase-config blob exactly like the existing
 * save paths do.
 */
class NotificationSettingsController extends MainController
{
    public $permission_name = 'notification-setting';

    private const PLAIN_KEYS = [
        'firebase_database_uri',
        'notification_default_image',
    ];

    /**
     * What the push-notification card of Settings > Third Party draws (it has no page of its own any more).
     *
     * @return array{values: array<string,string>, credential: ?array}
     */
    public static function cardData(): array
    {
        $values = [];
        foreach (self::PLAIN_KEYS as $key) {
            $values[$key] = (string) (Common::getSettingValue($key) ?? '');
        }

        $credentials = Common::firebaseCredentials();

        return [
            'values' => $values,
            'credential' => FirebaseServiceAccount::summary($credentials, is_array($credentials) ? 'panel' : 'file'),
        ];
    }

    /** the "Notification provider" tab: which push company the app sends through (Firebase unless an installed add-on offers another) */
    public function saveProvider()
    {
        $this->authorizeEdit();

        $providers = app(PushProviders::class);
        $key = trim((string) request('push_provider'));
        if ($providers->find($key) === null) {
            admin_error(__('Unknown notification provider'));

            return redirect()->back();
        }

        $this->storeProvider($key);
        admin_success(__('Success'), __('Settings updated successfully!'));

        return redirect()->back();
    }

    public function save()
    {
        $this->authorizeEdit();

        // the Notification Settings card posts the provider with Firebase's fields: an unknown one refuses the whole save
        $providerKey = request()->has('push_provider') ? trim((string) request('push_provider')) : null;
        if ($providerKey !== null && app(PushProviders::class)->find($providerKey) === null) {
            admin_error(__('Unknown notification provider'));

            return redirect()->back();
        }

        $pasted = trim((string) (request(FirebaseServiceAccount::SETTING_KEY) ?? ''));
        $account = null;
        if ($pasted !== '') {
            // Validated before any write: a bad paste changes nothing at all.
            $account = FirebaseServiceAccount::validate($pasted);
            if (is_string($account)) {
                admin_error(__('Service account rejected'), e($account));

                return redirect()->back();
            }
        }

        if ($providerKey !== null) {
            $this->storeProvider($providerKey);
        }
        foreach (self::PLAIN_KEYS as $key) {
            if (request()->exists($key)) {   // Firebase's fields are on the card only while Firebase is the provider
                (new SettingsService())->set($key, (string) (request($key) ?? ''));
            }
        }

        if ($account !== null) {
            // The key is in SensitiveKeyGuard::protectedKeys(): this is its only
            // writer, still gated by withGuardedKeyWrite (only the inner
            // Setting::updateOrCreate() moved to SettingsService::set()).
            \App\Helpers\Common::withGuardedKeyWrite(fn () => (new SettingsService())->set(
                FirebaseServiceAccount::SETTING_KEY,
                FirebaseServiceAccount::encryptForStorage($account)
            ));
            // The cached OAuth token belongs to the previous service account.
            Cache::forget('firebase_google_access_token');
        }

        admin_success(__('Success'), __('Settings updated successfully!'));

        return redirect()->back();
    }

    /** a REAL push to one person's phone (by his number), or to the phone seen last; the message says what really happened */
    public function test()
    {
        $this->authorizeEdit();

        $number = request()->validate(['target' => ['nullable', 'string', 'max:40']])['target'] ?? null;
        $result = FcmTestPush::run($number);
        $who = $result['user_id'] !== null ? '#' . $result['user_id'] : '';

        match ($result['outcome']) {
            'sent' => admin_success(__('Test notification sent'), e(__('Handed to Firebase for :count device of user :who. Delivery is up to the phone.', ['count' => $result['devices'], 'who' => $who]))),
            'no_user' => admin_error(__('Test notification failed'), e($number ? __('No user has this number.') : __('No user has a registered device yet.'))),
            'no_token' => admin_error(__('Test notification failed'), e(__('User :who has no device token: he never allowed notifications, or he signed out.', ['who' => $who]))),
            'no_credential' => admin_error(__('Test notification failed'), e(__('No Firebase service account: nothing saved in the notification settings and no credentials file.'))),
            default => admin_error(
                __('Test notification failed'),
                // laravel-admin renders alert messages unescaped.
                e(sprintf('%s%s', $result['status'] !== null ? 'HTTP ' . $result['status'] . ': ' : '', (string) $result['error']))
            ),
        };

        return redirect()->back();
    }

    /** the one writer of the provider choice (a key that is a registered provider's) */
    private function storeProvider(string $key): void
    {
        (new SettingsService())->set(PushProviders::SETTING, $key);
    }

    private function authorizeEdit(): void
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }
    }
}
