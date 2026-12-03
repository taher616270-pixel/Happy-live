<?php

namespace App\Support\Routing;

use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * Registers the routes of the panel screens a portal serves, from config/portal_screens.php.
 *
 * Called as Route::portalScreens INSIDE the portal's existing route group, so the group keeps owning the
 * prefix, the name prefix and the middleware: this class only turns registry rows into routes, with exactly the
 * uris, names, verbs and actions the hand-written route file had (tests/Feature/Routes/PortalRouteTablesGoldenTest
 * is the proof, and it runs on every change).
 *
 * A row's `routes` for a portal is an ordered list, each entry one of
 *
 *   ['resource', '/entities', ['except' => ['destroy'], 'reason' => '...', 'names' => [...], 'middleware' => [...]]]
 *   ['get'|'post'|'put'|'patch'|'delete', 'entities/profile/{id}', 'method', 'route.name' | null]
 *   ['group', ['prefix' => 'ag', 'as' => 'entity.', 'middleware' => [...]], [entries...]]   (a Route::group around the entries)
 *   the same with a fifth element: the controller class when it is not the screen's own (['post', 'requests/{id}/approve', 'approve', 'requests.approve', FormRequestController::class])
 *
 * Verbs are security decisions, so a resource entry that narrows
 * them with only/except MUST say why in `reason`, and one that keeps all seven MUST say why in `all_verbs`: an entry
 * without one is refused here, at registration.
 *
 * A row whose controller class is not on the server is the controller of a FEATURE that is not installed: the base has to start without
 * the features (BootWithoutFeaturesTest), so such a row registers nothing (its URLs are 404, as on a server that never had the feature) and is
 * listed in skipped(). A typo is still caught: PortalScreensRegistryTest requires every class to exist and every skipped() to be empty on
 * the full tree, and 'portal_screens.strict' => true makes registration itself refuse the missing class (what the malformed-entry tests use).
 */
class PortalScreens
{
    /** @var list<string> rows skipped because their controller is not installed, "screen: Class" */
    private static array $skipped = [];

    /** @return list<string> */
    public static function skipped(): array
    {
        return self::$skipped;
    }

    public static function forgetSkipped(): void
    {
        self::$skipped = [];
    }

    private const VERBS = ['get', 'post', 'put', 'patch', 'delete'];

    private const RESOURCE_VERBS = ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'];

    private const RESOURCE_OPTIONS = ['only', 'except', 'names', 'middleware', 'reason', 'all_verbs', 'controller', 'known_missing_controller'];

    private const GROUP_ATTRIBUTES = ['prefix', 'as', 'middleware'];

    public static function register(string $portal): void
    {
        foreach (self::screens() as $key => $screen) {
            foreach ($screen['portals'][$portal] ?? [] as $entry) {
                self::registerEntry($key, $screen['controller'], $entry);
            }
        }
    }

    /** @return array<string, array{controller: class-string, portals: array<string, list<array>>}> */
    public static function screens(): array
    {
        return config('portal_screens.screens', []);
    }

    private static function registerEntry(string $screen, string $controller, array $entry): void
    {
        try {
            self::validate($screen, $controller, $entry);
        } catch (ControllerNotInstalled $notInstalled) {
            self::$skipped[] = "{$screen}: {$notInstalled->getMessage()}";

            return;
        }

        $kind = (string) ($entry[0] ?? '');

        if ($kind === 'group') {
            [, $attributes, $inner] = $entry;

            Route::group($attributes, function () use ($screen, $controller, $inner) {
                foreach ($inner as $one) {
                    self::registerEntry($screen, $controller, $one);
                }
            });

            return;
        }

        if ($kind === 'resource') {
            self::registerResource($screen, $controller, $entry);

            return;
        }

        if (! in_array($kind, self::VERBS, true)) {
            throw new InvalidArgumentException("portal_screens.{$screen}: unknown route kind '{$kind}'");
        }

        [, $uri, $method] = $entry;
        $name = $entry[3] ?? null;
        $class = $entry[4] ?? $controller;

        // an invokable controller is registered as the class itself, as Route::get($uri, Invokable::class) does
        // a portal group has a controller namespace that Laravel puts in front of a class name given as a string; the backslash makes it absolute (a feature module is not under it)
        $route = Route::{$kind}($uri, $method === '__invoke' ? '\\' . ltrim($class, '\\') : [$class, $method]);

        if ($name !== null) {
            $route->name($name);
        }

        $options = $entry[5] ?? [];

        if (isset($options['middleware'])) {
            $route->middleware($options['middleware']);
        }

        foreach ($options['where'] ?? [] as $parameter => $pattern) {
            $route->where($parameter, $pattern);
        }
    }

