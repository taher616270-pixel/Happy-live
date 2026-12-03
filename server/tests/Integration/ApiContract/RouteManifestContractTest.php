<?php

namespace Tests\Integration\ApiContract;

use App\Support\FeatureCalls;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * Half of the API contract: the routing table the mobile app dials.
 *
 * A restructure moves controllers between namespaces and modules. That is
 * invisible to a client right up to the moment a URI, a verb, a route name or
 * an auth middleware moves with them - and then it is a 404/405/401 on a live
 * phone, with nothing in the backend logs to notice. This test freezes the
 * `api/*` surface into manifests and fails on any subtraction from them. The surface is frozen per owner: the base's routes
 * in tests/Integration/Fixtures/api-contract/route-manifest.json (recorded on an install with every feature off), and each
 * feature's own routes in Modules/<Name>/Tests/Fixtures/route-manifest.json. The test reads the routes this install really
 * has and compares every part with the file of its owner, so a base alone is held to the base's file only, and a feature
 * that is installed is held to its own.
 *
 * Subtraction only. A restructure that ADDS a route or ADDS middleware has not
 * broken an installed client, and failing on that would turn the baseline into
 * a chore that gets regenerated blindly - which is the same as not having one.
 *
 * Regenerate a file deliberately, never reflexively: record `liveManifest()` on the install the file describes.
 */
class RouteManifestContractTest extends TestCase
{
    /**
     * Guarded by the routes/web.php `app()->environment('local','testing')`
     * block. The suite runs AS testing, so these are registered here and must
     * be kept out of the frozen baseline - otherwise the artefact that exists
     * to describe the production surface would assert a dev-only one.
     */

    private const FLOOR = 400;

    public static function baselinePath(): string
    {
        return dirname(__DIR__) . '/Fixtures/api-contract/route-manifest.json';
    }

    /** uri => [methods, name, middleware], for every route the app can dial. */
    public static function liveManifest(): array
    {
        $manifest = [];

        /** @var RoutingRoute $route */
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/')) {
                continue;
            }

            $methods = array_values(array_diff($route->methods(), ['HEAD']));
            sort($methods);

            // gatherMiddleware() still lists anything the route has
            // ->withoutMiddleware()'d away, so taking it at face value would
            // record `auth:sanctum` on a route that no longer runs it - and
            // then never notice when someone excludes it. Subtract the
            // exclusions to get what actually executes.
            $middleware = array_values(array_diff(
                array_unique($route->gatherMiddleware()),
                $route->excludedMiddleware()
            ));
            sort($middleware);

            if (isset($manifest[$uri])) {
                $methods = array_values(array_unique(array_merge($manifest[$uri]['methods'], $methods)));
                sort($methods);
            }

