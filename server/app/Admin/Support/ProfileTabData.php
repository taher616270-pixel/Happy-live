<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/**
 * profile_tab_data: the DATA behind a tab of the panel's user profile, so a profile screen never queries a feature's tables itself. The feature that
 * owns the tab registers a loader under the tab's key; the tab's body asks for it when it is drawn and gets the returned variables. A tab nobody
 * registered has no data.
 *
 *   ProfileTabData::register('<tab key>', '<owner>', fn (User $user, Request $request): array => ['items' => ..., 'types' => ..., 'currentType' => ...]);
 *
 * Rules:
 *  - a key is registered once: another owner taking a registered key is a LogicException at boot; the same owner again (a provider booting
 *    twice in one process) replaces quietly;
 *  - the loader gets the profile's user and the request and returns the view variables of its tab; it must not keep state;
 *  - whether the admin may see the tab stays the view's own capability check (the button), exactly as before.
 */
final class ProfileTabData
{
    /** @var array<string,array{owner:string,load:Closure}> */
    private static array $loaders = [];

    public static function register(string $key, string $owner, Closure $load): void
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_.-]*$/D', $key)) {
            throw new \InvalidArgumentException("not a profile tab data key: {$key}");
        }
        if (isset(self::$loaders[$key]) && self::$loaders[$key]['owner'] !== $owner) {
            throw new \LogicException("profile tab data '{$key}' is already registered by '" . self::$loaders[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$loaders[$key] = ['owner' => $owner, 'load' => $load];
    }

    public static function has(string $key): bool
    {
        return isset(self::$loaders[$key]) && \App\Support\FeatureSwitch::ownerOn(self::$loaders[$key]['owner']);
    }

    /** @return array<string,mixed> the view variables of the tab; [] when nobody serves it */
    public static function load(string $key, User $user, Request $request): array
    {
        $loader = self::has($key) ? self::$loaders[$key] : null;

        return $loader === null ? [] : (array) ($loader['load'])($user, $request);
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return array_map(fn ($l) => $l['owner'], self::$loaders);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$loaders = [];
    }
}
