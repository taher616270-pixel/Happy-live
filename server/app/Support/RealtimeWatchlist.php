<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Closure;

/**
 * The port `realtime.watchlist`: whose online / offline a signed-in user is told about (Pusher's watchlist events). The base knows nobody:
 * every FEATURE that has a circle of interest (friends, followers, the people in a chat) registers one provider from its own service provider:
 *
 *   RealtimeWatchlist::register('my_feature', fn (User $user): iterable => $user->friendIds());
 *
 * A provider answers user ids (ints or numeric strings) and keeps no state: the worker lives for thousands of requests. The base joins the
 * answers of every provider whose feature is on, drops duplicates, the user himself and anything that is not a positive id, and cuts the
 * list at Pusher's limit (100 ids a user), so a feature can never push a sign-in over it. A provider that throws is reported and skipped:
 * the sign-in and the other providers go on. A name is registered once per owner (the same owner again replaces quietly).
 */
final class RealtimeWatchlist
{
    /** Pusher's documented ceiling for one user's watchlist */
    public const MAX_IDS = 100;

    /** @var array<string,Closure> owner => provider */
    private static array $providers = [];

    /** @param Closure(User): iterable<int|string> $provider */
    public static function register(string $owner, Closure $provider): void
    {
        self::$providers[$owner] = $provider;
    }

    /** @return list<string> the ids for the sign-in, in provider order, at most MAX_IDS */
    public static function idsFor(User $user): array
    {
        $ids = [];
        foreach (self::$providers as $owner => $provider) {
            if (! FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            try {
                foreach ($provider($user) as $id) {
                    $key = self::clean($id);
                    if ($key === null || $key === (string) $user->id) {
                        continue;
                    }
                    $ids[$key] = $key;
                    if (count($ids) >= self::MAX_IDS) {
                        return array_values($ids);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return array_values($ids);
    }

    private static function clean(mixed $id): ?string
    {
        if (is_int($id)) {
            return $id > 0 ? (string) $id : null;
        }

        return is_string($id) && preg_match('/^[1-9][0-9]{0,18}$/D', $id) === 1 ? $id : null;
    }

    /** tests only */
    public static function flush(): void
    {
        self::$providers = [];
    }
}
