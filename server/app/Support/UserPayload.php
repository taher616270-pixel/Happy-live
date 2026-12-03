<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Closure;

/**
 * user_payload: how a FEATURE adds its part to the API's user resources (MyData, Short, V1/V2 UserResource...) without the
 * resource naming the feature.
 *
 *   UserPayload::register('some_key', 'owner_slug', fn (User $u, object $resource, array $ctx) => ['a' => ..., 'b' => ...]);
 *
 * and the resource, which owns the shape of its response:
 *
 *   ...UserPayload::value($this, 'some_key', $this->resource, ['a' => '', 'b' => '0', ...]);
 *
 * Which keys exist, who registers them, who asks for them, the context they take and their defaults is documented by the feature that
 * registers the key (its FEATURE.md, section "UserPayload keys"), not here: the base names no feature. A feature that only OPTIONALLY
 * needs another feature's answer asks the key with its own default instead of requiring that feature.
 *
 * Rules:
 *  - the DEFAULT is the resource's, written at the call site, one per (resource, key): the same key answers `null` in one
 *    resource and `(object)[]` in another today, and the app depends on each. It is returned only when NO feature registered
 *    the key (the feature is not installed); it is never a fallback for a failure;
 *  - a key is registered once: another owner taking a registered key is a LogicException at boot; the same owner again (a
 *    provider booting twice in one process) replaces quietly;
 *  - the closure's exception of a part (value) reaches the caller; a screen's extras (extend) are the other way: an addition that throws
 *    is reported and its keys are left out, the rest of the answer goes on (one broken feature must not take the screen down for everybody),
 *    except extrasStrict, which a write path asks (a new account's fields, the snapshot before a delete): there it reaches the caller;
 *    the return value is used as is, `null` and `[]` included;
 *  - the closure gets the user, the resource (so it can tell which response it is part of) and a context array the resource
 *    passes along; it must not keep state: the worker lives for thousands of requests.
 *
 * A new key is documented in its owner's FEATURE.md in the same commit that adds its first caller.
 */
final class UserPayload
{
    /** @var array<string,array{owner:string,fn:Closure,preload:?Closure}> */
    private static array $parts = [];

    /** @var array<string,array<string,Closure>> screen => owner => the keys that feature adds to the screen's answer */
    private static array $extras = [];

    /** @var array<string,array<string,Closure>> counter => owner => this feature's share of the counter */
    private static array $shares = [];

    /**
     * @param Closure(User, object, array<string,mixed>): mixed $fn
     * @param Closure(\Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation): mixed|null $preload the relations this part reads, added to a users query so a list loads them once
     */
    public static function register(string $key, string $owner, Closure $fn, ?Closure $preload = null): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $key)) {
            throw new \InvalidArgumentException("not a user payload key: {$key}");
        }
        if (isset(self::$parts[$key]) && self::$parts[$key]['owner'] !== $owner) {
            throw new \LogicException("user payload '{$key}' is already registered by '" . self::$parts[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$parts[$key] = ['owner' => $owner, 'fn' => $fn, 'preload' => $preload];
    }

    /**
     * A users query that is going to be drawn through these parts asks the features to eager-load what they read, by KEY, so the base never writes a
     * feature's relation name (with('items')). A key nobody registered (the feature is not installed) adds nothing.
     *
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation $query
     */
    public static function preload($query, string ...$keys)
    {
        foreach ($keys as $key) {
            $preload = self::has($key) ? self::$parts[$key]['preload'] : null;
            if ($preload !== null) {
                $preload($query);
            }
        }

        return $query;
    }

    /**
     * The part a feature registered under a key, or the caller's default when nobody did.
     *
     * $subject is what the question is about, as the caller has it: a User for the user resources, or a user id, a item, an entity id... for
     * a part asked from a service (the closure declares which it takes). $resource is the response the part belongs to, null from a service.
     *
     * @param array<string,mixed> $ctx
     */
    public static function value(?object $resource, string $key, mixed $subject, mixed $default, array $ctx = []): mixed
    {
        $part = self::has($key) ? self::$parts[$key] : null;

        return $part === null ? $default : ($part['fn'])($subject, $resource, $ctx);
    }

    /**
     * Several features may each add keys to ONE screen's answer (the screen spreads `...UserPayload::extras($this, 'my_data', $user)`);
     * a feature that is not installed adds nothing, so its keys are not in the answer. Same owner again replaces quietly.
     *
     * @param Closure(User, object, array<string,mixed>): array<string,mixed> $fn
     */
    public static function extend(string $screen, string $owner, Closure $fn): void
    {
        self::$extras[$screen][$owner] = $fn;
    }

    /**
     * For SHOWING: a feature's addition that fails is reported and its keys are left out, the rest of the answer goes on.
     *
     * @param array<string,mixed> $ctx @return array<string,mixed>
     */
    public static function extras(?object $resource, string $screen, mixed $subject, array $ctx = []): array
    {
        return self::collect($resource, $screen, $subject, $ctx, false);
    }

    /**
     * For WRITING (what is stored on a new account, the snapshot kept before an account is deleted): the same additions, but a failing one
     * reaches the caller and stops the operation. Skipping it would store a half-made row, or lose what a delete can never bring back.
     *
     * @param array<string,mixed> $ctx @return array<string,mixed>
     */
    public static function extrasStrict(?object $resource, string $screen, mixed $subject, array $ctx = []): array
    {
        return self::collect($resource, $screen, $subject, $ctx, true);
    }

    private static function collect(?object $resource, string $screen, mixed $subject, array $ctx, bool $strict): array
    {
        $out = [];
        foreach (self::$extras[$screen] ?? [] as $owner => $fn) {
            if (! \App\Support\FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            // one feature's addition that fails must not drop the whole answer (my-data, the profile, the search...): report it, leave its keys out, go on
            try {
                $out = array_merge($out, $fn($subject, $resource, $ctx));
            } catch (\Throwable $e) {
                if ($strict) {
                    throw $e;
                }
                report($e);
            }
        }

        return $out;
    }

    /** A feature adds its share to a counter the base shows (the base adds its own part): a user's total views is one. */
    public static function share(string $counter, string $owner, Closure $fn): void
    {
        self::$shares[$counter][$owner] = $fn;
    }

    /** The sum of the installed features' shares of a counter for a user; 0 when nobody added one. */
    public static function shares(string $counter, User|int $user): int
    {
        $total = 0;
        foreach (self::$shares[$counter] ?? [] as $owner => $fn) {
            if (! \App\Support\FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            $total += (int) $fn($user instanceof User ? (int) $user->getKey() : $user);
        }

        return $total;
    }

    /** The counter as a key of an answer when a feature added a share of it, nothing when none did (the key is a feature's, so a base without them has none). */
    public static function sharesAnswer(string $counter, User|int $user): array
    {
        return array_filter(array_keys(self::$shares[$counter] ?? []), fn ($owner) => \App\Support\FeatureSwitch::ownerOn((string) $owner)) !== [] ? [$counter => self::shares($counter, $user)] : [];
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
        self::$extras = [];
        self::$shares = [];
    }
}
