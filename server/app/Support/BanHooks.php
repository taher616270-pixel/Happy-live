<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * What a FEATURE adds to the steps of the general ban engine, so the engine never names it: a hook runs, in registration order, at one of
 * the engine's moments with the engine and the user.
 *
 *   full_ban         an account / device ban just landed (everything the feature holds him in goes)
 *   full_ban_sweep   the same, re-sent by the sweep job (must be idempotent)
 *   account_lifted   an account / device ban was lifted (what the feature had put on top is put back)
 *   panel_ban_applied  the panel's ban was committed (the hook gets the user and a context array and answers a list of warnings)
 *
 * A hook is registered once per (owner, event): the same owner again replaces quietly.
 */
final class BanHooks
{
    private const EVENTS = ['full_ban', 'full_ban_sweep', 'account_lifted', 'panel_ban_applied'];

    /** @var array<string,array<string,Closure>> event => owner => hook */
    private static array $hooks = [];

    /** @param Closure(\App\Domain\Services\BanEnforcer, \App\Models\User): void $hook */
    public static function register(string $owner, string $event, Closure $hook): void
    {
        if (! in_array($event, self::EVENTS, true)) {
            throw new \InvalidArgumentException("not a ban hook event: {$event}");
        }
        self::$hooks[$event][$owner] = $hook;
    }

    /** @param mixed ...$extra what the moment knows besides the engine and the user; a hook that does not take it ignores it */
    public static function run(string $event, object $engine, object $user, mixed ...$extra): void
    {
        foreach (self::$hooks[$event] ?? [] as $hook) {
            $hook($engine, $user, ...$extra);
        }
    }

    /**
     * Run the hooks of an event that answer warnings (the panel shows them to the operator): the user and a context are handed to each.
     *
     * @param array<string,mixed> $context
     * @return list<string>
     */
    public static function collect(string $event, object $user, array $context): array
    {
        $out = [];
        foreach (self::$hooks[$event] ?? [] as $hook) {
            $out = array_merge($out, (array) $hook($user, $context));
        }

        return $out;
    }

    /** tests only */
    public static function flush(): void
    {
        self::$hooks = [];
    }
}
