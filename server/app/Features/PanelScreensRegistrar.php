<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Log;

/**
 * The `panel_screens` slot of feature.json becomes live registry rows.
 *
 * A feature that is ENABLED (FeatureRegistry reads only the modules that modules_statuses.json switches on) declares
 * its panel screens in feature.json and this class adds them, at boot, to the two registries the base already reads:
 *
 *   config/portal_screens.php   the routes each portal serves (App\Support\Routing\PortalScreens turns the rows into
 *                               routes, with the same grammar, validation and verb rules it applies to its own rows)
 *   config key feature_screens.features  what closes with the feature: the paths, actions, models and controllers
 *                               FeatureScreenGuard / FeatureScreens refuse and hide when the app_features switch is 0
 *
 * A feature that is not installed or not enabled contributes nothing: its URLs are 404, as on a server that never had it.
 *
 * One slot item (`id, path, controller, scope`, plus the registry fields):
 *
 *   id          registry key; must be unique across the base rows and every feature
 *   path        portal-relative screen path - what feature_screens matches requests and menu uris against
 *   controller  the screen's controller class
 *   scope       global|tenant|position|a portal a feature declares
 *   portals     optional: portal => the route entries of config/portal_screens.php, byte for byte the same grammar
 *   actions     optional: grid / tool action classes of the screen (the _handle_action_ executor)
 *   models      optional: models whose generic Delete belongs to the screen
 *   parameters  optional: [['screen','param','value','known'?]] - a query parameter that selects this feature's content
 *   guard_paths optional: more portal-relative paths that close with the feature although the item registers no route for them
 *               (a route the base still serves, such as a button's POST)
 *   portal_only optional true: a screen of ONE feature portal whose paths are the portal's own generic ones
 * , which the same name also carries in other portals and in the platform admin. It is
 *               registered in portal_screens like any other row, but it has NO `path` / `guard_paths` (a generic path would close the
 *               base's screen of that name), and it closes with the feature by CONTROLLER: feature_screens.portal_controllers, read by
 *               FeatureScreenGuard on the matched route. `scope` must be that portal. Every class must be under Modules\<Module>\.
 *   legacy      optional true: the classes still live outside Modules\<Module>\ (an old screen being moved); otherwise
 *               every class named by the item must be under Modules\<Module>\ (contract review C4)
 *
 * One broken feature never takes the rest down: a feature with any problem in any of its items registers NONE of its
 * screens and lands in failed() with the reasons, like FeatureRegistry::failed().
 */
final class PanelScreensRegistrar
{
    private const ITEM_KEYS = ['id', 'path', 'controller', 'scope', 'portals', 'actions', 'models', 'parameters', 'legacy', 'guard_paths', 'portal_only', 'narrow'];

    private const CLASS_PATTERN = '/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D';

    /** @var array<string, string> slug => reasons */
    private array $failed = [];

    private readonly FeaturePortals $vocabulary;

    public function __construct(private readonly FeatureRegistry $registry, ?FeaturePortals $vocabulary = null, private readonly ?string $loggedDir = null)
    {
        $this->vocabulary = $vocabulary ?? new FeaturePortals();
    }

    /** the ids of the manifest's screens that wait for a portal no installed feature provides @return list<string> */
    public function awaiting(array $screens): array
    {
        $ids = [];
        foreach ($screens as $s) {
            if (is_array($s) && is_string($s['id'] ?? null) && $this->vocabulary->awaitsPortal($s)) {
                $ids[] = $s['id'];
            }
        }

        return $ids;
    }

    /**
     * U1: what the enabled features declared in `narrow`, screen id => 'none' | {model, column}. A screen that declared nothing is absent.
     *
     * @return array<string, array{model:string,column:string}|'none'>
     */
    public function narrowing(): array
    {
        $out = [];
        $all = $this->registry->all();
        foreach ($this->registry->order() as $slug) {
            $items = $all[$slug]['slots']['panel_screens'] ?? [];
            foreach (is_array($items) ? $items : [] as $item) {
                $read = is_array($item) && is_string($item['id'] ?? null) && array_key_exists('narrow', $item) ? PanelScreenNarrow::read($item['narrow']) : null;
                if ($read !== null) {
                    $out[$item['id']] ??= $read;
                }
            }
        }

        return $out;
    }

    /** @return array<string, string> slug => why none of the feature's screens were registered */
    public function failed(): array
    {
        return $this->failed;
    }

    /** Adds the rows of every enabled feature to the config registries. Calling it twice changes nothing. */
    public function apply(Repository $config): void
    {
        $composed = $this->compose(
            (array) $config->get('portal_screens.screens', []),
            (array) $config->get('feature_screens.features', []),
        );

        $config->set('portal_screens.screens', $composed['screens']);
        $config->set('feature_screens.features', $composed['features']);

        $this->logDropped();
    }