            $manifest[$uri] = [
                'methods'    => $methods,
                'name'       => $route->getName(),
                'middleware' => $middleware,
            ];
        }

        ksort($manifest);

        return $manifest;
    }

    /** owner => manifest path: the base, then every enabled feature that ships one */
    public static function manifestFiles(): array
    {
        $files = ['base' => self::baselinePath()];
        foreach (glob(dirname(__DIR__, 3) . '/Modules/*/Tests/Fixtures/route-manifest.json') ?: [] as $path) {
            $module = basename(dirname($path, 3));
            if (Module::has($module) && Module::isEnabled($module)) {
                $files[$module] = $path;
            }
        }

        return $files;
    }

    /**
     * An entry may carry `"when_call": "<public call>"`: the route exists only while that call answers true (a feature that
     * another feature's route depends on). A false call: the route is not required in this install. A true call: it is required
     * like any other. An entry without `when_call` is always required: nothing else skips a route.
     *
     * @param array<string, array> $baseline uri => entry
     * @param callable(string): bool $answers the public call => whether it answers true here
     * @return array<string, array> the entries this install must serve
     */
    public static function requiredHere(array $baseline, callable $answers): array
    {
        return array_filter($baseline, static fn (array $entry): bool => ! isset($entry['when_call']) || $answers((string) $entry['when_call']));
    }

    /** @return array<string, array<string, array>> owner => uri => [methods, name, middleware] */
    private function baselines(): array
    {
        $out = [];
        foreach (self::manifestFiles() as $owner => $path) {
            $this->assertFileExists($path, 'Route baseline of ' . $owner . ' is missing.');

            $decoded = json_decode((string) file_get_contents($path), true);

            $this->assertIsArray($decoded, 'Route baseline of ' . $owner . ' is not valid JSON.');

            $out[$owner] = $decoded;
        }

        return $out;
    }

    public function test_no_baselined_route_disappeared_or_changed_verb(): void
    {
        $live = self::liveManifest();

        $problems = [];

        foreach ($this->baselines() as $owner => $baseline) {
            $this->assertNotSame([], $baseline, 'Route baseline of ' . $owner . ' is empty.');
            $baseline = self::requiredHere($baseline, static fn (string $call): bool => (bool) FeatureCalls::call($call, false));

            foreach ($baseline as $uri => $expected) {
                if (! isset($live[$uri])) {
                    $problems[] = '[' . $owner . '] ROUTE REMOVED: ' . $uri . ' (was ' . implode('|', $expected['methods']) . ')';
                    continue;
                }

                $lostVerbs = array_diff($expected['methods'], $live[$uri]['methods']);

                if ($lostVerbs !== []) {
                    $problems[] = '[' . $owner . '] VERB REMOVED: ' . $uri . ' no longer answers ' . implode('|', $lostVerbs)
                        . ' (now ' . implode('|', $live[$uri]['methods']) . ')';
                }
            }
        }

        $this->assertSame([], $problems, "The app's routing table lost surface:\n - " . implode("\n - ", $problems));
    }

    public function test_no_baselined_route_lost_its_name_or_its_middleware(): void
    {
        $live = self::liveManifest();

        $problems = [];

        foreach ($this->baselines() as $owner => $baseline) {
            $baseline = self::requiredHere($baseline, static fn (string $call): bool => (bool) FeatureCalls::call($call, false));
            foreach ($baseline as $uri => $expected) {
                if (! isset($live[$uri])) {
                    continue; // already reported by the verb test
                }

                if ($expected['name'] !== null && $expected['name'] !== $live[$uri]['name']) {
                    $problems[] = '[' . $owner . '] NAME CHANGED: ' . $uri . ' was "' . $expected['name'] . '", now "'
                        . ($live[$uri]['name'] ?? 'unnamed') . '"';
                }

                // Dropping middleware is the dangerous direction: auth:sanctum
                // silently falling off a route reads green everywhere else.
                $lost = array_diff($expected['middleware'], $live[$uri]['middleware']);

                if ($lost !== []) {
                    $problems[] = '[' . $owner . '] MIDDLEWARE DROPPED: ' . $uri . ' no longer runs ' . implode(', ', $lost);
                }
            }
        }

        $this->assertSame([], $problems, "Route metadata regressed:\n - " . implode("\n - ", $problems));
    }

    public function test_a_route_with_when_call_is_required_only_while_the_call_answers_true(): void
    {
        $baseline = [
            'api/a' => ['methods' => ['GET'], 'name' => null, 'middleware' => [], 'when_call' => 'x.installed'],
            'api/b' => ['methods' => ['GET'], 'name' => null, 'middleware' => []],
        ];

        $this->assertSame(['api/b'], array_keys(self::requiredHere($baseline, static fn (string $c): bool => false)));
        $this->assertSame(['api/a', 'api/b'], array_keys(self::requiredHere($baseline, static fn (string $c): bool => $c === 'x.installed')));
    }

    public function test_nothing_is_skipped_without_when_call_and_a_true_call_with_the_route_gone_is_reported(): void
    {
        $baseline = ['api/a' => ['methods' => ['GET'], 'name' => null, 'middleware' => [], 'when_call' => 'x.installed'], 'api/b' => ['methods' => ['GET'], 'name' => null, 'middleware' => []]];
        $live = ['api/b' => ['methods' => ['GET'], 'name' => null, 'middleware' => []]];

        $missing = static fn (array $required): array => array_values(array_diff(array_keys($required), array_keys($live)));

        $this->assertSame([], $missing(self::requiredHere($baseline, static fn (string $c): bool => false)));
        $this->assertSame(['api/a'], $missing(self::requiredHere($baseline, static fn (string $c): bool => true)));
    }
}
