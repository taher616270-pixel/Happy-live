<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Wave;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Whether a call to the second studio's wallet came from the provider. The token says which player it is for, not who
 * sent it, so at least ONE of these must be set, or every call is refused and the studio counts as closed:
 * - the address: with `enforce_source` on, it must be in the saved list;
 * - a signature of the body: a saved secret means every call must carry one in the saved header. `signatureOf()` is
 *   the only place that knows how it is made (HMAC-SHA256 of the raw body in hex, with an optional `sha256=` prefix).
 * With both set, both are asked. Returns the reason of a refusal, or null.
 */
final class WaveSourceGuard
{
    public const REFUSED_ADDRESS = 'source_address';
    public const REFUSED_SIGNATURE = 'source_signature';
    public const NOT_SET = 'studio_no_source';

    /** Whether the admin has set a way to know the provider. */
    public static function isSet(): bool
    {
        $source = WaveSettings::source();

        return $source['body_signed'] || ($source['enforce'] && $source['allowed_ips'] !== []);
    }

    public static function refusal(Request $request): ?string
    {
        $source = WaveSettings::source();

        if (! self::isSet()) {
            return self::NOT_SET;
        }

        if ($source['enforce']) {
            $ip = (string) $request->ip();
            if ($source['allowed_ips'] === [] || $ip === '' || ! IpUtils::checkIp($ip, $source['allowed_ips'])) {
                return self::REFUSED_ADDRESS;
            }
        }

        $secret = WaveSettings::bodySecret();
        if ($secret !== null) {
            $sent = strtolower((string) preg_replace('/^sha256=/i', '', trim((string) $request->header($source['body_header'] ?: 'X-Signature'))));
            if ($sent === '' || ! hash_equals(self::signatureOf($request->getContent(), $secret), $sent)) {
                return self::REFUSED_SIGNATURE;
            }
        }

        return null;
    }

    public static function signatureOf(string $body, string $secret): string
    {
        return hash_hmac('sha256', $body, $secret);
    }
}