    /**
     * A feature dropped by compose() loses ALL its portal routes: that is never silent (LOG_LEVEL is error on every server). The line is written
     * once for the same dropped set (a marker file of its hash), not with every request.
     */
    private function logDropped(): void
    {
        if ($this->failed === []) {
            return;
        }
        $marker = ($this->loggedDir ?? storage_path('framework')) . '/panel-screens-dropped-' . md5((string) json_encode($this->failed)) . '.logged';
        if (is_file($marker)) {
            return;
        }
        foreach ($this->failed as $slug => $why) {
            Log::error("panel screens of feature '{$slug}' were NOT registered: {$why}");
        }
        @touch($marker);
    }

    /**
     * What compose() would drop, read against the base's own rows (config/portal_screens.php as it is on disk (the application's own folder), not the live config that already holds
     * the composed rows): the checks (feature:cache --strict, feature:validate, feature:contract) refuse a feature compose() drops for ANY reason
     * (an id the base or another feature already has, a bad item), with the reason compose() gives, never a second copy of its logic.
     *
     * @return array<string, string> slug => why none of the feature's screens are registered
     */
    public function conflicts(): array
    {
        $base = (array) ((array) (include dirname(__DIR__, 2) . '/config/portal_screens.php'))['screens'];
        $this->compose($base, []);

        return $this->failed;
    }

    /**
     * @param  array<string, array>  $screens   portal_screens.screens
     * @param  array<string, array>  $features  feature_screens.features
     * @return array{screens: array<string, array>, features: array<string, array>}
     */
    public function compose(array $screens, array $features): array
    {
        $this->failed = [];
        $all = $this->registry->all();
        $owner = [];

        foreach ($this->registry->order() as $slug) {
            $manifest = $all[$slug] ?? null;
            $items = $manifest['slots']['panel_screens'] ?? [];

            if (! is_array($manifest) || $items === []) {
                continue;
            }
            // a screen of a portal no installed feature provides is not registered (no route: 404) until the portal is there
            if (array_is_list($items)) {
                $items = array_values(array_filter($items, fn ($i) => ! (is_array($i) && $this->vocabulary->awaitsPortal($i))));
                if ($items === []) {
                    continue;
                }
            }

            $module = (string) ($manifest['module'] ?? '');
            $problems = $this->problems($items, $module);
            $rows = [];

            if ($problems === []) {
                foreach ($items as $item) {
                    $row = ['controller' => self::absolute($item['controller']), 'portals' => self::absolutePortals($item['portals'] ?? [])];
                    $taken = $screens[$item['id']] ?? null;

                    if ($taken !== null && $taken !== $row) {
                        $problems[] = isset($owner[$item['id']])
                            ? "screen id '{$item['id']}' is declared by both '{$owner[$item['id']]}' and '{$slug}'"
                            : "screen id '{$item['id']}' is already a screen of the base, and '{$slug}' declares it too";
                    }
                    if (isset($rows[$item['id']])) {
                        $problems[] = "id '{$item['id']}' appears twice";
                    }
                    $rows[$item['id']] = $row;
                }
            }

            if ($problems !== []) {
                $this->failed[$slug] = implode('; ', $problems);

                continue;
            }

            foreach ($rows as $id => $row) {
                $screens[$id] = $row;
                $owner[$id] = $slug;
            }

            $features[$slug] = $this->guardEntry($features[$slug] ?? [], $manifest, $items);
        }

        return ['screens' => $screens, 'features' => $features];
    }

