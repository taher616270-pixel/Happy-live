<?php

namespace App\Services\Notifications;

use App\Helpers\Common;
use App\Jobs\SendFirebaseNotificationJob;
use App\Models\OfficialMessage;
use App\Support\FirebaseServiceAccount;
use App\Support\OfficialMessageInbox;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Factory;

/**
 * Extracted from App\Helpers\Common.
 * Moved verbatim.
 * Common::send_firebase_notification/
 * sendOfficialMessage/firebaseCredentials/firebaseProjectId/fcmSendUrl/fireBaseFactory/
 * getPublicGoogleAccessToken are now one-line delegators to this class.
 *
 * Calls back into Common::hasInPack() and Common::whiteLabel()/getSettingValue()
 * rather than duplicating them.
 */
class FirebaseNotificationService
{
    public static function getPublicGoogleAccessToken()
    {
        $credentials = self::firebaseCredentials();

        if (is_string($credentials) && !file_exists($credentials)) {
            return;
        }

        $client = new \Google_Client();
        $client->setAuthConfig($credentials);
        $client->addScope('https://www.googleapis.com/auth/firebase.messaging');
        $client->refreshTokenWithAssertion();
        $token = $client->getAccessToken();

        return $token['access_token'];
    }
    public static function getGoogleAccessToken()
    {
        return \Cache::remember('firebase_google_access_token', 3500, function () {
            $credentials = self::firebaseCredentials();

            if (is_string($credentials) && !file_exists($credentials)) {
                return null;
            }

            $client = new \Google_Client();
            $client->setAuthConfig($credentials);
            $client->addScope('https://www.googleapis.com/auth/firebase.messaging');
            $client->refreshTokenWithAssertion();
            $token = $client->getAccessToken();

            return $token['access_token'];
        });
    }
    /**
     * The keys of the push's `data` the app opens the notifications inbox with (FCM data values are strings, so these are top-level and flat):
     * official_message_id = the row of the inbox, inbox_type = its tab (1 system, 2 official), notification_type = the type the user can switch off,
     * image = the absolute https url of the message's picture (the app shows it when it is open; the system tray shows `notification.image`).
     *
     * @return array<string,string>
     */
    public static function inboxKeys(array $data): array
    {
        $keys = [];
        foreach (['official_message_id', 'inbox_type', 'notification_type', 'image'] as $key) {
            if (isset($data[$key]) && is_scalar($data[$key]) && (string) $data[$key] !== '') {
                $keys[$key] = (string) $data[$key];
            }
        }

        return $keys;
    }

    /**
     * The picture of a push, on both places FCM v1 reads it (`notification.image`, `android.notification.image`). Only an absolute
     * http(s) url goes out: FCM refuses a whole message that carries a relative one. No picture of its own = the app's default one.
     */
    public static function withImage(array $payload, array $data): array
    {
        $image = self::absoluteImageUrl($data['image'] ?? null)
            ?? self::absoluteImageUrl(Common::whiteLabel('notification_default_image', null, getAppLogo()));
        if ($image !== null) {
            $payload['notification']['image'] = $image;
            $payload['android']['notification']['image'] = $image;
        }

        return $payload;
    }

    /**
     * The colour Android gives the small icon of a push the system draws itself (the app closed or in the background): the light look's
     * primary of the six the panel owns, #RRGGBB (FCM takes no alpha here). Read when the push is sent, so a change in the panel reaches the next one.
     */
    public static function notificationColor(): string
    {
        return \App\Support\PanelColors::resolved()['light']['primary'];
    }

    /** The colour of the small icon, on the place FCM v1 reads it (`android.notification.color`); a caller that sends many pushes passes the colour it read once. */
    public static function withColor(array $payload, ?string $color = null): array
    {
        $payload['android']['notification']['color'] = $color ?? self::notificationColor();

        return $payload;
    }

    /**
     * A push that carries `data.tag` replaces (and, by the same tag, can be cleared with) the earlier one of that tag: Android's
     * notification tag, and the thread id iOS groups by. No tag in the data, nothing added.
     */
    public static function withTag(array $payload, array $data): array
    {
        $tag = $data['tag'] ?? null;
        if (! is_string($tag) || $tag === '' || strlen($tag) > 200) {
            return $payload;
        }
        $payload['android']['notification']['tag'] = $tag;
        $payload['apns']['payload']['aps']['thread-id'] = $tag;

        return $payload;
    }

