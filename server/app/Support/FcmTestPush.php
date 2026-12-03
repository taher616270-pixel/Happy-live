<?php

namespace App\Support;

use App\Helpers\Common;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\FirebaseNotificationService;
use App\Support\Identity\UserNumber;
use Illuminate\Support\Facades\Http;

/**
 * The panel's "Send test notification": a REAL push through FCM v1 to the phone of one person (found by his number), or to the phone that
 * was seen last when no number is given. Unlike FcmHealthCheck it delivers, and it says exactly what happened: how many devices it was
 * handed to, that the person has no device token, or the error FCM answered. It never reports success it has not seen.
 */
final class FcmTestPush
{
    /**
     * @return array{ok: bool, outcome: string, devices: int, user_id: ?int, status: ?int, error: ?string}
     *   outcome: sent | no_credential | no_user | no_token | token | failed
     */
    public static function run(?string $number): array
    {
        $result = ['ok' => false, 'outcome' => 'failed', 'devices' => 0, 'user_id' => null, 'status' => null, 'error' => null];

        $number = trim((string) $number);
        $user = $number !== ''
            ? UserNumber::exact(User::query(), $number)->first()
            : User::query()->whereNotNull('notification_id')->where('notification_id', '!=', '')->orderByDesc('last_seen_at')->orderByDesc('id')->first();
        if ($user === null) {
            $result['outcome'] = 'no_user';

            return $result;
        }
        $result['user_id'] = (int) $user->id;

        $device = trim((string) $user->notification_id);
        if ($device === '') {
            $result['outcome'] = 'no_token';

            return $result;
        }

        $credentials = Common::firebaseCredentials();
        $url = Common::fcmSendUrl();
        if (FirebaseServiceAccount::summary($credentials, is_array($credentials) ? 'panel' : 'file') === null || $url === null) {
            $result['outcome'] = 'no_credential';

            return $result;
        }

        try {
            $client = new \Google_Client();
            $client->setAuthConfig($credentials);
            $client->addScope('https://www.googleapis.com/auth/firebase.messaging');
            $token = $client->fetchAccessTokenWithAssertion();
        } catch (\Throwable $e) {
            $result['outcome'] = 'token';
            $result['error'] = $e->getMessage();

            return $result;
        }
        if (empty($token['access_token'])) {
            $result['outcome'] = 'token';
            $result['error'] = (string) ($token['error_description'] ?? $token['error'] ?? 'no access token returned');

            return $result;
        }

        // the test shows in the user's notifications inbox like any notification, and the push carries its id
        $title = (string) __('Test notification');
        $body = (string) __('If you can read this, push notifications reach this device.');
        $inboxId = FirebaseNotificationService::sendOfficialMessage((int) $user->id, $body, $title, 1, null, $title);

        try {
            $response = Http::withToken($token['access_token'])->timeout(15)->post($url, [
                'message' => [
                    'token' => $device,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => ['click_action' => 'FLUTTER_NOTIFICATION_CLICK'] + FirebaseNotificationService::inboxKeys(['official_message_id' => $inboxId, 'inbox_type' => 1]),
                ],
            ]);
        } catch (\Throwable $e) {
            OfficialMessage::query()->whereKey($inboxId)->delete();
            $result['error'] = $e->getMessage();

            return $result;
        }

        $result['status'] = $response->status();
        if ($response->successful()) {
            $result['ok'] = true;
            $result['outcome'] = 'sent';
            $result['devices'] = 1;

            return $result;
        }

        OfficialMessage::query()->whereKey($inboxId)->delete();   // nothing reached the device: no inbox row either
        $result['error'] = trim(($response->json('error.status') ? $response->json('error.status') . ': ' : '') . ($response->json('error.message') ?? mb_substr($response->body(), 0, 300)));

        return $result;
    }
}
