<?php

namespace Modules\Mall\Services;

use Closure;

/**
 * What a kind's add-on adds to the store's own screens and lists, so that the store names no add-on class.
 *
 * The store sells a ware of a kind the same way whatever the kind; a kind that has a rule of its own (one unit at a time, a value
 * held by someone greyed out, extra fields in the product form) registers it here from its provider, once, and the store asks by
 * type. Nobody registered = no rule, and the store behaves as it does for any plain kind.
 *
 * Hook names:
 *   listing    Closure(Builder): Builder   narrows the query of the store list of this kind (a kind's own switch is on)
 *   decorate   Closure(Collection): Collection   adds to the rows of the store list (owned / available_at)
 *   maxQuantity [int, string]              the most units one purchase of this kind may carry, and the refusal text beyond it
 *   taken      Closure(int $wareId): JsonResponse   the answer when the bag says the item has a holder already
 *   grantRefusal Closure(Ware): ?string    why the admin's gift from the store of this kind is refused (null: it is not), before anything is written
 *   gridColumns Closure(Grid): void        the product grid's columns of this kind, instead of the picture and colour columns
 *   formFields Closure(Form, ?Ware): void  the product form's fields of this kind
 *   normalize  Closure(Form): void         tidies the posted fields of this kind before they are saved
 *   deletePermission array                 [permission_name => filter] the panel's Delete of a ware of this kind asks for (merged into the Ware entry of the registry)
 *   ownDedicateScreen bool                 true: the kind is gifted from its own screen, so the store's dedicate list leaves it out
 *   listTitle  Closure(Ware): string       the title a ware of this kind carries in the store's best-sellers (instead of the ware's title)
 *
 * Registered at boot and kept without state, like FeatureCalls: the worker lives for thousands of requests.
 */
final class StoreKindHooks
{
    /** @var array<int, array<string, mixed>> */
    private static array $hooks = [];

    public static function register(int $type, string $name, mixed $hook): void
    {
        self::$hooks[$type][$name] = $hook;
    }

    public static function has(int|string|null $type, string $name): bool
    {
        return is_numeric($type) && isset(self::$hooks[(int) $type][$name]);
    }

    /** the hook, or $default when no add-on registered it */
    public static function get(int|string|null $type, string $name, mixed $default = null): mixed
    {
        return is_numeric($type) ? (self::$hooks[(int) $type][$name] ?? $default) : $default;
    }

    /** tests only: what a kind's add-on registered at boot */
    public static function flush(): void
    {
        self::$hooks = [];
    }

    /** @return array<int, mixed> type => the hook of that name, for every kind that registered one */
    public static function all(string $name): array
    {
        $out = [];
        foreach (self::$hooks as $type => $hooks) {
            if (isset($hooks[$name])) {
                $out[$type] = $hooks[$name];
            }
        }

        return $out;
    }

    /** runs a Closure hook; $value is returned untouched when there is none */
    public static function apply(int|string|null $type, string $name, mixed $value, mixed ...$args): mixed
    {
        $hook = self::get($type, $name);

        return $hook instanceof Closure ? $hook($value, ...$args) : $value;
    }
}
