<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Support\DeviceIds;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * What the room token says about the caller's device and address: the device id (header, never body), the engine type, and the public
 * client address for the engine's `client_ip`.
 */
final class StreamClientHints
{
    /** @return array<string,mixed> */
    public function extras(Request $request, $user): array
    {
        $extra = [];

        // The engine enforces one live session per (project, identity) by the
        // DEVICE a token was minted for. Without device_id its decideClaim()
        // returns 'overwrite': the new token takes the session row and the old
        // device is never kicked off the media - a documented degradation, not a
        // silent failure. Our CheckLatestToken already answers 505 to the
        // superseded token, so the old phone was locked out of the API while it
        // kept publishing audio and video. The gap was in the media, not in the
        // account.
        //
        // HEADER, NEVER BODY. This is the same id the app already sends on every
        // request and login stores as users.device_token - one device, one store
        // of the truth. It is deliberately absent from the $request->only() list
        // above: a cross-device claim KICKS the prior session, so a caller free
        // to name any device could evict a chosen victim at will.
        //
        // A marker must not travel. When the app cannot read the id it sends a
        // fixed string in its place, so every phone that failed the same way
        // would become ONE device in the engine's eyes and they would kick each
        // other in a loop - worse than sending nothing at all. 200 is the
        // engine's own limit (422 above it); an id past it is dropped rather
        // than turned into a failed mint.
        $deviceId = trim((string) $request->header('X-Device-Token'));
        if (DeviceIds::isReal($deviceId) && mb_strlen($deviceId) <= 200) {
            $extra['device_id'] = $deviceId;
        } else {
            // A protection that stops working must not stop QUIETLY. Every path
            // that loses the header here mints a token the engine cannot use to
            // kick the old device, and nothing else in the request fails - no
            // 4xx, no missing feature, nobody reports it. ERROR, not warning:
            // warning is not written in production, so a warning here would be
            // the same silence with extra steps.
            //
            // Steady state is zero: measured read-only on all five installs
            // 2026-09-23, 0 of 882 stored device ids were the failure marker.
            // Anything above zero is a real regression - a client that stopped
            // sending the header, or the header being dropped in front of us.
            //
            // The id itself is never logged. It is the same value a device ban
            // and the accounts-per-device limit are keyed on, so a log line
            // carrying it hands anyone who can read logs the ability to get a
            // chosen user locked out of their own phone.
            Log::error('UTD-STREAM token minted with no usable device id', [
                'user_id' => $user->id,
                'service' => $request->service,
                'header_present' => $request->hasHeader('X-Device-Token'),
                'device_id_length' => mb_strlen($deviceId),
                'os' => $request->input('os'),
                'app_version' => $request->input('app_version'),
            ]);
        }
        // The app's contract with US stays service rooms/streaming, but the
        // production engine (new generation) mints by explicit `type` and
        // deliberately rejects the legacy `service` field. Translate here —
        // single seam — so the shipped app needs no change. `type` also
        // replaces the old `kind: live` hint (legacy service/kind derivation
        // defaulted kind to audio and broke PK battles with 422).
        $extra['type'] = $request->service === 'streaming' ? 'live_stream' : 'audio_room';

        // The engine picks the media node (and stamps the participant's country)
        // from the address of whoever asked for the token. WE ask, so without
        // this it sees our own server: a room opened by a Pakistani user on an
        // Indian install was placed in India. `client_ip` is the engine's field
        // for exactly this (server-authenticated mints only, public addresses
        // only, anything else ignored silently).
        //
        // Source is $request->ip() - resolved by TrustProxies (config/
        // trustedproxy.php), never the request body (absent from the `only()`
        // list above) and never a raw X-Forwarded-For. A missing or non-public
        // address sends no field at all, the engine's own fallback. When every
        // peer is trusted ('*', 0.0.0.0/0, ::/0) the header is attacker-chosen,
        // so nothing is sent then either.
        $clientIp = $this->publicClientIp($request);
        if ($clientIp !== null) {
            $extra['client_ip'] = $clientIp;
        }

        return $extra;
    }

    /**
     * The handset's address for the engine's `client_ip`, or null when it is not a
     * trustworthy public one.
     */
    private function publicClientIp(Request $request): ?string
    {
        $trusted = config('trustedproxy.proxies');
        foreach ((array) $trusted as $proxy) {
            if (in_array(trim((string) $proxy), ['*', '0.0.0.0/0', '::/0'], true)) {
                return null;
            }
        }

        $ip = $request->ip();
        if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        // ::ffff:a.b.c.d is the IPv4 address a.b.c.d in IPv6 clothes.
        $packed = inet_pton($ip);
        if ($packed !== false && strlen($packed) === 16
            && substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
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
