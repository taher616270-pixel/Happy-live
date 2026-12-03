<?php

/**
 * Which peers may tell the app who the client is (X-Forwarded-For / -Proto / -Host).
 *
 * The app used to trust '*': whoever connected, the app believed the X-Forwarded-* headers it brought. Behind a proxy
 * that appends to X-Forwarded-For that still yields the client the proxy saw, but a request that reaches the app
 * any other way (the app's own port, a second proxy that forwards the header untouched) chose its own address - and
 * every limit, ban, log and IP row keys on request()->ip(), among them the login throttles.
 *
 * Now only private and loopback peers are trusted by default (the reverse proxy on the same host or the same
 * network), so Symfony resolves the client as the rightmost address that is NOT one of them: the one the proxy saw.
 * A deployment behind a proxy with a public address (Cloudflare, a cloud load balancer) lists it in TRUSTED_PROXIES
 * (comma-separated IPs/CIDRs; '*' trusts whichever peer connects and is for a box that is NOT reachable except
 * through its proxy).
 */

$private = ['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1', 'fc00::/7'];
$configured = env('TRUSTED_PROXIES');

return [
    'proxies' => is_string($configured) && trim($configured) !== ''
        ? (trim($configured) === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $configured)))))
        : $private,
];
