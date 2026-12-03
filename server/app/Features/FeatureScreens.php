<?php

namespace App\Features;

use App\Services\AppFeatureService;

/**
 * The feature -> screens registry (the config key feature_screens.features, composed at boot from every feature's panel_screens) and the two
 * questions every menu and route guard asks of it:
 *
 *   closedFeatureForPath()  the feature that owns this request path, when it is closed
 *   closedFeatureForUri()   the same for a menu item's uri
 *
 * Paths are reduced to a portal-relative form first (/<panel>/things,
 * /admin/things is "things"), after the same
 * hostile-input folding FeatureRouteGuard applies: percent-decoding, case,
 * backslashes, repeated slashes and dot segments.
 *
 * A feature is closed only when its app_features row says 0
 * (AppFeatureService::isEnable is open on a missing row, table or cache).
 */
class FeatureScreens
{
    /** The panels that carry screens: the platform admin (its prefix is configurable) and the panels the installed features registered. */
    private function portalPrefixes(): array
    {
        return array_values(array_unique(array_merge(
            [mb_strtolower((string) config('admin.route.prefix', 'admin')), 'admin'],
            array_map('mb_strtolower', \App\Http\Middleware\AuthenticateWeb::registeredSegments()),
        )));
    }

    /** @return array<string, array{app_feature: string, screens: list<string>}> */
    public function features(): array
    {
        return config('feature_screens.features', []);
    }

    public function isClosed(string $feature): bool
    {
        $slug = $this->features()[$feature]['app_feature'] ?? null;

        return $slug !== null && ! AppFeatureService::isEnable($slug);
    }

    /** The feature that owns this request path, closed or not. */
    public function featureForPath(string $path): ?string
    {
        return $this->featureForRelative($this->relativePath($path));
    }

    public function closedFeatureForPath(string $path): ?string
    {
        $feature = $this->featureForPath($path);

        return $feature !== null && $this->isClosed($feature) ? $feature : null;
    }

    /**
     * The feature that owns this menu uri,
     * when it is closed. A query string or fragment is not part of the screen:
     * '/things?x=1' is the things screen.
     */
    public function closedFeatureForUri(?string $uri): ?string
    {
        $uri = trim((string) $uri);

        if ($uri === '' || $uri === '#' || $uri === '*' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $uri)) {
            return null;
        }

        $relative = $this->relativeMenuPath($uri);

        $feature = $this->featureForRelative($relative);

