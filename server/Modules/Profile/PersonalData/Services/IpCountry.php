<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * The ISO country code of the caller's IP, from what the server has, and nothing else (no paid service, no value sent by the app):
 *  1. the header a CDN puts on the request (CF-IPCountry, or the one named in config profile.country.country_header), ONLY when the owner turned
 *     profile.country.trust_country_header on (default off: any client can send that header) AND the machine that connected is inside
 *     profile.country.cdn_ranges (the CDN's own addresses): a request that reached the server any other way never chooses its country;
 *  2. a MaxMind GeoLite2/GeoIP2 country file (config profile.country.geoip_database) read with geoip2/geoip2, when both are installed.
 * Neither there, or the answer is unknown (XX, T1): null, and the sign-up asks the person to pick a country (auto mode).
 */
final class IpCountry
{
    public function iso(?Request $request = null): ?string
    {
        $request ??= request();

        if ($this->headerIsTrusted($request)) {
            $iso = $this->clean($request->headers->get((string) config('profile.country.country_header', 'CF-IPCountry')));
            if ($iso !== null) {
                return $iso;
            }
        }

        return $this->fromDatabase((string) $request->ip());
    }

    /** the switch is on and the TCP peer (not a forwarded address) is one of the CDN's ranges; an empty range list trusts nobody */
    private function headerIsTrusted(Request $request): bool
    {
        $ranges = array_values(array_filter((array) config('profile.country.cdn_ranges', []), 'is_string'));
        $peer = (string) $request->server->get('REMOTE_ADDR', '');

        return config('profile.country.trust_country_header', false) === true && IpUtils::checkIp($peer, $ranges);
    }

    private function fromDatabase(string $ip): ?string
    {
        $file = (string) config('profile.country.geoip_database', '');
        if ($ip === '' || $file === '' || ! is_file($file) || ! class_exists(\GeoIp2\Database\Reader::class)) {
            return null;
        }

        try {
            return $this->clean((new \GeoIp2\Database\Reader($file))->country($ip)->country->isoCode);
        } catch (\Throwable) {
            return null;
        }
    }

    private function clean(?string $iso): ?string
    {
        $iso = strtoupper(trim((string) $iso));

        return preg_match('/\A[A-Z]{2}\z/D', $iso) && ! in_array($iso, ['XX', 'T1'], true) ? $iso : null;
    }
}
