<?php

namespace App\Console\Commands\Audit;

use App\Console\Commands\Audit\Support\AuditArtifact;
use App\Console\Commands\Audit\Support\CoverageFloor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use RuntimeException;

/**
 * Tool 1 of 3 - mechanical proof that the route table did not move.
 *
 * The upcoming refactor lifts logic out of controllers into shared services.
 * Nothing about that should change which URL reaches which controller action,
 * so the route table is the cheapest invariant to pin: it is fully derived
 * from source, needs no database and no HTTP, and runs in seconds.
 *
 * What is hashed
 * --------------
 * (uri, methods, controller, action, name, domain) - routing identity only.
 *
 * What is deliberately NOT hashed: middleware.
 * -------------------------------------------
 * `route:list` does not print the middleware a route was *declared* with. It
 * prints Router::gatherRouteMiddleware() (RouteListCommand.php:201), which is
 * Route::gatherMiddleware() -> array_merge($this->middleware(),
 * $this->controllerMiddleware()) (Route.php:1034-1036). Controller-constructor
 * middleware is therefore inside that column.
 *
 * That matters here specifically. Moving a controller's body into a service is
 * exactly the kind of edit that reshuffles a constructor, and a constructor
 * `$this->middleware(...)` call moving between a base class and a child changes
 * the gathered list without changing one byte of routing or of behaviour. A
 * fingerprint that swallowed the middleware column would light up red for that
 * and be switched off within a day - and the day it is switched off is the day
 * it stops catching real drift.
 *
 * So middleware gets its own artifact (`route-middleware/<label>.json`) and its
 * own diff, meant to be read by a person. A change there is a question, not a
 * verdict. A change in the fingerprint is a verdict.
 *
 * Coverage floor
 * --------------
 * The parsed row count must equal Route::getRoutes()->count() exactly. This is
 * not ceremony: `route:list --json` writes to stdout, and this application
 * emits PHP deprecation notices on boot (a feature's repository class
 * and others), which land on the same stream. Shelling out to
 * `php artisan route:list --json` returns malformed JSON on this codebase
 * today - json_decode gives null, and a caller that treats null as an empty
 * route table reports "no routes changed" forever. Running the command
 * in-process through Artisan::output() keeps the notices out of the buffer, and
 * the exact-count floor is what proves the buffer really held every route.
 */
class RouteFingerprintCommand extends Command
{
    protected $signature = 'audit:route-fingerprint
                            {--label=head : Record this run under this baseline name}
                            {--compare= : Also diff this run against a previously recorded label}
                            {--out= : Artifact root directory (default: storage/app/audit)}
                            {--show-middleware-diff : Print the per-route middleware diff in full}';

    protected $description = 'Hash the route table (uri, methods, controller, action, name, domain) and diff it against a baseline';

    private const TOOL = 'route-fingerprint';

    private const MIDDLEWARE_TOOL = 'route-middleware';

    /**
     * Portals that must appear, or the run inspected a partially-booted app.
     * A module that failed to register drops its whole prefix silently, and
     * "no routes changed" would then be true of a table missing 168 rows.
     */
    private const REQUIRED_PREFIXES = ['admin', 'api'];