        return $feature !== null && $this->isClosed($feature) ? $feature : null;
    }

    /**
     * A menu uri whose QUERY selects a closed feature's content ('/rewards?type=thing'
     * while that feature is closed) keeps its screen - the screen also serves other
     * things - but loses that parameter, so the link opens what is still open.
     * Anything else comes back unchanged.
     */
    public function withoutClosedParameters(string $uri): string
    {
        $query = parse_url($uri, PHP_URL_QUERY);

        if ($query === null || $query === false || $query === '') {
            return $uri;
        }

        parse_str($query, $params);
        $relative = $this->relativeMenuPath($uri);

        foreach ($this->closedParameterRules($relative) as $rule) {
            if ($this->selects($params[$rule['param']] ?? null, $rule['value'])) {
                unset($params[$rule['param']]);
            }
        }

        $path = (string) parse_url($uri, PHP_URL_PATH);
        $fragment = parse_url($uri, PHP_URL_FRAGMENT);

        return $path . ($params === [] ? '' : '?' . http_build_query($params)) . ($fragment ? '#' . $fragment : '');
    }

    /**
     * The closed feature a request's own query asks for,
     * or null. Explicit parameters only: a screen that merely DEFAULTS to a closed
     * feature's content chooses an open one instead (see openOptions()).
     *
     * @param  array<string, mixed>  $query
     */
    public function closedFeatureForQuery(string $path, array $query): ?string
    {
        foreach ($this->closedParameterRules($this->relativePath($path)) as $rule) {
            $given = $query[$rule['param']] ?? null;

            if ($this->selects($given, $rule['value']) || $this->isForeignValue($given, $rule['known'])) {
                return $rule['feature'];
            }
        }

        return null;
    }

    /**
     * The closed feature a panel action or model belongs to: the
     * _handle_action_ executor runs `_action` (a class) on `_model` (a class), and
     * every screen of a closed feature has its buttons and its generic Delete.
     * Names arrive as the vendor reads them: backslashes written as underscores.
     * PHP resolves a class name without regard to case ('App_Models_allthing' is
     * AllThing), so both sides are compared folded to lower case.
     */
    public function closedFeatureForAction(mixed $action, mixed $model): ?string
    {
        $action = $this->className($action);
        $model = $this->className($model);

        foreach ($this->features() as $feature => $definition) {
            $owns = ($action !== '' && in_array($action, array_map($this->className(...), $definition['actions'] ?? []), true))
                || ($model !== '' && in_array($model, array_map($this->className(...), $definition['models'] ?? []), true));

            if ($owns && $this->isClosed($feature)) {
                return $feature;
            }
        }

        return null;
    }

    /** 'App_Models_AllThing', '\\app\\models\\allthing' -> 'app\\models\\allthing' (what PHP treats as one class) */
    private function className(mixed $name): string
    {
        if (! is_string($name)) {
            return '';
        }

        $name = str_replace('_', chr(92), $name);
        $name = preg_replace('/\\\\+/', chr(92), $name) ?? '';

        return mb_strtolower(trim(trim($name), chr(92)));
    }

    /**
     * Whether a request / menu parameter asks for this value the way the column
     * compares it: case-insensitive, surrounding blanks ignored, and an array
     *  asks for it when any element does.
     */
    private function selects(mixed $given, string $value): bool
    {
        if (is_array($given)) {
            foreach ($given as $each) {
                if ($this->selects($each, $value)) {
                    return true;
                }
            }

            return false;
        }

        return is_string($given) && mb_strtolower(trim($given)) === mb_strtolower($value);
    }

    /**
     * The feature that owns this controller through a portal_only screen (feature_screens.portal_controllers), when it is closed.
     * A portal's own generic paths cannot name a feature, so these screens close by the matched route's controller.
     */
    public function closedFeatureForController(?string $class): ?string
    {
        if ($class === null || $class === '') {
            return null;
        }
        $class = ltrim($class, '\\');

        foreach ($this->features() as $feature => $definition) {
            foreach ((array) ($definition['portal_controllers'] ?? []) as $owned) {
                if (ltrim((string) $owned, '\\') === $class) {
                    return $this->isClosed($feature) ? $feature : null;
                }
            }
        }

        return null;
    }

    /** The feature that owns a ROUTE's registered uri ('admin/ovip/{ovip}'), when it is closed. */
    public function closedFeatureForRouteUri(string $routeUri): ?string
    {
        $feature = $this->featureForRelative($this->relativePath($routeUri));

        return $feature !== null && $this->isClosed($feature) ? $feature : null;
    }

    /**
     * The options of a choice (reward types, say) that are still open, in their
     * order: ['a' => 'x', 'b' => 'y', 'c' => null] drops a while
     * x is closed.
     *
     * @param  array<string, string|null>  $optionToFeature
     * @return list<string>
     */
    public function openOptions(array $optionToFeature): array
    {
        $open = [];

        foreach ($optionToFeature as $option => $feature) {
            if ($feature === null || ! $this->isClosed($feature)) {
                $open[] = (string) $option;
            }
        }

        return $open;
    }

    /**
     * With a closed feature in play, a parameter that is present but is not one of
     * the values the screen knows, byte for byte, is refused: 'ｖｉｐ' or 'víp' is
     * not 'a' to PHP but is to the column's collation. null: the rule lists none.
     *
     * @param  list<string>|null  $known
     */
    private function isForeignValue(mixed $given, ?array $known): bool
    {
        if ($known === null || $given === null) {
            return false;
        }

        foreach (is_array($given) ? $given : [$given] as $each) {
            if (is_array($each) || ! is_string($each) || ! in_array($each, $known, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{feature: string, param: string, value: string, known: ?list<string>}> rules of CLOSED features for this relative screen */
    private function closedParameterRules(string $relative): array
    {
        $rules = [];

        foreach ($this->features() as $feature => $definition) {
            foreach ($definition['parameters'] ?? [] as $rule) {
                $screen = mb_strtolower($rule['screen']);

                if (($relative === $screen || str_starts_with($relative, $screen . '/')) && $this->isClosed($feature)) {
                    $rules[] = ['feature' => $feature, 'param' => $rule['param'], 'value' => $rule['value'], 'known' => $rule['known'] ?? null];
                }
            }
        }

        return $rules;
    }

    /** '/rewards?type=thing#x' or 'admin/rewards' -> 'rewards' (portal prefix, query and fragment dropped) */
    private function relativeMenuPath(string $uri): string
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $relative = $this->normalize($path);

        foreach ($this->portalPrefixes() as $prefix) {
            if ($relative === $prefix) {
                return '';
            }

            if (str_starts_with($relative, $prefix . '/')) {
                return substr($relative, strlen($prefix) + 1);
            }
        }

        return $relative;
    }

    /**
     * A menu tree (Admin::menu() shape: uri, children) without the screens of
     * closed features, and without a branch whose every child went.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function pruneMenuTree(array $items): array
    {
        $kept = [];

        foreach ($items as $item) {
            if ($this->closedFeatureForUri($item['uri'] ?? null) !== null) {
                continue;
            }

            if (! empty($item['children'])) {
                $item['children'] = $this->pruneMenuTree($item['children']);

                if ($item['children'] === [] && $this->closedFeatureForUri($item['uri'] ?? null) === null && $this->isOnlyAParent($item)) {
                    continue;
                }
            }

            $kept[] = $item;
        }

        return $kept;
    }

    /** A branch that exists only to hold children has no screen of its own to keep. */
    private function isOnlyAParent(array $item): bool
    {
        $uri = trim((string) ($item['uri'] ?? ''));

        return $uri === '' || $uri === '#';
    }

    private function featureForRelative(string $relative): ?string
    {
        if ($relative === '') {
            return null;
        }

        foreach ($this->features() as $feature => $definition) {
            foreach ($definition['screens'] ?? [] as $screen) {
                $screen = mb_strtolower($screen);

                if ($relative === $screen || str_starts_with($relative, $screen . '/')) {
                    return $feature;
                }
            }
        }

        return null;
    }

    /** "/admin/things/3" -> "things/3"; null-ish paths that are not a panel -> "". */
    private function relativePath(string $path): string
    {
        $path = $this->normalize($this->decodeDeep($path));

        foreach ($this->portalPrefixes() as $prefix) {
            if (str_starts_with($path, $prefix . '/')) {
                return substr($path, strlen($prefix) + 1);
            }
        }

        return '';
    }

    private function decodeDeep(string $path): string
    {
        for ($i = 0; $i < 3; $i++) {
            $decoded = rawurldecode($path);

            if ($decoded === $path) {
                break;
            }

            $path = $decoded;
        }

        return $path;
    }

    private function normalize(string $path): string
    {
        $path = mb_strtolower(trim($path));
        $path = preg_replace('/[\x00-\x1f\x7f]/u', '', $path) ?? '';
        $path = str_replace(chr(92), '/', $path);
        $path = preg_replace('#/+#', '/', $path) ?? '';

        $segments = [];

        foreach (explode('/', trim($path, '/')) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);
                continue;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }
}
