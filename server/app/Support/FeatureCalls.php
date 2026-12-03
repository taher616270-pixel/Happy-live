<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * feature_calls: a small question or step one piece of code needs answered by whichever FEATURE owns the data, without naming that
 * feature's classes. For the things too small for a port of their own (a name lookup, one cleanup step, one list). Whoever asks is the
 * consumer and keeps its own answer for "nobody owns this":
 *
 *   FeatureCalls::register('thing.name', 'owner_key', fn (int $id) => ...);        // from the owning feature's provider
 *   $name = FeatureCalls::call('thing.name', null, $id);                            // the consumer, with its own default
 *
 * Rules (the same as UserPayload / UserInfoSections):
 *  - the DEFAULT is the call site's and is returned only when nobody registered the name; it is never a fallback for a failure;
 *  - a name is registered once: another owner taking it is a LogicException at boot, the same owner again (a provider booting twice
 *    in one process) replaces quietly;
 *  - the closure's exception reaches the caller, its return value is used as is (`null` and `[]` included), and it keeps no state: the
 *    worker lives for thousands of requests;
 *  - names are `<area>.<what>`, lower case. A name that other features may ask is the owner's public interface: it is written in the
 *    owner's FEATURE.md (arguments, answer, and what a consumer should answer when the owner is absent). Names the base asks are
 *    written next to the place that asks. There is no list of names here: registered() reports who owns what.
 */
final class FeatureCalls
{
    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $calls = [];

    public static function register(string $name, string $owner, Closure $fn): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/D', $name)) {
            throw new \InvalidArgumentException("not a feature call name: {$name}");
        }
        if (isset(self::$calls[$name]) && self::$calls[$name]['owner'] !== $owner) {
            throw new \LogicException("feature call '{$name}' is already registered by '" . self::$calls[$name]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$calls[$name] = ['owner' => $owner, 'fn' => $fn];
    }

    /**
     * An owner answers a whole family of questions with the methods of one object: every method in $methods becomes the name
     * "$area.<method in snake case>" (registerObject('things', 'owner', fn () => app(Catalogue::class), ['find', 'findMany'])
     * answers things.find and things.find_many). The object is resolved on each call, so a scoped binding is never held.
     *
     * @param list<string> $methods
     */
    public static function registerObject(string $area, string $owner, Closure $resolve, array $methods): void
    {
        foreach ($methods as $method) {
            self::register($area . '.' . strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $method)), $owner, fn (mixed ...$args) => $resolve()->{$method}(...$args));
        }
    }

    public static function call(string $name, mixed $default, mixed ...$args): mixed
    {
        $call = self::has($name) ? self::$calls[$name] : null;

        return $call === null ? $default : ($call['fn'])(...$args);
    }

    /**
     * A call whose answer cannot be replaced by a default: money that was zeroed must be written down (a settler of AccountForfeiters records what it
     * gives up through the wallet's call). With no owner that answers (not registered, or its feature is switched off) this THROWS instead of returning
     * a default in silence, so the step that needed it fails and the caller (the delete) stops.
     *
     * @throws FeatureCallUnavailable
     */
    public static function require(string $name, mixed ...$args): mixed
    {
        if (! self::has($name)) {
            throw new FeatureCallUnavailable("feature call '{$name}' has no owner that answers it");
        }

        return (self::$calls[$name]['fn'])(...$args);
    }

    public static function has(string $name): bool
    {
        return isset(self::$calls[$name]) && \App\Support\FeatureSwitch::ownerOn(self::$calls[$name]['owner']);
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return array_map(fn ($c) => $c['owner'], self::$calls);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$calls = [];
    }
}
