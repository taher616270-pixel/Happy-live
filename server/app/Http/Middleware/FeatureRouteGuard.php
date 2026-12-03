<?php

namespace App\Http\Middleware;

use App\Helpers\CacheHelper;
use App\Helpers\Common;
use App\Services\AppFeatureService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Central feature/module gate.
 *
 * The panel feature cards close a feature in TWO independent layers and the
 * API only ever honoured one of them:
 *
 *   - app_features.status  -> read by AppFeatureService::isEnable, already
 *     enforced per-route by the 'appFeatureEnable' alias (294 routes).
 *   - settings.<key>       -> read by the mobile app (VersionController::
 *     getSettingsArray, served out of the 'all_settings' cache). Flipping one
 *     of these OFF only hid the icon in the app. Every route behind it stayed
 *     callable by anyone who knew the path or unpacked the APK.
 *
 * Only two of the settings switches are mirrored into an app_features row
 * (AppFeatureController::LINKED_FEATURES), so every other settings switch --
 * a feature's *_enabled / *_status / enable_* flag --
 * had no API gate at all beyond a couple of bespoke middlewares that someone
 * had to remember to attach. This guard is the "remember for you" layer: it
 * hangs off the whole 'api' group once and resolves the owning feature from a
 * single map instead of a per-controller condition.
 *
 * STORE: this reads the settings TABLE (via the 'all_settings' cache that
 * SettingObserver::saved flushes on every write) and the app_features TABLE.
 * It deliberately does NOT read settings.json / the settings() helper
 * (App\Classes\AppSetting) -- a different store the feature cards never write.
 *
 * SAFE DEFAULT IS INVERTED HERE (on purpose). "Feature not mentioned" means
 * OPEN, not closed: the live installs predate most of these rows, and a
 * closed-by-default gate would black out working features on the production
 * clients the moment this deploys. A feature is refused ONLY when its row
 * exists AND says 0. Missing row, missing table, dead cache, thrown exception
 * -> the request is allowed through.
 */
class FeatureRouteGuard
{
    // The routes a feature owns and the layers that can close it are registered by the feature itself (App\Support\FeatureRegistrations::guard,
    // from its provider): an unregistered route is not feature-owned and is allowed. A feature is closed when ANY of its layers says 0 --
    // exactly how the panel card renders its own state (AppFeatureController::index: $settingEnabled && $feature->status).

    public function handle(Request $request, Closure $next): Response
    {
        $feature = $this->resolveFeature($request);

        if ($feature !== null && !$this->isOpen($feature)) {
            $message = __('This feature has not been activated for you');

            if ($request->is('api/*') || $request->expectsJson()) {
                return Common::apiResponse(false, $message, null, 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }

    /**
     * Which feature owns this request, or null when the route is not
     * feature-owned (-> allowed).
     *
     * Two independent lookups, and a hit on EITHER one counts. The primary
     * lookup uses $request->route()->uri() -- the pattern the router itself
     * registered ('api/<feature>/claim/{reward}'). That string is produced by
     * the framework, never by the client, so no amount of percent-encoding or
     * case juggling in the request line can change it. The secondary lookup
     * re-derives a feature from the raw path, aggressively normalized, so a
     * request that reaches here without a bound route object is still classified.
     *
     * Precedent this closes: /admin/auth/user%73/7 routed to the same action as
     * /admin/auth/users/7 while every string-matching guard saw the still-encoded
     * path and waved it through (see AdminRbacGuard::relativePath).
     */
    private function resolveFeature(Request $request): ?string
    {
        $candidates = [];

        $route = $request->route();
        if ($route !== null && method_exists($route, 'uri')) {
            $candidates[] = $this->normalize($route->uri());
        }

        $candidates[] = $this->normalize($this->decodeDeep($request->path()));

        foreach ($candidates as $path) {
            if ($path === '') {
                continue;
            }

            foreach (\App\Support\FeatureRegistrations::routePrefixes() as $prefix => $feature) {
                if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                    return $feature;
                }
            }
        }

        return null;
    }

    /**
     * Percent-decode repeatedly. Laravel decodes once, so a double-encoded path
     * cannot reach a controller anyway; decoding further here can only ever
     * WIDEN what this guard recognizes as feature-owned, never narrow it.
     */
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

    /**
     * Case-fold, drop NUL/control bytes, collapse repeated and backslash
     * separators, drop dot segments, strip surrounding slashes. Anything that
     * resolves to the same controller must normalize to the same string.
     */
    private function normalize(string $path): string
    {
        $path = mb_strtolower(trim($path));
        $path = preg_replace('/[\x00-\x1f\x7f]/u', '', $path) ?? '';
        $path = str_replace(chr(92), "/", $path);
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

    /**
     * Open unless a layer explicitly says 0. Every unknown/absent/erroring
     * condition returns true -- see the class docblock on the inverted default.
     */
    private function isOpen(string $feature): bool
    {
        $layers = \App\Support\FeatureRegistrations::guardLayers()[$feature] ?? null;
        if ($layers === null) {
            return true;
        }

        if (isset($layers['setting']) && $this->settingIsExplicitlyOff($layers['setting'])) {
            return false;
        }

        // AppFeatureService::isEnable is already missing-row-open and
        // exception-open, and its rememberForever cache is flushed by the
        // AppFeature model saved()/deleted() hooks.
        if (isset($layers['app_feature']) && !AppFeatureService::isEnable($layers['app_feature'])) {
            return false;
        }

        return true;
    }

    /**
     * True ONLY when the settings row exists and holds a falsey value.
     *
     * Read through CacheHelper::cacheSettings() ('all_settings'), the same cache
     * VersionController serves the app from and which SettingObserver
     * saved()/deleted() flushes on every settings write -- so a panel toggle
     * takes effect immediately, with no cache key of our own to invalidate.
     * Reading the bare per-key cache instead would have been unsafe:
     * a feature's middleware caches its enable switch with a default of 0, so
     * writing our own open-by-default value under that key would silently flip
     * that middleware from closed to open on installs missing the row.
     */
    private function settingIsExplicitlyOff(string $key): bool
    {
        try {
            $settings = CacheHelper::cacheSettings();
        } catch (\Throwable $e) {
            return false;
        }

        $value = null;
        $found = false;

        foreach ($settings ?? [] as $setting) {
            $settingKey = is_array($setting) ? ($setting['key'] ?? null) : ($setting->key ?? null);

            if ($settingKey !== null && mb_strtolower(trim((string) $settingKey)) === $key) {
                $value = is_array($setting) ? ($setting['value'] ?? null) : ($setting->value ?? null);
                $found = true;
                break;
            }
        }

        if (!$found || $value === null) {
            return false;
        }

        $value = trim((string) $value);

        return $value === '0'
            || in_array(mb_strtolower($value), ['false', 'off', 'no'], true);
    }
}
