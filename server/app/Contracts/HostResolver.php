<?php

namespace App\Contracts;

/**
 * Turns a host name into the IP address a request to it would reach.
 * The real one asks DNS; a test binds a fake so no test needs the network.
 * Whatever it returns is still checked against the blocked ranges by UrlValidator.
 */
interface HostResolver
{
    /** the IP address of the host, or null when it does not resolve */
    public function resolve(string $host): ?string;
}