    /**
     * A registry row is code that decides which routes exist: a typo must stop the application at registration (and in
     * PortalScreensRegistryTest), not silently register nothing, a 500, or a verb nobody meant.
     */
    private static function validate(string $screen, string $controller, array $entry): void
    {
        $fail = fn (string $why) => throw new InvalidArgumentException("portal_screens.{$screen}: {$why} " . json_encode($entry, JSON_PARTIAL_OUTPUT_ON_ERROR));

        $kind = $entry[0] ?? null;

        if (! is_string($kind) || ! in_array($kind, array_merge(self::VERBS, ['resource', 'group']), true)) {
            $fail('unknown route kind (lower-case get|post|put|patch|delete|resource|group)');
        }

        if ($kind === 'group') {
            if (count($entry) !== 3 || ! is_array($entry[1]) || ! is_array($entry[2]) || $entry[2] === []) {
                $fail("a group is ['group', attributes, entries]");
            }

            foreach (array_keys($entry[1]) as $attribute) {
                if (! in_array($attribute, self::GROUP_ATTRIBUTES, true)) {
                    $fail("unknown group attribute '{$attribute}'");
                }
            }

            return;
        }

        if (! isset($entry[1]) || ! is_string($entry[1]) || $entry[1] === '') {
            $fail('the uri must be a non-empty string');
        }

        if ($kind === 'resource') {
            if (count($entry) > 3 || (isset($entry[2]) && ! is_array($entry[2]))) {
                $fail("a resource is ['resource', uri, options]");
            }

            $options = $entry[2] ?? [];

            foreach (array_keys($options) as $option) {
                if (! in_array($option, self::RESOURCE_OPTIONS, true)) {
                    $fail("unknown resource option '{$option}'");
                }
            }

            if (isset($options['only'], $options['except'])) {
                $fail('only AND except');
            }

            foreach (['only', 'except'] as $narrow) {
                if (isset($options[$narrow]) && (! is_array($options[$narrow]) || $options[$narrow] === [])) {
                    $fail("{$narrow} must be a non-empty list");
                }

                foreach ((array) ($options[$narrow] ?? []) as $verb) {
                    if (! in_array($verb, self::RESOURCE_VERBS, true)) {
                        $fail("'{$verb}' is not a resource verb (" . implode(', ', self::RESOURCE_VERBS) . ')');
                    }
                }
            }

            $resourceClass = $options['controller'] ?? $controller;

            if (! is_string($resourceClass) || ! class_exists($resourceClass)) {
                // A route to a class that does not exist is a 500 waiting for its first visitor: refuse it at registration unless the
                // row says, in words, that the original route file had it that way (a finding to fix, not a feature).
                if (strlen(trim((string) ($options['known_missing_controller'] ?? ''))) < 30) {
                    self::missingController($screen, $resourceClass, $fail);
                }
            }

            if (isset($options['names']) && ! is_array($options['names']) && ! is_string($options['names'])) {
                $fail('names must be an array or a name prefix string');
            }

            if (isset($options['middleware']) && (! is_array($options['middleware']) || array_filter($options['middleware'], fn ($m) => ! is_string($m)))) {
                $fail('middleware must be a list of strings');
            }

            return;
        }

        $method = $entry[2] ?? null;
        $name = $entry[3] ?? null;
        $class = $entry[4] ?? $controller;

        $options = $entry[5] ?? [];

        if (count($entry) > 6 || ! is_string($method) || $method === '' || ($name !== null && ! is_string($name)) || ! is_string($class) || ! is_array($options)) {
            $fail('a route is [verb, uri, method, name|null, class|null, options?]');
        }

        foreach (array_keys($options) as $option) {
            if (! in_array($option, ['middleware', 'where', 'card'], true)) {
                $fail("unknown route option '{$option}' (middleware, where, card)");
            }
        }

        if (isset($options['middleware']) && (! is_array($options['middleware']) || array_filter($options['middleware'], fn ($m) => ! is_string($m)))) {
            $fail('route middleware must be a list of strings');
        }

        if (isset($options['where']) && (! is_array($options['where']) || array_filter($options['where'], fn ($w, $k) => ! is_string($w) || ! is_string($k), ARRAY_FILTER_USE_BOTH))) {
            $fail('route where must be [parameter => pattern]');
        }

        if (! class_exists($class)) {
            self::missingController($screen, $class, $fail);
        }

        // 'card' => <feature slug>: the data endpoint of a dashboard card that a FEATURE registers in PanelSlots 'dashboard.card'; the action
        // is not a method of the controller, and the URL answers 404 on a server without that feature (CachesDashboardEndpoints::callAction)
        if (! method_exists($class, $method) && ! (isset($options['card']) && is_string($options['card']) && $options['card'] !== '')) {
            $fail("{$class}::{$method}() does not exist");
        }
    }

    /** The class is not there: a typo when 'portal_screens.strict', otherwise a feature that is not installed (the row registers nothing). */
    private static function missingController(string $screen, mixed $class, \Closure $fail): void
    {
        if (config('portal_screens.strict', false) || ! is_string($class) || $class === '') {
            $fail("the controller {$class} does not exist");
        }

        throw new ControllerNotInstalled($class);
    }

    private static function registerResource(string $screen, string $controller, array $entry): void
    {
        [, $uri] = $entry;
        $options = $entry[2] ?? [];

        $narrows = isset($options['only']) || isset($options['except']);

        if ($narrows && trim((string) ($options['reason'] ?? '')) === '') {
            throw new InvalidArgumentException("portal_screens.{$screen}: the resource '{$uri}' narrows its verbs and gives no reason");
        }

        // A resource that keeps all seven verbs says so, and why: nobody should get create/store/destroy by leaving a line out.
        if (! $narrows && trim((string) ($options['all_verbs'] ?? '')) === '') {
            throw new InvalidArgumentException("portal_screens.{$screen}: the resource '{$uri}' keeps all its verbs without saying why ('all_verbs' => reason)");
        }

        $resource = Route::resource($uri, '\\' . ltrim($options['controller'] ?? $controller, '\\'));

        if (isset($options['only'])) {
            $resource->only($options['only']);
        }

        if (isset($options['except'])) {
            $resource->except($options['except']);
        }

        if (isset($options['names'])) {
            $resource->names($options['names']);
        }

        if (isset($options['middleware'])) {
            $resource->middleware($options['middleware']);
        }

        // registered now, in registry order, not when the pending object is destroyed
        $resource->register();
    }
}
