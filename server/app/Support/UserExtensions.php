<?php

namespace App\Support;

use App\Models\User;
use BadMethodCallException;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * How a FEATURE adds to the User model without the User model knowing the feature.
 *
 * Until now `User` used 7 feature traits and called feature services inside its accessors, so a base without those
 * features could not even load. A feature now registers, from its own service provider:
 *
 *   User::resolveRelationUsing('items', fn (User $u) => $u->hasMany(Item::class, 'user_one_id'));   // Laravel's own, for relations
 *   UserExtensions::attribute('is_flagged', fn (User $u) => ...);                                   // $user->is_flagged
 *   UserExtensions::method('hasHideOnlineTime', fn (User $u, ...$args) => ...);                 // $user->hasHideOnlineTime()
 *
 * Rules (so the base stays in control):
 *  - an extension NEVER shadows what the model already has: a real column, a relation, an accessor or a method defined on
 *    User wins. That is what makes the migration safe: the feature registers its version first, then the base deletes its
 *    own copy from User.php, and nothing changes in between;
 *  - two more hooks, for what an extension cannot do because the model wins:
 *      UserExtensions::decorate('public_id', fn (User $u, $base) => ...)   // the base accessor asks decorated($user, 'public_id', $value)
 *      UserExtensions::scope('searchByUid', fn (Builder $q, ...$args) => ...)   // User::searchByUid(...) / $query->searchByUid(...)
 *    A decorator gets the value the base computed and returns the final one (the base answers on its own when no feature
 *    decorates); a scope is installed as a Builder macro that only answers for the User model and otherwise behaves as before.
 *    Deliberate exception to the rule above: a registered scope DOES answer ahead of a local scope of the same name on User
 *    (Builder macros resolve before local scopes). That is how a feature takes over a base scope; the base deletes its own
 *    copy afterwards, same order as for the other extensions.
 *  - three more, for what the model's own column handling does (a feature's column or virtual attribute behaves as if User declared it):
 *      UserExtensions::mutator('total_sender_level', fn (User $u, $value) => ...)   // $user->total_sender_level = $v, and fill()/update()
 *      UserExtensions::append('total_sender_level', 'levels')                       // part of toArray()/toJson() like a $appends entry
 *      UserExtensions::cast                    // like a $casts entry
 *    A mutator answers only when User has no set-mutator of its own for that name; an appended name is read through the attribute
 *    extension (or the model's own accessor); a cast never replaces one the model declares.
 *  - a name is registered once. A second feature (or the same one twice) taking a registered name is a LogicException at boot,
 *    not a silent override;
 *  - the closure gets the user first. It must not keep state on itself: the worker lives for thousands of requests.
 */
final class UserExtensions
{
    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $attributes = [];

    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $methods = [];

    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $decorators = [];

    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $scopes = [];

    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $mutators = [];

    /** @var array<string,string> attribute => owner */
    private static array $appends = [];

    /** @var array<string,string> column => cast */
    private static array $casts = [];

    /** @var array<string,string> column => owner */
    private static array $castOwners = [];

    public static function attribute(string $name, Closure $fn, string $owner = 'unknown'): void
    {
        self::put(self::$attributes, 'attribute', $name, $fn, $owner);
    }

    public static function method(string $name, Closure $fn, string $owner = 'unknown'): void
    {
        self::put(self::$methods, 'method', $name, $fn, $owner);
    }

    /** @param Closure(User, mixed): void $fn the user and the value being assigned; the closure sets the real columns itself */
    public static function mutator(string $attribute, Closure $fn, string $owner = 'unknown'): void
    {
        self::put(self::$mutators, 'mutator', $attribute, $fn, $owner);
    }

    public static function hasMutator(string $name): bool
    {
        return isset(self::$mutators[$name]);
    }

    public static function mutate(User $user, string $name, mixed $value): void
    {
        (self::$mutators[$name]['fn'])($user, $value);
    }

    /** an attribute that is part of the array/JSON form of every User, like an entry of User::$appends */
    public static function append(string $attribute, string $owner = 'unknown'): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $attribute)) {
            throw new \InvalidArgumentException("not a valid append name: {$attribute}");
        }
        if (isset(self::$appends[$attribute]) && self::$appends[$attribute] !== $owner) {
            throw new \LogicException("User append '{$attribute}' is already registered by '".self::$appends[$attribute]."' (second registration by '{$owner}')");
        }
        self::$appends[$attribute] = $owner;
    }

    /** @return array<int,string> */
    public static function appended(): array
    {
        return array_keys(self::$appends);
    }

    /** a column cast ('integer', 'boolean', 'float' ...) of a column a feature owns */
    public static function cast(string $column, string $cast, string $owner = 'unknown'): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $column)) {
            throw new \InvalidArgumentException("not a valid cast name: {$column}");
        }
        if (isset(self::$castOwners[$column]) && self::$castOwners[$column] !== $owner) {
            throw new \LogicException("User cast '{$column}' is already registered by '".self::$castOwners[$column]."' (second registration by '{$owner}')");
        }
        self::$casts[$column] = $cast;
        self::$castOwners[$column] = $owner;
    }

    /** @return array<string,string> column => cast */
    public static function casts(): array
    {
        return self::$casts;
    }

    /** @param Closure(User, mixed): mixed $fn the user and the value the base computed; returns the final value */
    public static function decorate(string $attribute, Closure $fn, string $owner = 'unknown'): void
    {
        self::put(self::$decorators, 'decorator', $attribute, $fn, $owner);
    }

    /** the value a feature decorates, or the base's own when none does */
    public static function decorated(User $user, string $attribute, mixed $base): mixed
    {
        return isset(self::$decorators[$attribute]) ? (self::$decorators[$attribute]['fn'])($user, $base) : $base;
    }

    /** @param Closure(Builder, mixed...): mixed $fn the query builder (a User query) and the arguments */
    public static function scope(string $name, Closure $fn, string $owner = 'unknown'): void
    {
        self::put(self::$scopes, 'scope', $name, $fn, $owner);
        self::installScopeMacro($name);
    }

    public static function scopeFor(string $name): ?Closure
    {
        return self::$scopes[$name]['fn'] ?? null;
    }

    /** the query with the scope a feature registered applied, or UNCHANGED when nobody registered it (the feature is not installed) */
    public static function applyScope(Builder $query, string $name, mixed ...$args): Builder
    {
        $scope = self::scopeFor($name);

        return $scope === null ? $query : ($scope($query, ...$args) ?? $query);
    }

    public static function hasAttribute(string $name): bool
    {
        return isset(self::$attributes[$name]);
    }

    public static function hasMethod(string $name): bool
    {
        return isset(self::$methods[$name]);
    }

    public static function valueOf(User $user, string $name): mixed
    {
        return (self::$attributes[$name]['fn'])($user);
    }

    /** @param array<int,mixed> $args */
    public static function call(User $user, string $name, array $args): mixed
    {
        return (self::$methods[$name]['fn'])($user, ...$args);
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return [
            'attributes' => array_map(fn ($e) => $e['owner'], self::$attributes),
            'methods' => array_map(fn ($e) => $e['owner'], self::$methods),
            'decorators' => array_map(fn ($e) => $e['owner'], self::$decorators),
            'scopes' => array_map(fn ($e) => $e['owner'], self::$scopes),
            'mutators' => array_map(fn ($e) => $e['owner'], self::$mutators),
            'appends' => self::$appends,
            'casts' => self::$castOwners,
        ];
    }

    /** tests only */
    public static function flush(): void
    {
        self::$attributes = [];
        self::$methods = [];
        self::$decorators = [];
        self::$scopes = [];
        self::$mutators = [];
        self::$appends = [];
        self::$casts = [];
        self::$castOwners = [];
    }

    /**
     * One Builder macro per scope name. It answers only for a User query, and only while the scope is registered; for any other
     * model (or after flush) it does what Eloquent did before: a local scope of the model, or the usual missing-method error.
     */
    private static function installScopeMacro(string $name): void
    {
        if (Builder::hasGlobalMacro($name)) {
            return;
        }

        Builder::macro($name, function (...$args) use ($name) {
            /** @var Builder $this */
            $scope = $this->getModel() instanceof User ? UserExtensions::scopeFor($name) : null;
            if ($scope !== null) {
                return $scope($this, ...$args) ?? $this;
            }

            if ($this->hasNamedScope($name)) {
                return $this->callNamedScope($name, $args);
            }

            throw new BadMethodCallException(sprintf('Call to undefined method %s::%s()', get_class($this->getModel()), $name));
        });
    }

    /** @param array<string,array{owner:string,fn:Closure}> $bag */
    private static function put(array &$bag, string $kind, string $name, Closure $fn, string $owner): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name)) {
            throw new \InvalidArgumentException("not a valid {$kind} name: {$name}");
        }
        // $owner is the feature's slug (the registry refuses two features with one slug), so two features cannot share a
        // label by accident.
        // the same owner again is a provider booting twice in one process (PHPUnit, a re-boot): replace quietly; another
        // owner taking a name already taken is a conflict
        if (isset($bag[$name]) && $bag[$name]['owner'] !== $owner) {
            throw new \LogicException("User {$kind} '{$name}' is already registered by '{$bag[$name]['owner']}' (second registration by '{$owner}')");
        }
        $bag[$name] = ['owner' => $owner, 'fn' => $fn];
    }
}
