<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Closure;

/**
 * user_info_sections: how a FEATURE joins what UserService loads for a screen without UserService naming the feature
 * (W5 B6). Three kinds, all keyed by the SCREEN the base serves:
 *
 *   UserInfoSections::relations;                       // names for with()
 *   UserInfoSections::relations('relations_list', 'owner', fn (array $ctx) => ['threads' => fn ($q) => ...]);   // or built from the context
 *   UserInfoSections::afterLoad('block', 'owner', fn (User $u, array $ctx) => ...);                          // work once the user is loaded
 *   UserInfoSections::list('followed', 'owner', fn (User $u, array $ctx) => ItemResource::collection(...)); // a named list
 *
 * and the screen asks:
 *
 *   $user = $repo->findOrFail($id, UserInfoSections::relationsFor('profile_v2', ['profile']));   // base names + the features'
 *   UserInfoSections::loaded('some_section', $user);
 *   UserInfoSections::listFor('followed', $user, [], fn () => <what the screen answers without the feature>);
 *
 * Rules (the same as UserPayload / ProfileTabs):
 *  - the base names its own part and the DEFAULT of every list at the call site; a feature that is not installed adds nothing
 *    (so with() never names a relation that is not there: RelationNotFoundException), and a list nobody registered answers the
 *    default. Never a fallback for a failure;
 *  - relations: several features may add to one screen; the same owner again replaces quietly; a plain relation name taken by
 *    another owner is a LogicException at boot (the Closure form cannot be checked until it runs, so it is the owner's care); a
 *    CONSTRAINED relation (string key) that the base or another feature already lists is a LogicException when the screen builds its
 *    list, never a silent replacement of the first constraint;
 *  - afterLoad: one hook per (screen, owner), run in registration order; the user is already loaded, so a hook that needs a
 *    relation reloads it itself;
 *  - list: one owner per kind, another owner taking it is a LogicException; the answer is used as is, `null` and `[]` included;
 *  - a closure's exception reaches the caller (a broken feature is a 500 that gets seen, not a thinner screen) and keeps no state:
 *    the worker lives for thousands of requests.
 */
final class UserInfoSections
{
    /** @var array<string,array<string,array|Closure>> screen => owner => relations */
    private static array $relations = [];

    /** @var array<string,array<string,Closure>> screen => owner => hook */
    private static array $afterLoad = [];

    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $lists = [];

    /** @param array<int|string,mixed>|Closure(array<string,mixed>): array<int|string,mixed> $relations a with()-format array, or a Closure that builds it from the context */
    public static function relations(string $screen, string $owner, array|Closure $relations): void
    {
        self::name($screen, 'screen');

        if (is_array($relations)) {
            $mine = self::plainNames($relations);
            foreach (self::$relations[$screen] ?? [] as $other => $theirs) {
                if ($other !== $owner && is_array($theirs) && ($both = array_intersect($mine, self::plainNames($theirs)))) {
                    throw new \LogicException("user info relation '" . reset($both) . "' on '{$screen}' is already registered by '{$other}' (second registration by '{$owner}')");
                }
            }
        }

        self::$relations[$screen][$owner] = $relations;
    }

    /**
     * the base's names plus every registered feature's, in the with() format; a name is never listed twice
     *
     * @param  array<int|string,mixed>  $base
     * @param  array<string,mixed>  $ctx
     * @return array<int|string,mixed>
     */
    public static function relationsFor(string $screen, array $base, array $ctx = []): array
    {
        $out = $base;

        foreach (self::$relations[$screen] ?? [] as $owner => $relations) {
            if (! \App\Support\FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            foreach (($relations instanceof Closure ? $relations($ctx) : $relations) as $key => $value) {
                if (is_string($key)) {
                    // a constrained relation (where status <> 'seen') is the owner of the name's: a second constraint on it would replace
                    // the first one silently, so it is refused, wherever the first one came from (the base or another feature)
                    if (array_key_exists($key, $out)) {
                        throw new \LogicException("user info relation '{$key}' on '{$screen}' already has a constraint (second one from a feature)");
                    }
                    $out[$key] = $value;
                } elseif (! in_array($value, $out, true)) {
                    $out[] = $value;
                }
            }
        }

        return $out;
    }

    /** @param Closure(User, array<string,mixed>): void $fn */
    public static function afterLoad(string $screen, string $owner, Closure $fn): void
    {
        self::name($screen, 'screen');
        self::$afterLoad[$screen][$owner] = $fn;
    }

    /** @param array<string,mixed> $ctx */
    public static function loaded(string $screen, User $user, array $ctx = []): void
    {
        foreach (self::$afterLoad[$screen] ?? [] as $owner => $hook) {
            if (! \App\Support\FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            $hook($user, $ctx);
        }
    }

    /** @param Closure(User, array<string,mixed>): mixed $fn */
    public static function list(string $kind, string $owner, Closure $fn): void
    {
        if (! preg_match('/^[a-z][a-z0-9_-]*$/D', $kind)) {
            throw new \InvalidArgumentException("not a user info list kind: {$kind}");
        }
        if (isset(self::$lists[$kind]) && self::$lists[$kind]['owner'] !== $owner) {
            throw new \LogicException("user info list '{$kind}' is already registered by '" . self::$lists[$kind]['owner'] . "' (second registration by '{$owner}')");
        }

        self::$lists[$kind] = ['owner' => $owner, 'fn' => $fn];
    }

    /**
     * the registered list, or the screen's own default (a Closure is called only when nobody registered the kind)
     *
     * @param  array<string,mixed>  $ctx
     */
    public static function listFor(string $kind, User $user, array $ctx, mixed $default): mixed
    {
        $list = self::$lists[$kind] ?? null;

        if ($list !== null && \App\Support\FeatureSwitch::ownerOn($list['owner'])) {
            return ($list['fn'])($user, $ctx);
        }

        return $default instanceof Closure ? $default() : $default;
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return [
            'relations' => array_map(fn ($owners) => array_keys($owners), self::$relations),
            'afterLoad' => array_map(fn ($owners) => array_keys($owners), self::$afterLoad),
            'lists' => array_map(fn ($l) => $l['owner'], self::$lists),
        ];
    }

    /** tests only */
    public static function flush(): void
    {
        self::$relations = [];
        self::$afterLoad = [];
        self::$lists = [];
    }

    /** the relation names an array stands for: its string keys (constrained) and its plain values */
    private static function plainNames(array $relations): array
    {
        $names = [];
        foreach ($relations as $key => $value) {
            $names[] = is_string($key) ? $key : (string) $value;
        }

        return $names;
    }

    private static function name(string $value, string $what): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $value)) {
            throw new \InvalidArgumentException("not a user info {$what}: {$value}");
        }
    }
}
