<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/**
 * What a presence ping (the app's "my data" call) updates on the user besides the base's own device token and online time.
 * A feature that keeps something the app reports on every ping registers one step from its own service provider:
 *
 *   PresenceUpdates::register('my_feature', fn (User $user, Request $request) => ...);
 *
 * The step reads what it needs from the request itself. A name is registered once per owner (the same owner again replaces
 * quietly: a provider booting twice); a step must not keep state, the worker lives for thousands of requests.
 * A step that throws is reported and skipped: the other steps and the ping itself go on.
 */
final class PresenceUpdates
{
    /** @var array<string,Closure> owner => step */
    private static array $steps = [];

    /** @param Closure(User, Request): void $step */
    public static function register(string $owner, Closure $step): void
    {
        self::$steps[$owner] = $step;
    }

    public static function apply(User $user, Request $request): void
    {
        foreach (self::$steps as $owner => $step) {
            if (! \App\Support\FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            // one feature's step that fails must not drop the ping (the "me" tab) for everybody: report it and go on with the next
            try {
                $step($user, $request);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** tests only */
    public static function flush(): void
    {
        self::$steps = [];
    }
}
