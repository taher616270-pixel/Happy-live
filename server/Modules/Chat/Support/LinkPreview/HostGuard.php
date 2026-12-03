<?php

namespace Modules\Chat\Support\LinkPreview;

final class HostGuard
{
    public const MAX_URL_LENGTH = 2048;

    private static $resolver = null;

    public static function resolveUsing(?callable $resolver): void
    {
        self::$resolver = $resolver;
    }

    public static function check(string $url): ?Target
    {
        if ($url === '' || strlen($url) > self::MAX_URL_LENGTH || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            return null;
        }
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if ($port !== 80 && $port !== 443) {
            return null;
        }

        $host = self::host((string) $parts['host']);
        if ($host === null) {
            return null;
        }

        $literal = self::literal($host);
        if ($literal !== null) {
            return self::isPublic($literal) ? new Target($url, $scheme, $host, $port, $literal, true) : null;
        }
        if (self::looksNumeric($host)) {
            return null;
        }

        $ips = self::resolve($host);
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                return null;
            }
        }

        return new Target($url, $scheme, $host, $port, self::preferV4($ips), false);
    }

    public static function isPublic(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 4) {
            return self::publicV4($bin);
        }

        $head12 = substr($bin, 0, 12);
        if ($head12 === str_repeat("\0", 10) . "\xff\xff" || $head12 === "\0\x64\xff\x9b" . str_repeat("\0", 8) || substr($bin, 0, 12) === str_repeat("\0", 12)) {
            return self::publicV4(substr($bin, 12, 4));
        }
        if (substr($bin, 0, 2) === "\x20\x02") {
            return self::publicV4(substr($bin, 2, 4));
        }

        foreach (['::/128', '::1/128', '100::/64', '2001::/23', '2001:db8::/32', '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8', '3fff::/20'] as $range) {
            if (self::inRange($bin, $range)) {
                return false;
            }
        }

        return (ord($bin[0]) & 0xe0) === 0x20;
    }

    private static function publicV4(string $bin): bool
    {
        foreach ([
            '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24',
            '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        ] as $range) {
            if (self::inRange($bin, $range)) {
                return false;
            }
        }

        return true;
    }

    private static function inRange(string $bin, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $netBin = inet_pton($net);
        if ($netBin === false || strlen($netBin) !== strlen($bin)) {
            return false;
        }
        $bits = (int) $bits;
        $whole = intdiv($bits, 8);
        if ($whole > 0 && substr($bin, 0, $whole) !== substr($netBin, 0, $whole)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xff << (8 - $rest)) & 0xff;

        return (ord($bin[$whole]) & $mask) === (ord($netBin[$whole]) & $mask);
    }

    private static function host(string $raw): ?string
    {
        if (str_ends_with($raw, '.')) {
            return null;
        }
        $host = strtolower($raw);
        if ($host === '' || strlen($host) > 253) {
            return null;
        }
        if ($host[0] === '[') {
            return substr($host, -1) === ']' ? substr($host, 1, -1) : null;
        }
        if (preg_match('/[^\x20-\x7e]/', $host) === 1) {
            if (! function_exists('idn_to_ascii')) {
                return null;
            }
            $host = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
            if (! is_string($host) || $host === '') {
                return null;
            }
        }
        if (self::literal($host) !== null) {
            return $host;
        }
        if (preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', $host) !== 1) {
            return null;
        }
        foreach (['.localhost', '.local', '.internal', '.lan', '.intranet', '.corp', '.home', '.localdomain', '.arpa'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return null;
            }
        }

        return $host;
    }

    private static function literal(string $host): ?string
    {
        return filter_var($host, FILTER_VALIDATE_IP) !== false ? $host : null;
    }

    private static function looksNumeric(string $host): bool
    {
        $last = substr(strrchr('.' . $host, '.'), 1);

        return preg_match('/^(0x[0-9a-f]*|[0-9]+)$/i', $last) === 1;
    }

    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return array_values(array_filter((self::$resolver)($host), fn ($ip) => is_string($ip) && $ip !== ''));
        }

        $ips = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($ip) && $ip !== '') {
                $ips[] = $ip;
            }
        }

        return array_values(array_unique($ips));
    }

    private static function preferV4(array $ips): string
    {
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return $ip;
            }
        }

        return $ips[0];
    }
}
