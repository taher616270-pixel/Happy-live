<?php

namespace Modules\Chat\Tests\Support;

use Modules\Chat\Support\LinkPreview\HostGuard;
use Modules\Chat\Support\LinkPreview\SafeFetcher;
use Modules\Chat\Support\LinkPreview\Target;
use Modules\Chat\Support\LinkPreview\Transport;

/**
 * A web for the link preview tests: the answers by address, a record of every address the server opened (with the IP the guard pinned it to),
 * and a DNS where every host is public unless the test says otherwise. Nothing here touches the network.
 */
final class FakeWeb implements Transport
{
    /** @var array<string, array{status?: int, location?: ?string, type?: string, body?: string, truncated?: bool}|null> */
    public array $routes = [];

    /** @var list<array{url: string, ip: string, host: string, port: int}> */
    public array $opened = [];

    /** @var array<string, list<string>> host => the addresses it resolves to */
    public array $dns = [];

    public int $lookups = 0;

    public static function install(): self
    {
        $web = new self();
        app()->instance(SafeFetcher::class, new SafeFetcher($web));
        HostGuard::resolveUsing(function (string $host) use ($web): array {
            $web->lookups++;

            return $web->dns[$host] ?? ['93.184.216.34'];
        });

        return $web;
    }

    public static function uninstall(): void
    {
        HostGuard::resolveUsing(null);
    }

    public function page(string $url, string $html, string $type = 'text/html; charset=utf-8'): void
    {
        $this->routes[$url] = ['status' => 200, 'type' => $type, 'body' => $html];
    }

    public function get(Target $target, string $accept, array $types, int $maxBytes, float $seconds): ?array
    {
        $this->opened[] = ['url' => $target->url, 'ip' => $target->ip, 'host' => $target->host, 'port' => $target->port];
        $route = $this->routes[$target->url] ?? null;
        if ($route === null) {
            return null;
        }
        $answer = $route + ['status' => 200, 'location' => null, 'type' => 'text/html', 'body' => '', 'truncated' => false];
        if ($answer['status'] >= 200 && $answer['status'] < 300) {
            if (! in_array(strtolower(trim(explode(';', $answer['type'])[0])), $types, true)) {
                return null;
            }
            if (strlen($answer['body']) > $maxBytes) {
                $answer['body'] = substr($answer['body'], 0, $maxBytes);
                $answer['truncated'] = true;
            }
        }

        return $answer;
    }

    /** @return list<string> */
    public function urls(): array
    {
        return array_column($this->opened, 'url');
    }
}
