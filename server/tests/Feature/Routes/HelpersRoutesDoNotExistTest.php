<?php

namespace Tests\Feature\Routes;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The laravel-admin-ext/helpers package (database terminal, artisan terminal, scaffolder, route list under /admin/helpers/*) is not
 * part of the base at all: no APP_ENV, local and testing included, registers a route under a helpers/ segment.
 *
 * The route table is built at boot, so the proof boots a fresh application per APP_ENV (route:list in a child process, read-only).
 */
class HelpersRoutesDoNotExistTest extends TestCase
{
    /** @return list<string> "VERB uri" of every registered route under a helpers/ segment, for a booted app of $env */
    private static function helperRoutesWhenBootedAs(string $env): array
    {
        $process = new Process([PHP_BINARY, 'artisan', 'route:list', '--json'], dirname(__DIR__, 3), ['APP_ENV' => $env], null, 240);
        $process->mustRun();

        $found = [];
        foreach (json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR) as $route) {
            if (preg_match('#(^|/)helpers/#', $route['uri'])) {
                foreach (explode('|', $route['method']) as $verb) {
                    if ($verb !== 'HEAD') {
                        $found[] = $verb . ' ' . $route['uri'];
                    }
                }
            }
        }
        sort($found);

        return $found;
    }

    /** @dataProvider environments */
    public function test_the_helpers_routes_do_not_exist_in_any_environment(string $env): void
    {
        $this->assertSame([], self::helperRoutesWhenBootedAs($env), "APP_ENV={$env} must not register /admin/helpers/*");
    }

    public static function environments(): array
    {
        return ['production' => ['production'], 'staging' => ['staging'], 'qa' => ['qa'], 'local' => ['local'], 'testing' => ['testing']];
    }
}
