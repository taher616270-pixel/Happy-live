<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Studios;

use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

/** The list of addresses a studio calls from, as an admin types it. The messages are translation keys the panel shows. */
final class StudioAddresses
{
    private const MOST = 100;

    /** Addresses inside a server's own network: behind a proxy every caller can look like one of them. */
    private const LOCAL_ADDRESSES = ['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16', '100.64.0.0/10', '0.0.0.0/8', '::1/128', 'fc00::/7', 'fe80::/10', '::ffff:0:0/96'];

    /**
     * One address or range per line, or a list, as a clean list. A range wider than /8 for IPv4 or /16 for IPv6 is
     * refused, and so is a local address. An empty text is an empty list.
     *
     * @param string|null $savedFrom the address of the admin, refused inside the list
     * @return list<string>
     * @throws InvalidArgumentException
     */
    public static function clean(mixed $raw, ?string $savedFrom = null): array
    {
        $items = is_array($raw) ? $raw : (preg_split('/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $clean = [];
        foreach ($items as $item) {
            if (! is_string($item)) {
                throw new InvalidArgumentException('An address is not valid.');
            }
            $item = trim($item);
            [$ip, $prefix] = array_pad(explode('/', $item, 2), 2, null);
            $v4 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            $v6 = ! $v4 && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
            if (! $v4 && ! $v6) {
                throw new InvalidArgumentException('An address is not valid.');
            }
            if ($prefix !== null && (preg_match('/^[0-9]{1,3}$/D', $prefix) !== 1 || (int) $prefix < ($v4 ? 8 : 16) || (int) $prefix > ($v4 ? 32 : 128))) {
                throw new InvalidArgumentException('An address is not valid.');
            }
            if (self::isLocal($item)) {
                throw new InvalidArgumentException('A local address is not the address of a studio.');
            }
            $clean[$item] = $item;
        }
        if (count($clean) > self::MOST) {
            throw new InvalidArgumentException('Too many addresses.');
        }
        $clean = array_values($clean);

        // Behind a public proxy the server does not know, the admin arrives from the same address as every player.
        if ($savedFrom !== null && self::contains($clean, $savedFrom)) {
            throw new InvalidArgumentException('The list contains the address you are connected from, so it is not only the address of the studio. If this server is behind a proxy, set TRUSTED_PROXIES first, then save only the addresses the studio gave you.');
        }

        return $clean;
    }

    /** @param list<string> $list */
    public static function contains(array $list, string $ip): bool
    {
        return $list !== [] && $ip !== '' && IpUtils::checkIp($ip, $list);
    }

    /** Whether an address is a local one, or a range has a local address inside it. */
    public static function isLocal(string $item): bool
    {
        $ip = explode('/', $item, 2)[0];
        foreach (self::LOCAL_ADDRESSES as $local) {
            if (IpUtils::checkIp($ip, $local) || ($ip !== $item && IpUtils::checkIp(explode('/', $local)[0], $item))) {
                return true;
            }
        }

        return false;
    }
}
