<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * One place that records what FCM answered. A push that FCM rejects
 * (UNREGISTERED / INVALID_ARGUMENT / SENDER_ID_MISMATCH / 401 ...) used to leave
 * no trace at all. The token is never logged in full: only its last 8 chars.
 */
class FcmResponseLog
{
    public static function maskToken(?string $token): string
    {
        if ($token === null || $token === '') {
            return '';
        }

        return '...' . substr($token, -8);
    }

    /**
     * @param int|null    $status HTTP status, null when no response arrived
     * @param string|null $body   raw response body
     */
    public static function record(string $source, ?string $token, ?int $status, ?string $body, int $tokenCount = 1, ?string $exceptionMessage = null): void
    {
        $ok = $status !== null && $status >= 200 && $status < 300;

        if ($ok) {
            return;
        }

        $error = json_decode((string) $body, true)['error'] ?? [];
        $errorCode = null;
        foreach (($error['details'] ?? []) as $detail) {
            if (isset($detail['errorCode'])) {
                $errorCode = $detail['errorCode'];
                break;
            }
        }

        Log::error('FCM send failed', [
            'source' => $source,
            'status' => $status,
            'error_status' => $error['status'] ?? null,
            'error_code' => $errorCode,
            'error_message' => $error['message'] ?? $exceptionMessage,
            'user_id' => $token ? User::where('notification_id', $token)->value('id') : null,
            'token' => self::maskToken($token),
            'tokens' => $tokenCount,
        ]);
    }

    /**
     * Settle a map of token => Guzzle promise and log every outcome.
     * Requests must be built with http_errors=false so 4xx/5xx arrive as responses.
     */
    public static function settle(string $source, array $promises): array
    {
        $count = count($promises);
        $sent = 0;
        $gone = [];
        foreach (\GuzzleHttp\Promise\Utils::settle($promises)->wait() as $token => $result) {
            if ($result['state'] === 'fulfilled') {
                $response = $result['value'];
                $body = (string) $response->getBody();
                $sent += $response->getStatusCode() >= 200 && $response->getStatusCode() < 300 ? 1 : 0;
                self::record($source, (string) $token, $response->getStatusCode(), $body, $count);
                if (self::isGone($response->getStatusCode(), $body)) {
                    $gone[] = (string) $token;
                }
            } else {
                $reason = $result['reason'];
                self::record($source, (string) $token, null, null, $count, $reason instanceof \Throwable ? $reason->getMessage() : (string) $reason);
            }
        }

        return ['sent' => $sent, 'failed' => $count - $sent, 'gone' => $gone];
    }

    /** FCM says this token no longer exists (404 NOT_FOUND / UNREGISTERED) or is not a registration token at all (400 INVALID_ARGUMENT naming it) */
    public static function isGone(int $status, ?string $body): bool
    {
        $error = json_decode((string) $body, true)['error'] ?? [];
        $error = is_array($error) ? $error : [];
        if ($status === 404 || ($error['status'] ?? null) === 'NOT_FOUND') {
            return true;
        }

        return $status === 400 && ($error['status'] ?? null) === 'INVALID_ARGUMENT'
            && stripos((string) ($error['message'] ?? ''), 'registration token') !== false;
    }

    /**
     * Forget the tokens FCM said are dead, so the next push does not pay a call for each. Only a user still holding that very token is
     * touched (a phone that already signed in again has a new one).
     *
     * @param list<string> $tokens
     */
    public static function forgetGone(array $tokens): void
    {
        $tokens = array_values(array_unique(array_filter($tokens, fn ($t) => is_string($t) && $t !== '')));
        if ($tokens !== []) {
            \Illuminate\Support\Facades\DB::table('users')->whereIn('notification_id', $tokens)->update(['notification_id' => null]);
        }
    }
}