    public function handle(): int
    {
        $artifacts = new AuditArtifact($this->option('out') ?: storage_path('app/audit'));

        $rows = $this->routeRows();
        $expected = Route::getRoutes()->count();

        // Exact identity, not a ratio: every route the router holds must be in
        // the JSON. See the class docblock for why this is the failure that
        // actually happens.
        $coverage = new CoverageFloor('routes captured', 1.0);
        $coverage->addTarget($expected);
        $coverage->addSeen(count($rows));

        [$payload, $middleware, $collisions] = $this->build($rows);

        $fingerprint = self::fingerprintOf($payload);

        $this->line('');
        $this->info('Route table fingerprint');
        $this->line(sprintf('  routes      : %d (router reports %d)', count($rows), $expected));
        $this->line(sprintf('  keyed       : %d', count($payload)));
        $this->line(sprintf('  fingerprint : %s', $fingerprint));
        $this->line(sprintf('  coverage    : %s', $coverage->summary()));

        if ($collisions > 0) {
            $this->line(sprintf('  duplicates  : %d route(s) share a method+domain+uri identity (suffixed #n)', $collisions));
        }

        $missingPrefixes = $this->missingPrefixes($rows);

        $meta = [
            'git_head'          => $this->gitHead(),
            'route_count'       => count($rows),
            'router_count'      => $expected,
            'fingerprint'       => $fingerprint,
            'fingerprint_field' => 'sha256 over uri|methods|controller|action|name|domain, middleware excluded',
        ];

        $label = (string) $this->option('label');

        $written = $artifacts->write(self::TOOL, $label, $payload, $coverage, $meta);
        $writtenMw = $artifacts->write(self::MIDDLEWARE_TOOL, $label, $middleware, $coverage, $meta);

        $this->line('');
        $this->line('  recorded    : ' . $written);
        $this->line('  recorded    : ' . $writtenMw);

        $failed = false;

        if ($missingPrefixes !== []) {
            $this->line('');
            $this->error('COVERAGE FAILURE: route table is missing whole portals: ' . implode(', ', $missingPrefixes));
            $this->line('  The app booted without registering them. Any "no change" verdict here would be about a table that is not the real one.');
            $failed = true;
        }

        if (! $coverage->passed()) {
            $this->line('');
            $this->error($coverage->failureMessage());
            $failed = true;
        }

        if ($compare = $this->option('compare')) {
            $failed = $this->compare($artifacts, (string) $compare, $payload, $middleware, $fingerprint) || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * `route:list --json`, captured in-process.
     *
     * @return list<array<string, mixed>>
     */
    private function routeRows(): array
    {
        $exit = Artisan::call('route:list', ['--json' => true, '--no-ansi' => true]);
        $out = Artisan::output();

        if ($exit !== 0) {
            throw new RuntimeException("route:list exited {$exit}: " . trim($out));
        }

        $decoded = json_decode(trim($out), true);

        if (! is_array($decoded)) {
            throw new RuntimeException(
                'route:list --json did not return parseable JSON (' . json_last_error_msg() . '). '
                . 'First 200 bytes of what it returned: ' . substr(trim($out), 0, 200)
            );
        }

        return $decoded;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: array<string, array<string, string>>, 1: array<string, string>, 2: int}
     */
    private function build(array $rows): array
    {
        $byIdentity = [];

        foreach ($rows as $row) {
            $uri = (string) ($row['uri'] ?? '');
            $methods = self::canonicalMethods((string) ($row['method'] ?? ''));
            $domain = (string) ($row['domain'] ?? '');
            $action = (string) ($row['action'] ?? '');

            [$controller, $method] = self::splitAction($action);

            $byIdentity[$methods . ' ' . $domain . '|' . $uri][] = [
                'uri'         => $uri,
                'methods'     => $methods,
                'controller'  => $controller,
                'action'      => $method,
                'name'        => (string) ($row['name'] ?? ''),
                'domain'      => $domain,
                '_middleware' => self::canonicalMiddleware($row['middleware'] ?? ''),
            ];
        }

        $payload = [];
        $middleware = [];
        $collisions = 0;

        ksort($byIdentity);

        foreach ($byIdentity as $identity => $entries) {
            // Two routes can legitimately share method+domain+uri (the router
            // serves the first). Order them by their own content so the key a
            // route gets is the same on every run regardless of registration
            // order noise.
            usort($entries, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));

            $multiple = count($entries) > 1;

            if ($multiple) {
                $collisions += count($entries);
            }

            foreach ($entries as $i => $entry) {
                $key = $multiple ? $identity . ' #' . ($i + 1) : $identity;

                $middleware[$key] = $entry['_middleware'];
                unset($entry['_middleware']);

                ksort($entry);
                $payload[$key] = $entry;
            }
        }

        ksort($payload);
        ksort($middleware);

        return [$payload, $middleware, $collisions];
    }

    /** @param  array<string, array<string, string>>  $payload */
    public static function fingerprintOf(array $payload): string
    {
        ksort($payload);

        $canonical = '';
        foreach ($payload as $key => $entry) {
            ksort($entry);
            $canonical .= $key . "\x1f" . implode("\x1f", $entry) . "\x1e";
        }

        return 'sha256:' . hash('sha256', $canonical);
    }

    /** HEAD|GET and GET|HEAD are the same route; sort so they hash the same. */
    private static function canonicalMethods(string $method): string
    {
        $parts = array_filter(array_map('trim', explode('|', $method)), fn ($p) => $p !== '');
        sort($parts);

        return implode('|', $parts);
    }

    private static function canonicalMiddleware(mixed $middleware): string
    {
        if (is_array($middleware)) {
            $list = $middleware;
        } else {
            $list = preg_split('/\r\n|\r|\n/', (string) $middleware) ?: [];
        }

        $list = array_values(array_filter(array_map('trim', $list), fn ($m) => $m !== ''));

        // Order is behaviour for middleware, so it is NOT sorted here. This
        // artifact is read by a person deciding whether a reorder matters.
        return implode(',', $list);
    }

    /** @return array{0: string, 1: string} */
    private static function splitAction(string $action): array
    {
        if ($action === '' || $action === 'Closure') {
            return ['Closure', ''];
        }

        if (! str_contains($action, '@')) {
            return [$action, '__invoke'];
        }

        [$class, $method] = explode('@', $action, 2);

        return [$class, $method];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function missingPrefixes(array $rows): array
    {
        $seen = [];
        foreach ($rows as $row) {
            $seen[explode('/', (string) ($row['uri'] ?? ''))[0]] = true;
        }

        // the panels the installed features registered must appear too (a base without them has none to miss)
        return array_values(array_filter(
            array_merge(self::REQUIRED_PREFIXES, \App\Http\Middleware\AuthenticateWeb::registeredSegments()),
            fn ($p) => ! isset($seen[$p])
        ));
    }

    /**
     * @param  array<string, array<string, string>>  $payload
     * @param  array<string, string>  $middleware
     */
    private function compare(AuditArtifact $artifacts, string $label, array $payload, array $middleware, string $fingerprint): bool
    {
        $base = $artifacts->read(self::TOOL, $label);
        $baseFingerprint = (string) ($base['meta']['fingerprint'] ?? '');

        $this->line('');
        $this->info("Comparing against baseline '{$label}'");
        $this->line(sprintf('  baseline fingerprint : %s', $baseFingerprint ?: '(absent)'));
        $this->line(sprintf('  current  fingerprint : %s', $fingerprint));

        $diff = AuditArtifact::diff($base['payload'], $payload);

        $this->reportMiddleware($artifacts, $label, $middleware);

        if (AuditArtifact::isClean($diff)) {
            $this->line('');
            $this->info('  ROUTE TABLE IDENTICAL - every uri, method, controller, action, name and domain matches.');

            return false;
        }

        $this->line('');
        $this->error(sprintf(
            'ROUTE TABLE DRIFT: %d added, %d removed, %d changed.',
            count($diff['added']),
            count($diff['removed']),
            count($diff['changed'])
        ));

        foreach ($diff['removed'] as $key) {
            $this->line('  - ' . $key);
        }

        foreach ($diff['added'] as $key) {
            $this->line('  + ' . $key);
        }

        foreach ($diff['changed'] as $key => $pair) {
            $this->line('  ~ ' . $key);
            foreach ($pair['before'] as $field => $was) {
                $now = $pair['after'][$field] ?? null;
                if ($now !== $was) {
                    $this->line(sprintf('      %-11s %s  ->  %s', $field, var_export($was, true), var_export($now, true)));
                }
            }
        }

        return true;
    }

    /** @param  array<string, string>  $middleware */
    private function reportMiddleware(AuditArtifact $artifacts, string $label, array $middleware): void
    {
        try {
            $base = $artifacts->read(self::MIDDLEWARE_TOOL, $label);
        } catch (RuntimeException) {
            $this->line('');
            $this->warn('  middleware baseline absent for this label; nothing to compare.');

            return;
        }

        $diff = AuditArtifact::diff($base['payload'], $middleware);

        $this->line('');

        if (AuditArtifact::isClean($diff)) {
            $this->line('  middleware : identical on every route.');

            return;
        }

        $count = count($diff['added']) + count($diff['removed']) + count($diff['changed']);

        $this->warn("  middleware : {$count} route(s) differ. NOT a failure by itself - read them.");
        $this->line('               Controller-constructor middleware is inside this column, so moving a');
        $this->line('               constructor changes it without changing behaviour. Confirm each entry.');

        if (! $this->option('show-middleware-diff')) {
            $this->line('               Re-run with --show-middleware-diff to list them.');

            return;
        }

        foreach ($diff['changed'] as $key => $pair) {
            $this->line('  ~ ' . $key);
            $this->line('      before: ' . $pair['before']);
            $this->line('      after : ' . $pair['after']);
        }

        foreach ($diff['removed'] as $key) {
            $this->line('  - ' . $key);
        }

        foreach ($diff['added'] as $key) {
            $this->line('  + ' . $key);
        }
    }

    private function gitHead(): string
    {
        $head = @exec('git -C ' . escapeshellarg(base_path()) . ' rev-parse --short HEAD 2>&1', $out, $code);

        return $code === 0 ? trim((string) $head) : 'unknown';
    }
}
