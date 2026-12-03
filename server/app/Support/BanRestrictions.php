<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * What a custom panel ban can forbid: one bans row per restriction, type 'restriction', the key stored in bans.restriction.
 *
 * The base knows NO restriction. The ban engine is general (this registry, the `banned:<key>` middleware, the panel's checkboxes and
 * filter, BanGuard::restriction); every key belongs to the feature whose action it forbids and is registered from that feature's
 * provider. A server without the
 * feature offers no such ban and meets no such row. The stored values are unchanged.
 *
 * A key may carry what the engine needs to ENFORCE it, so the engine never names it:
 *  - icon   a Font Awesome class for the panel's ban form (default fa-ban)
 *  - label  a translation key: what the ban forbids in a few words, shown in the ban form, lists and messages (default: the key)
 *  - help   a translation key: one sentence on what the ban forbids, shown under the type in the ban form
 *  - role   a capability tag the engine asks for (a feature that needs to find another feature's key by what it does, not by its name)
 *  - sweep  Closure(BanEnforcer, User, ?array $ban): what to do the moment the ban lands (and on every retry)
 *  - lifted Closure(BanEnforcer, User): what to undo when the ban is lifted
 */
final class BanRestrictions
{
    /** @var array<string,array{owner:string,role:?string,icon:string,help:?string,label:?string}> */
    private static array $registered = [];

    /** @var array<string,array<string,array{sweep:?Closure,lifted:?Closure}>> key => owner => handlers */
    private static array $handlers = [];

    /** @param array{role?:?string,icon?:string,help?:?string,label?:?string,sweep?:?Closure,lifted?:?Closure} $spec */
    public static function register(string $owner, string $key, array $spec = []): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $key)) {
            throw new \InvalidArgumentException("not a ban restriction key: {$key}");
        }
        $taken = self::$registered[$key]['owner'] ?? null;
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("ban restriction '{$key}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }
        self::$registered[$key] = ['owner' => $owner, 'role' => $spec['role'] ?? null, 'icon' => $spec['icon'] ?? 'fa-ban', 'help' => $spec['help'] ?? null, 'label' => $spec['label'] ?? null];
        if (isset($spec['sweep']) || isset($spec['lifted'])) {
            self::enforce($owner, $key, $spec);
        }
    }

    /**
     * What a feature does when a restriction (it may be another feature's)
     * is applied or lifted. Runs only on a server where the key is registered; several features may each act on the same key.
     *
     * @param array{sweep?:?Closure,lifted?:?Closure} $spec
     */
    public static function enforce(string $owner, string $key, array $spec): void
    {
        self::$handlers[$key][$owner] = ['sweep' => $spec['sweep'] ?? null, 'lifted' => $spec['lifted'] ?? null];
    }

    /** @return list<string> every restriction the panel can set on this server, in registration order */
    public static function keys(): array
    {
        return array_keys(self::$registered);
    }

    public static function is(?string $key): bool
    {
        return $key !== null && isset(self::$registered[$key]);
    }

    /** the key, or a ValueError like BackedEnum::from used to raise (a route that names a restriction nobody registered is a mistake) */
    public static function require(string $key): string
    {
        if (! self::is($key)) {
            throw new \ValueError("\"{$key}\" is not a valid ban restriction");
        }

        return $key;
    }

    /** the key a feature registered for a capability, or null when no installed feature has one */
    public static function roleKey(string $role): ?string
    {
        foreach (self::$registered as $key => $r) {
            if ($r['role'] === $role) {
                return $key;
            }
        }

        return null;
    }

    /** one closure running every registered sweep handler of the key (null when none) */
    public static function sweepHandler(string $key): ?Closure
    {
        return self::chain($key, 'sweep');
    }

    public static function liftedHandler(string $key): ?Closure
    {
        return self::chain($key, 'lifted');
    }

    private static function chain(string $key, string $which): ?Closure
    {
        if (! isset(self::$registered[$key])) {
            return null;
        }
        $fns = array_values(array_filter(array_column(self::$handlers[$key] ?? [], $which)));
        if ($fns === []) {
            return null;
        }

        return function (...$args) use ($fns): void {
            foreach ($fns as $fn) {
                $fn(...$args);
            }
        };
    }

    /**
     * What the ban form draws for each restriction the installed features registered.
     *
     * @return list<array{key:string,icon:string,label:string,help:string}>
     */
    public static function formTypes(): array
    {
        $types = [];
        foreach (self::$registered as $key => $r) {
            $types[] = [
                'key' => $key,
                'icon' => $r['icon'],
                'label' => self::label($key),
                'help' => $r['help'] !== null ? __($r['help']) : '',
            ];
        }

        return $types;
    }

    /** what the restriction forbids, in words, in $language (the app user's language when it is a message to him); the key itself when its feature gave no label */
    public static function label(string $key, ?string $language = null): string
    {
        $label = self::$registered[$key]['label'] ?? null;

        return $label === null ? $key : (string) __($label, [], $language);
    }

    /** @return array<string,string> key => translated label (the panel's checkboxes and filters) */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::keys() as $key) {
            $labels[$key] = self::label($key);
        }

        return $labels;
    }

    /** tests only */
    public static function flush(): void
    {
        self::$registered = [];
        self::$handlers = [];
    }
}
