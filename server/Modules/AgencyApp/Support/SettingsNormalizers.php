<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use Closure;
use Illuminate\Http\Request;

/**
 * settings_normalizers: how a FEATURE makes sure a setting it owns is normalised at the door of the generic settings form, so a
 * value that is not one of its allowed ones is stored as the feature's default instead of being trusted.
 *
 *   SettingsNormalizers::register(AgencyTargetPeriod::SETTING_KEY, 'agencies', fn ($value) => TargetPeriod::normalize($value, TargetPeriod::MONTHLY));
 *
 * apply() rewrites, in the request, the value of every registered key the request carries (a key it does not carry is left
 * absent). It decides nothing about WHO may save: the form's own permission and the protected-key guards still run after it.
 * A key is registered once: another owner taking it is a LogicException at boot, the same owner again replaces quietly.
 */
final class SettingsNormalizers
{
    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $normalizers = [];

    /** @param Closure(mixed): mixed $fn */
    public static function register(string $key, string $owner, Closure $fn): void
    {
        if (isset(self::$normalizers[$key]) && self::$normalizers[$key]['owner'] !== $owner) {
            throw new \LogicException("settings normalizer '{$key}' is already registered by '" . self::$normalizers[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$normalizers[$key] = ['owner' => $owner, 'fn' => $fn];
    }

    public static function apply(Request $request): void
    {
        foreach (self::$normalizers as $key => $entry) {
            if ($request->has($key)) {
                $request->merge([$key => ($entry['fn'])($request->input($key))]);
            }
        }
    }

    /** tests only */
    public static function flush(): void
    {
        self::$normalizers = [];
    }
}
