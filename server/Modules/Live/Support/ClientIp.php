<?php

declare(strict_types=1);

namespace Modules\Live\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * The public address of whoever asked for a token, for the engine to place the media node by it (the engine ignores anything but a public
 * address). The source is $request->ip() resolved by TrustProxies, never the body; when every peer is trusted the header is
 * attacker-chosen and nothing is sent.
 */
final class ClientIp
{
    public static function public(Request $request): ?string
    {
        foreach ((array) config('trustedproxy.proxies') as $proxy) {
            if (in_array(trim((string) $proxy), ['*', '0.0.0.0/0', '::/0'], true)) {
                return null;
            }
        }

        $ip = $request->ip();
        if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        // ::ffff:a.b.c.d is the IPv4 address a.b.c.d in IPv6 clothes
        $packed = inet_pton($ip);
        if ($packed !== false && strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            $ip = inet_ntop(substr($packed, 12));
        }

        if (IpUtils::isPrivateIp($ip)
            || IpUtils::checkIp($ip, ['192.0.0.0/24', '224.0.0.0/4', 'ff00::/8'])
            || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }

        return $ip;
    }
}
