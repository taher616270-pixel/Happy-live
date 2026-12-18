<?php

namespace App\Support\Network;

use App\Contracts\HostResolver;

class DnsHostResolver implements HostResolver
{
    public function resolve(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        $ip = gethostbyname($host);

        return $ip === $host ? null : $ip;
    }
}
