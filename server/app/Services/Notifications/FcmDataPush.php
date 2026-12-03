<?php

namespace App\Services\Notifications;

use App\Support\FcmResponseLog;
use Illuminate\Support\Facades\Http;

/**
 * A data-only high-priority FCM message (no `notification` block, so no system tray entry of its own): the receiving code decides what to do
 * with the data, in the foreground and in the background. One message per token, so a dead token is known by name.
 */
final class FcmDataPush
{
    public const DAY = 86400;

    /**
     * @param  list<string>  $tokens
     * @param  array<string, scalar|null>  $data  FCM data values are strings: anything else is cast, null is dropped
     * @param  int  $ttl  seconds FCM keeps the message for a device that is off: a ban is told within minutes or left to the API refusal, never hours late
     * @return array{sent:int, failed:int, gone:list<string>, retry:bool, retryTokens:list<string>}  gone = the tokens FCM says no longer exist (the caller forgets
     *         them); retryTokens = the ones whose failure is worth another try later (no answer, 429, 5xx)
     */
    public static function send(array $tokens, array $data, string $source, int $ttl = self::DAY): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'gone' => [], 'retry' => false, 'retryTokens' => []];
        $tokens = array_values(array_unique(array_filter($tokens, fn ($t) => is_string($t) && $t !== '')));
        if ($tokens === []) {
            return $out;
        }
        $url = FirebaseNotificationService::fcmSendUrl();
        $accessToken = $url === null ? null : FirebaseNotificationService::getGoogleAccessToken();
        if ($url === null || $accessToken === null) {
            $out['failed'] = count($tokens);

            return $out;
        }

        $strings = [];
        foreach ($data as $key => $value) {
            if ($value !== null) {
                $strings[(string) $key] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            }
        }
        $ttl = max(1, $ttl);

        foreach ($tokens as $token) {
            try {
                $response = Http::withToken($accessToken)->timeout(10)->post($url, ['message' => [
                    'token' => $token,
                    'data' => $strings,
                    'android' => ['priority' => 'HIGH', 'ttl' => $ttl . 's'],
                    'apns' => ['headers' => ['apns-priority' => '5', 'apns-push-type' => 'background', 'apns-expiration' => (string) (time() + $ttl)], 'payload' => ['aps' => ['content-available' => 1]]],
                    'webpush' => ['headers' => ['Urgency' => 'high', 'TTL' => (string) $ttl]],
                ]]);
            } catch (\Throwable $e) {
                FcmResponseLog::record($source, $token, null, null, count($tokens), $e->getMessage());
                $out['failed']++;
                $out['retry'] = true;
                $out['retryTokens'][] = $token;

                continue;
            }
            if ($response->successful()) {
                $out['sent']++;

                continue;
            }
            FcmResponseLog::record($source, $token, $response->status(), $response->body(), count($tokens));
            $out['failed']++;
            if ($response->status() === 429 || $response->status() >= 500) {
                $out['retry'] = true;
                $out['retryTokens'][] = $token;
            } elseif (self::isGone($response)) {
                $out['gone'][] = $token;
            }
        }

        return $out;
    }

    /** the token no longer exists (404 NOT_FOUND / UNREGISTERED), or FCM says it is not a registration token at all (400 INVALID_ARGUMENT naming it) */
    private static function isGone(\Illuminate\Http\Client\Response $response): bool
    {
        $status = $response->json('error.status');
        if ($response->status() === 404 || $status === 'NOT_FOUND') {
            return true;
        }

        return $response->status() === 400 && $status === 'INVALID_ARGUMENT'
            && stripos((string) $response->json('error.message'), 'registration token') !== false;
    }
}
