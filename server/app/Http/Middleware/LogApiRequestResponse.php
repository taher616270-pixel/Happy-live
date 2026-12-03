<?php

namespace App\Http\Middleware;

use Auth;
use Closure;
use Illuminate\Http\Request;
use Log;
use Symfony\Component\HttpFoundation\Response;

class LogApiRequestResponse
{
    private const REDACTED = '[redacted]';

    /**
     * Keys whose VALUE is a credential. Matched on a normalized key (lowercased,
     * non-alphanumerics dropped) so purchaseToken / purchase_token / PurchaseToken
     * are one entry. Matching is on the whole key, never a substring: user_code
     * and error_code must stay readable or the log stops being a diagnostic tool.
     */
    private const SENSITIVE_KEYS = [
        // credentials the user types
        'password', 'passwordconfirmation', 'passwordconfirm', 'confirmpassword',
        'oldpassword', 'newpassword', 'currentpassword',
        // one-time codes ('code' is the bare OTP field in ResetPasswordController,
        // AuthController and UserController@changePhone)
        'code', 'otp', 'verificationcode', 'utdcode',
        // bearer / identity tokens ('_token' and 'xsrf-token' normalize in here too)
        'token', 'authtoken', 'accesstoken', 'refreshtoken', 'idtoken',
        'firebaseidtoken', 'purchasetoken', 'devicetoken', 'fcmtoken', 'voiptoken',
        'pushtoken', 'authorization',
        // server-side secrets that pass through panel/provider endpoints
        'secret', 'clientsecret', 'pusherappsecret', 'appsecret',
        'apikey', 'appkey', 'serverkey', 'keyjson', 'privatekey',
        // provider callback proofs
        'signature', 'sign',
        // header names carrying the same values (x-api-key normalizes to xapikey,
        // not apikey, so each one is listed)
        'cookie', 'proxyauthorization', 'xapikey', 'xauthtoken', 'xaccesstoken',
        'xcsrftoken', 'xxsrftoken', 'xsignature',
    ];

    /**
     * Responses never carry an OTP (verified: every OTP path answers with a
     * translated message only), while 'code' in a response IS meaningful —
     * the language code of the languages lists. So the response
     * side keeps it and redacts everything else.
     */
    private const RESPONSE_VISIBLE_KEYS = ['code'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true); // Start time in microseconds

        $response = $next($request);

        $endTime = microtime(true); // End time
        $duration = round(($endTime - $startTime) * 1000, 2); // Duration in milliseconds

        $userId = Auth::id() ?? Auth::guard('sanctum')->id();

        $matchedIds = settings()->get('debug_ids');

        if (is_array($matchedIds) && in_array($userId, $matchedIds)) {
            $url = $this->sanitizedUrl($request);

            $log = [
                'user_id' => $userId,
                'url' => $url,
                'method' => $request->method(),
                'request_body' => $this->redact($request->all()),
                'duration_ms' => $duration,
                'response_status' => $response->getStatusCode(),
                'response_body' => method_exists($response, 'getContent')
                    ? $this->redact(json_decode($response->getContent(), true), self::RESPONSE_VISIBLE_KEYS)
                    : null,
            ];

            if (settings()->get('header_log')) {
                $log['headers'] = $this->redact($request->headers->all());
            }

            Log::channel('custom_log')->info($url." $userId ".PHP_EOL.json_encode($log, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        }

        return $response;
    }

    /**
     * Path plus the query string with its secret values masked. fullUrl() wrote
     * the raw query twice per line, and tokens do travel in the query
     * (SmokeWebviewPages and the webview pages it probes sign with ?token=).
     *
     * decodedPath(), not path(): the router matches on rawurldecode(path), so
     * /%61pi/user and /api/user reach the same action while path() reports two
     * different endpoints. A log line that names an endpoint nobody can grep for
     * is how an encoded-character probe stays invisible after the fact — the
     * same parity gap that walked past four guards. decodedPath()
     * is rawurldecode() applied exactly once, which is what the router did.
     */
    private function sanitizedUrl(Request $request): string
    {
        $query = $this->redact($request->query());
        $path = $request->decodedPath();

        return $query === []
            ? $path
            : $path.'?'.http_build_query($query);
    }

    private function redact(mixed $value, array $visibleKeys = []): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $redacted = [];
        $sensitive = array_merge(self::SENSITIVE_KEYS, \App\Support\SensitiveKeys::all());

        foreach ($value as $key => $item) {
            $normalized = preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $key));

            if (!in_array($key, $visibleKeys, true) && in_array($normalized, $sensitive, true)) {
                $redacted[$key] = self::REDACTED;

                continue;
            }

            $redacted[$key] = $this->redact($item, $visibleKeys);
        }

        return $redacted;
    }
}
