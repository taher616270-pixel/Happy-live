<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * version_payload: how a FEATURE adds its part to the cold-start check (POST api/config/app-check) without VersionController
 * naming the feature.
 *
 *   VersionPayload::register('combo', 'owner', fn (): array => ComboSettings::payload());
 *
 * and the controller, which owns the shape of its response:
 *
 *   'some_key' => VersionPayload::value('some_key', (object) []),
 *
 * Rules (the same as UserPayload):
 *  - the DEFAULT is the controller's, written at the call site; it is returned only when NO feature registered the key (the feature
 *    is not installed), never as a fallback for a failure;
 *  - a key is registered once: another owner taking a registered key is a LogicException at boot; the same owner again (a provider
 *    booting twice in one process) replaces quietly;
 *  - the closure's exception reaches the caller; its return value is used as is, `null` and `[]` included;
 *  - the closure keeps no state: the worker lives for thousands of requests, and app-check is the hottest endpoint there is, so a
 *    closure reads what it needs once per call and nothing more.
 */
final class VersionPayload
{
    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $parts = [];

    /** @param Closure(): mixed $fn */
    public static function register(string $key, string $owner, Closure $fn): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)?$/D', $key)) {
            throw new \InvalidArgumentException("not a version payload key: {$key}");
        }
        if (isset(self::$parts[$key]) && self::$parts[$key]['owner'] !== $owner) {
            throw new \LogicException("version payload '{$key}' is already registered by '" . self::$parts[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$parts[$key] = ['owner' => $owner, 'fn' => $fn];
    }

    /**
     * Take over a key another feature registered first (the rooms' default
     * background over an older add-on's): the new owner answers from now on,
     * whatever the old owner's switch says.
     */
    public static function takeOver(string $key, string $owner, Closure $fn): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*(\\.[a-z][a-z0-9_]*)?$/D', $key)) {
            throw new \InvalidArgumentException("not a version payload key: {$key}");
        }
        self::$parts[$key] = ['owner' => $owner, 'fn' => $fn];
    }

    public static function value(string $key, mixed $default = null): mixed
    {
        $part = self::has($key) ? self::$parts[$key] : null;

        return $part === null ? $default : ($part['fn'])();
    }

    /**
     * The context the controller passes along ('request', 'signed_in') reaches every closure; a closure that needs none declares none.
     *
     * @param array<string,mixed> $ctx
     * @return array<string, mixed> every registered top-level key with its value, in registration order
     */
    public static function all(array $ctx = []): array
    {
        $out = [];
        foreach (self::$parts as $key => $part) {
            if (! str_contains($key, '.') && \App\Support\FeatureSwitch::ownerOn($part['owner'])) {
                $out[$key] = ($part['fn'])($ctx);
            }
        }

        return $out;
    }

    /**
     * The keys a feature adds INSIDE a block the base owns ('cache_update.some_key'): parent => [key => value].
     *
     * @return array<string, array<string, mixed>>
     */
    public static function nested(array $ctx = []): array
    {
        $out = [];
        foreach (self::$parts as $key => $part) {
            if (str_contains($key, '.') && \App\Support\FeatureSwitch::ownerOn($part['owner'])) {
                [$parent, $child] = explode('.', $key, 2);
                $out[$parent][$child] = ($part['fn'])($ctx);
            }
        }

        return $out;
    }

    public static function has(string $key): bool
    {
        return isset(self::$parts[$key]) && \App\Support\FeatureSwitch::ownerOn(self::$parts[$key]['owner']);
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return array_map(fn ($p) => $p['owner'], self::$parts);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$parts = [];
    }
}
