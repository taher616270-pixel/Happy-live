<?php

namespace App\Support\Scope;

/**
 * Which model is "in scope" by which area column - the one registry PortalScope::authorize() reads, so a
 * portal controller names WHAT it is guarding and never re-types HOW (the column, the owner
 * relation, the 404 text).
 *
 * `via` is the relation to the row that carries the area;
 * null means the model's own `column`.
 *
 * The base owns 'user'. A FEATURE puts its model under the scope from its own provider (register()), so the base never
 * names it and a server without the feature has no such key.
 */
final class ScopedModels
{
    /** @var array<string, array{owner: string, definition: array}> key => the feature that registered it and its definition */
    private static array $registered = [];

    /**
     * ScopedModels::register.
     * A key is the base's or one feature's: another feature taking it is a LogicException at boot. The same feature
     * registering it again (its provider booting twice in one process) replaces quietly.
     *
     * @param array{model: class-string, column: ?string, via: ?string, notFound: string, team?: string} $definition
     */
    public static function register(string $key, array $definition, string $owner): void
    {
        if (array_key_exists($key, self::base())) {
            throw new \LogicException("ScopedModels: '{$key}' belongs to the base");
        }
        if (array_diff(['model', 'column', 'via', 'notFound'], array_keys($definition)) !== []
            || array_diff(array_keys($definition), ['model', 'column', 'via', 'notFound', 'team']) !== []) {
            throw new \InvalidArgumentException("ScopedModels: '{$key}' needs model, column, via, notFound (and optionally team)");
        }
        if (isset(self::$registered[$key]) && self::$registered[$key]['owner'] !== $owner) {
            throw new \LogicException("ScopedModels: '{$key}' is already registered by '" . self::$registered[$key]['owner'] . "' (second registration by '{$owner}')");
        }

        self::$registered[$key] = ['owner' => $owner, 'definition' => $definition];
    }

    /** tests: a base where no feature provider booted */
    public static function flush(): void
    {
        self::$registered = [];
    }

    /** @return array<string, array{model: class-string, column: ?string, via: ?string, notFound: string, team?: string}> */
    private static function base(): array
    {
        return [
            'user' => ['model' => \App\Models\User::class, 'column' => app(\App\Contracts\AdminRecordScope::class)->territoryColumn(), 'via' => null, 'notFound' => 'User not found'],
        ];
    }

    /** @return array<string, array{model: class-string, column: ?string, via: ?string, notFound: string, team?: string}> */
    public static function all(): array
    {
        return self::base() + array_map(fn (array $r) => $r['definition'], self::$registered);
    }

    /** @return array{model: class-string, column: ?string, via: ?string, notFound: string} */
    public static function get(string $key): array
    {
        $all = self::all();

        if (! isset($all[$key])) {
            throw new \InvalidArgumentException("No scoped model registered as '{$key}'.");
        }

        return $all[$key];
    }
}
