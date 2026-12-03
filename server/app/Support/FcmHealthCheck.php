<?php

namespace App\Support;

use App\Helpers\Common;
use Illuminate\Support\Facades\Http;

/**
 * Proves the live push path end to end without delivering anything: resolve
 * the credential, mint an OAuth token with it, and ask FCM v1 to validate
 * (validate_only) a message to a topic nobody subscribes to.
 *
 * A topic target, not a fake device token: FCM answers a fake token with 400
 * INVALID_ARGUMENT even when the credential and project are healthy, so 400
 * could not tell "working" from "broken". A validated topic message returns 200
 * only when auth, project and payload are all accepted.
 *
 * Shared by the admin panel's "Test notification" button and appgo:fcm-check
 * (run after every deploy).
 */
final class FcmHealthCheck
{
    public const TOPIC = 'fcm_healthcheck';

    /**
     * @return array{ok: bool, stage: string, status: ?int, project_id: ?string, client_email: ?string, error: ?string}
     */
    public static function run(): array
    {
        $credentials = Common::firebaseCredentials();
        $summary = FirebaseServiceAccount::summary($credentials, is_array($credentials) ? 'panel' : 'file');
        $result = [
            'ok' => false,
            'stage' => 'credential',
            'status' => null,
            'project_id' => $summary['project_id'] ?? null,
            'client_email' => $summary['client_email'] ?? null,
            'error' => null,
        ];

        if ($summary === null) {
            $result['error'] = 'No Firebase service account: nothing saved in the notification settings and no credentials file.';

            return $result;
        }

        $url = Common::fcmSendUrl();
        if ($url === null) {
            $result['error'] = 'The service account has no project_id and FIREBASE_PROJECT_NAME is empty.';

            return $result;
        }

        $result['stage'] = 'token';
        try {
            $client = new \Google_Client();
            $client->setAuthConfig($credentials);
            $client->addScope('https://www.googleapis.com/auth/firebase.messaging');
            $token = $client->fetchAccessTokenWithAssertion();
        } catch (\Throwable $e) {
            $result['error'] = 'Could not get a Google access token: ' . $e->getMessage();

            return $result;
        }
        if (empty($token['access_token'])) {
            $result['error'] = 'Google refused the service account: ' . ($token['error_description'] ?? $token['error'] ?? 'no access token returned');

            return $result;
        }

        $result['stage'] = 'send';
        try {
            $response = Http::withToken($token['access_token'])->timeout(15)->post($url, [
                'validate_only' => true,
                'message' => [
                    'topic' => self::TOPIC,
                    'notification' => ['title' => 'health check', 'body' => 'validate_only - never delivered'],
                ],
            ]);
        } catch (\Throwable $e) {
            $result['error'] = 'FCM request failed: ' . $e->getMessage();

            return $result;
        }

        $result['status'] = $response->status();
        if ($response->successful()) {
            $result['ok'] = true;

            return $result;
        }

        $status = $response->json('error.status');
        $message = $response->json('error.message');
        $result['error'] = trim(($status ? $status . ': ' : '') . ($message ?? mb_substr($response->body(), 0, 300)));

        return $result;
    }
}