    /**
     * Static checks of a feature's `panel_screens` list (also what feature:validate can call).
     *
     * @return list<string>
     */
    public function problems(mixed $items, string $module): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            return ['panel_screens must be a list'];
        }

        $p = [];
        $prefix = $module === '' ? null : 'Modules\\' . $module . '\\';

        foreach ($items as $i => $item) {
            $at = "panel_screens.{$i}";

            if (! is_array($item)) {
                $p[] = "{$at}: each item must be an object";

                continue;
            }

            foreach (array_diff(array_keys($item), self::ITEM_KEYS) as $extra) {
                $p[] = "{$at}: unknown key '{$extra}'";
            }

            if (! is_string($item['id'] ?? null) || ! preg_match('/^[a-z][a-z0-9_-]*$/D', $item['id'])) {
                $p[] = "{$at}.id: lowercase letters, digits, - and _";
            }
            if (! $this->vocabulary->isScope($item['scope'] ?? null)) {
                $p[] = "{$at}.scope: global, or the name of a portal (lowercase letters, digits and _)";
            }
            $portalOnly = ($item['portal_only'] ?? false) === true;
            if (array_key_exists('portal_only', $item) && $item['portal_only'] !== true) {
                $p[] = "{$at}.portal_only: only true is allowed";
            }
            if ($portalOnly) {
                if (array_key_exists('legacy', $item)) {
                    $p[] = "{$at}: a portal_only screen cannot be legacy (every class must be under the module)";
                }
                if (array_key_exists('path', $item) || array_key_exists('guard_paths', $item)) {
                    $p[] = "{$at}: a portal_only screen has no path and no guard_paths (it closes by controller)";
                }
                $portalKeys = is_array($item['portals'] ?? null) ? array_keys($item['portals']) : [];
                if (count($portalKeys) !== 1 || ! FeaturePortals::isName($portalKeys[0])) {
                    $p[] = "{$at}.portals: a portal_only screen names exactly one portal a feature provides";
                } elseif (($item['scope'] ?? null) !== $portalKeys[0]) {
                    $p[] = "{$at}.scope: a portal_only screen's scope is its portal ('" . $portalKeys[0] . "')";
                }
            } elseif (! $this->isPath($item['path'] ?? null)) {
                $p[] = "{$at}.path: a portal-relative path of letters, digits, - _ / and {parameters}, no dots";
            }
            foreach ((array) ($item['guard_paths'] ?? []) as $g) {
                if (! $this->isPath($g)) {
                    $p[] = "{$at}.guard_paths: each a portal-relative path of letters, digits, - _ / and {parameters}, no dots";
                    break;
                }
            }
            if (isset($item['guard_paths']) && (! is_array($item['guard_paths']) || ! array_is_list($item['guard_paths']))) {
                $p[] = "{$at}.guard_paths: a list";
            }
            if (array_key_exists('legacy', $item) && $item['legacy'] !== true) {
                $p[] = "{$at}.legacy: only true is allowed";
            }

            $legacy = ($item['legacy'] ?? false) === true;
            $classes = $this->classesOf($item, $p, $at);

            foreach ($classes as $class) {
                if (! preg_match(self::CLASS_PATTERN, $class)) {
                    $p[] = "{$at}: '{$class}' is not a class name";
                } elseif (! $legacy && ($prefix === null || ! str_starts_with(ltrim($class, '\\'), $prefix))) {
                    $p[] = "{$at}: class '{$class}' must be under " . ($prefix ?? 'Modules\\<Module>\\') . ' (or mark the item legacy:true)';
                }
            }

            $p = array_merge($p, $this->parameterProblems($item['parameters'] ?? [], $at));

            if (array_key_exists('narrow', $item)) {
                foreach (PanelScreenNarrow::problems($item['narrow']) as $why) {
                    $p[] = "{$at}.narrow: {$why}";
                }
            }
        }

        return $p;
    }

    /**
     * A class named in a registry row reaches the router as a string, and a portal's route group has a namespace
     * (config admin.route.namespace) that Laravel puts in front of every class that does not start with it or with a
     * backslash: 'Modules\Example\...' would become 'App\Admin\Controllers\Modules\Example\...'. The leading
     * backslash makes it absolute. Only a resource goes to the router as a string; a plain route is [$class, $method], which Laravel
     * does not prefix. (The feature_screens lists keep the plain name: they are compared with route actions.)
     */
    private static function absolute(string $class): string
    {
        return '\\' . ltrim($class, '\\');
    }

    /** @param array<string, list<mixed>> $portals */
    private static function absolutePortals(array $portals): array
    {
        foreach ($portals as $portal => $entries) {
            $portals[$portal] = self::absoluteEntries($entries);
        }

        return $portals;
    }

    /** @param list<mixed> $entries */
    private static function absoluteEntries(array $entries): array
    {
        foreach ($entries as $n => $entry) {
            $kind = $entry[0] ?? null;

            if ($kind === 'group' && is_array($entry[2] ?? null)) {
                $entries[$n][2] = self::absoluteEntries($entry[2]);
            } elseif ($kind === 'resource' && isset($entry[2]['controller'])) {
                $entries[$n][2]['controller'] = self::absolute((string) $entry[2]['controller']);
            }
        }

        return $entries;
    }

    private function isPath(mixed $path): bool
    {
        return is_string($path) && $path !== ''
            && preg_match('#^[A-Za-z0-9_{}-]+(/[A-Za-z0-9_{}-]+)*$#D', $path) === 1;
    }

    /**
     * Every class the item names: its controller, the controller of a route entry or resource, its actions and models.
     *
     * @return list<string>
     */
    private function classesOf(array $item, array &$p, string $at): array
    {
        $classes = [];

        if (! is_string($item['controller'] ?? null)) {
            $p[] = "{$at}.controller: a class name";
        } else {
            $classes[] = $item['controller'];
        }

        foreach (['actions', 'models'] as $key) {
            $list = $item[$key] ?? [];
            if (! is_array($list) || ! array_is_list($list) || array_filter($list, fn ($c) => ! is_string($c))) {
                $p[] = "{$at}.{$key}: a list of class names";

                continue;
            }
            array_push($classes, ...$list);
        }

        $portals = $item['portals'] ?? [];
        if (! is_array($portals)) {
            $p[] = "{$at}.portals: an object portal => route entries";

            return $classes;
        }

        foreach ($portals as $portal => $entries) {
            if (! FeaturePortals::isName($portal)) {
                $p[] = "{$at}.portals.{$portal}: a portal is named with lowercase letters, digits and _";

                continue;
            }
            if (! is_array($entries) || ! array_is_list($entries) || $entries === []) {
                $p[] = "{$at}.portals.{$portal}: a non-empty list of route entries";

                continue;
            }
            $this->entryClasses($entries, $classes, $p, "{$at}.portals.{$portal}");
        }

        return $classes;
    }

    /** @param list<mixed> $entries */
    private function entryClasses(array $entries, array &$classes, array &$p, string $at): void
    {
        foreach ($entries as $n => $entry) {
            if (! is_array($entry)) {
                $p[] = "{$at}.{$n}: an entry is a list";

                continue;
            }

            $kind = $entry[0] ?? null;

            if ($kind === 'group') {
                if (is_array($entry[2] ?? null)) {
                    $this->entryClasses($entry[2], $classes, $p, "{$at}.{$n}");
                }
            } elseif ($kind === 'resource') {
                if (isset($entry[2]['controller'])) {
                    $classes[] = (string) $entry[2]['controller'];
                }
            } elseif (isset($entry[4])) {
                $classes[] = (string) $entry[4];
            }
        }
    }

    private function parameterProblems(mixed $parameters, string $at): array
    {
        if (! is_array($parameters) || ! array_is_list($parameters)) {
            return ["{$at}.parameters: a list"];
        }

        $p = [];
        foreach ($parameters as $j => $rule) {
            if (! is_array($rule) || array_diff(array_keys($rule), ['screen', 'param', 'value', 'known']) !== []
                || ! is_string($rule['screen'] ?? null) || ! is_string($rule['param'] ?? null) || ! is_string($rule['value'] ?? null)
                || (isset($rule['known']) && (! is_array($rule['known']) || array_filter($rule['known'], fn ($k) => ! is_string($k))))) {
                $p[] = "{$at}.parameters.{$j}: [screen, param, value, known?] of strings";
            }
        }

        return $p;
    }

    /** The feature_screens entry the items add to (or start) the feature's, as a union that keeps the existing order. */
    private function guardEntry(array $entry, array $manifest, array $items): array
    {
        $switch = $manifest['app_switch'] ?? null;
        if (is_string($switch) && $switch !== '' && ! isset($entry['app_feature'])) {
            $entry['app_feature'] = $switch;
        }

        $merge = function (string $key, array $more) use (&$entry) {
            $more = array_values(array_filter($more, fn ($v) => $v !== null));
            $entry[$key] = $more === [] && ! isset($entry[$key])
                ? null
                : array_values(array_unique(array_merge($entry[$key] ?? [], $more), SORT_REGULAR));
            if ($entry[$key] === null) {
                unset($entry[$key]);
            }
        };

        $paths = array_values(array_filter($items, fn ($i) => ! ($i['portal_only'] ?? false)));
        $merge('screens', array_merge(array_column($paths, 'path'), ...array_map(fn ($i) => array_values((array) ($i['guard_paths'] ?? [])), $paths)));
        $merge('actions', array_merge(...array_map(fn ($i) => $i['actions'] ?? [], $items)));
        $merge('models', array_merge(...array_map(fn ($i) => $i['models'] ?? [], $items)));
        $merge('parameters', array_merge(...array_map(fn ($i) => $i['parameters'] ?? [], $items)));
        $merge('controllers', array_merge(...array_map(fn ($i) => $this->controllersOf($i), $paths)));
        // a portal_only screen closes by its controller: its generic paths are not this feature's to close
        $merge('portal_controllers', array_merge(...array_map(fn ($i) => $this->controllersOf($i), array_values(array_filter($items, fn ($i) => ($i['portal_only'] ?? false) === true)))));

        // a feature whose screens are all portal_only has no path to close by; the key stays (every reader indexes it)
        $entry['screens'] ??= [];

        return $entry;
    }

    /** @return list<string> the screen's controller and the ones its route entries name */
    private function controllersOf(array $item): array
    {
        $p = [];
        $classes = [$item['controller']];
        foreach ($item['portals'] ?? [] as $entries) {
            $this->entryClasses($entries, $classes, $p, '');
        }

        return array_values(array_unique($classes));
    }
}