    private static function absoluteImageUrl(mixed $url): ?string
    {
        if (! is_string($url) || preg_match('#^https?://\S+$#i', $url) !== 1) {
            return null;
        }
        // Android cannot decode an SVG notification image and the push is lost with it: no picture beats a lost push
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));

        return str_ends_with($path, '.svg') || str_ends_with($path, '.svgz') ? null : $url;
    }

    public static function send_firebase_notification($tokens, $title, $body, $icon = '', $data = [], $messageType = null, $user = null, $action = '', $type = '', $id = '', $notification_type = 'user_notification', ?string $deliveryRef = null)
    {

        if ($tokens == null) return;
        $api_access_key = self::getGoogleAccessToken();
        $userData = [];

        if (gettype($tokens) == 'string') {
            $tokens = [$tokens];
        }

        $notification = [
            'title'        => $title,
            'body'         => $body,
            //            'sound'        => 'default',
        ];
        if (count($tokens) == 1) {
            $token = $tokens[0];
        } else {
            if ($tokens instanceof \Illuminate\Support\Collection) $tokens = $tokens->toArray();

            SendFirebaseNotificationJob::dispatch(
                tokens: $tokens,
                title: $title,
                body: $body,
                data: $data,
                messageType: $messageType,
                user: $user,
                action: $action,
                type: $type,
                id: $id,
                notification_type: $notification_type,
                deliveryRef: $deliveryRef,
            )->onQueue('notification_heavy');

            return  true;
        }

        if ($user) {
            $userData = [
                'user_id' => $user->id,
                'name' => $user->name,
                'uid' => $user->uid,
                ...\App\Support\UserPayload::extras(null, 'notification_user', $user),
                'image' => \App\Support\Avatar::of($user),
                // Any other user-specific data
            ];
        }

        $payload = [
            'token' => $token,
            'notification'     => $notification,
            //            'priority'         => 'high',
            'data' => [
                'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                'message-type' => json_encode($messageType ?? ''),
                'data' => !empty($data) ? json_encode($data) : "",
            ] + self::inboxKeys($data),
        ];

        if (isset($userData) && is_array($userData)) {
            $payload['data']['user'] = json_encode($userData);
        }

        $payload = self::withImage($payload, $data);
        $payload = self::withColor($payload);
        $payload = self::withTag($payload, $data);

        $headers = [
            'Authorization' => 'Bearer ' . $api_access_key,
            'Content-Type' => 'application/json',
        ];


        $url = self::fcmSendUrl();
        if ($url === null) {
            return null;
        }

        try {
            $response = Http::withHeaders($headers)->post($url, [
                'message' => $payload
            ]);
        } catch (\Throwable $e) {
            \App\Support\FcmResponseLog::record('send_firebase_notification', $token, null, null, 1, $e->getMessage());
            \App\Events\PushDeliveryReported::dispatchFor($deliveryRef, 0, 1);
            throw $e;
        }
        \App\Support\FcmResponseLog::record('send_firebase_notification', $token, $response->status(), $response->body());
        \App\Events\PushDeliveryReported::dispatchFor($deliveryRef, $response->successful() ? 1 : 0, $response->successful() ? 0 : 1);

        $result = json_decode($response);

        return $result;
    }

    public static function sendOfficialMessage($user_id, $content = '', $title = '', $type = 1, $sub_type = null, $titleAr = null, string $image = null, $fromUserId = null, ?string $notificationType = null, ?string $kind = null, array $extra = [])
    {
        $userIds = is_array($user_id) ? $user_id : [$user_id];

        $data = [];

        foreach ($userIds as $id) {
            $data[] = self::officialMessageRow($id, $content, $title, $type, $sub_type, $titleAr, $image, $fromUserId, $notificationType, $kind, $extra);

            //                'id' => $id,
            //            ]);
        }

        // one recipient: the row's id is what the push carries, so the app opens the inbox on this very notification
        if (count($data) === 1) {
            return (int) OfficialMessage::query()->insertGetId($data[0]);
        }

        if (!empty($data)) {
            OfficialMessage::insert($data);

            //                'user_ids' => $userIds,
            //            ]);
        }

        //        logger()->warning('[sendOfficialMessage] No valid user IDs to insert message.');


        // OfficialMessage::query()->create(
        //     [
        //         'title' => $title,
        //         'title_ar' => $titleAr,
        //         'user_id' => $user_id,
        //         'content' => $content,
        //         'sub_type' => @$sub_type,
        //         'type' => $type,
        //         'img' => $image,
        //         'from_user_id' => $fromUserId,
        //     ]
        // );
    }

    /**
     * sendOfficialMessage() for ONE recipient that does not pile a second row up: when the person already has a row of the same event ($kind)
     * from the same sender written at or after $since, that row becomes this notification (new text, picture and data, dated now, unread
     * again); otherwise it is a new row. The step is atomic per recipient, see OfficialMessageInbox::replaceOrStore.
     *
     * @return array{id:int, replaced:bool, was_read:bool}
     */
    public static function replaceOfficialMessage(int $userId, \DateTimeInterface $since, string $kind, $content = '', $title = '', $type = 1, $sub_type = null, $titleAr = null, ?string $image = null, $fromUserId = null, ?string $notificationType = null, array $extra = []): array
    {
        return OfficialMessageInbox::replaceOrStore(
            $userId,
            self::officialMessageRow($userId, $content, $title, $type, $sub_type, $titleAr, $image, $fromUserId, $notificationType, $kind, $extra),
            $since,
        );
    }

    /** the columns of one row of the notifications list */
    private static function officialMessageRow($userId, $content, $title, $type, $subType, $titleAr, ?string $image, $fromUserId, ?string $notificationType, ?string $kind, array $extra): array
    {
        return [
            'title'        => $title,
            'title_ar'     => $titleAr,
            'user_id'      => $userId,
            'content'      => $content,
            'sub_type'     => $subType,
            'type'         => $type,
            'img'          => $image,
            'from_user_id' => $fromUserId,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]
            // NT-1: the notification type the user can switch off; no type = always shown (the column stays out of the row)
            + ($notificationType !== null ? ['notification_type' => $notificationType] : [])
            // the event it was sent for and what it carries: the app routes a row of the bell by them (null on a row written before)
            + ($kind !== null ? ['kind' => $kind] : [])
            + ($extra !== [] ? ['data' => json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)] : []);
    }

    /**
     * White-label single source for the Firebase Admin SDK service-account
     * credentials. Resolves DB FIRST, then the committed file fallback:
     *
     *   1. settings.key = 'firebase_service_account_json' — the admin pastes the
     *      full service-account JSON in the notification settings page; stored
     *      encrypted (legacy plaintext rows still read, see
     *      FirebaseServiceAccount) and returned as a decoded array. Both
     *      Kreait\Firebase\Factory::withServiceAccount() and
     *      Google_Client::setAuthConfig() accept the array form directly.
     *   2. fallback to the on-disk file path (config('firebase.credentials') /
     *      base_path(env('FILE_NAME'))) so a deploy keeps working unchanged
     *      until the admin sets the DB value.
     *
     * Returns either the decoded array (DB) or the file-path string (fallback);
     * both Firebase consumers handle both shapes.
     *
     * @return array|string
     */
    public static function firebaseCredentials()
    {
        $decoded = FirebaseServiceAccount::fromStored(Common::getSettingValue(FirebaseServiceAccount::SETTING_KEY));
        if ($decoded !== null) {
            return $decoded;
        }

        $path = config('firebase.credentials');
        if ($path !== null && $path !== '') {
            return $path;
        }

        return base_path(config('app.fileName'));
    }

    /**
     * The FCM v1 project id, taken from the resolved service account itself so
     * the credential and the project it sends to can never disagree.
     * FIREBASE_PROJECT_NAME is only a fallback for a credential without one.
     *
     * Every server ran with FIREBASE_PROJECT_NAME empty (a container variable
     * set to '' wins over .env), so every send went to projects//messages:send
     * and Firebase rejected it with 400 before any delivery. Null here
     * means "do not send": callers must return rather than call projects//.
     */
    public static function firebaseProjectId(): ?string
    {
        $credentials = self::firebaseCredentials();
        if (is_string($credentials)) {
            $credentials = is_file($credentials) ? json_decode((string) file_get_contents($credentials), true) : null;
        }

        $projectId = is_array($credentials) ? ($credentials['project_id'] ?? null) : null;
        if (!is_string($projectId) || $projectId === '') {
            $projectId = config('app.projectName');
        }

        if (!is_string($projectId) || $projectId === '') {
            Log::error('FCM: no Firebase project id - no service-account credential with a project_id and FIREBASE_PROJECT_NAME is empty. Push notifications are NOT being sent. Set firebase_service_account_json in the admin notification settings.');

            return null;
        }

        return $projectId;
    }

    public static function fcmSendUrl(): ?string
    {
        $projectId = self::firebaseProjectId();

        return $projectId === null ? null : "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
    }

    public static function fireBaseFactory()
    {
        // White-label: per-app RTDB URI from DB setting -> env -> empty. A clone
        // fills firebase_database_uri (or FIREBASE_DATABASE_URI) for its own project.
        $databaseUri = Common::whiteLabel('firebase_database_uri', null, config('firebase.database_uri'));

        return (new Factory)
            ->withServiceAccount(self::firebaseCredentials())
            ->withDatabaseUri($databaseUri);
    }
}
