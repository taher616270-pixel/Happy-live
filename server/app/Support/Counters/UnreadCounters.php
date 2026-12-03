<?php

declare(strict_types=1);

namespace App\Support\Counters;

use App\Models\User;

/**
 * The registry of "new since you last looked" counters the app badges show. A feature registers the counters it owns from its
 * provider (`$this->app->make(UnreadCounters::class)->register('<type>', fn (User $user, $since): int => ...)`); the base asks by
 * type and never names the feature's tables. A type nobody registered counts 0 (what an unknown type always answered).
 *
 * The entries live in the class (static), so every instance sees the same ones whether or not the container shares it; flush() is for tests.
 */
final class UnreadCounters
{
    /** @var array<string, callable(User, mixed): int> */
    private static array $counters = [];

    /** @var array<string, string> */
    private static array $aliases = [];

    public function register(string $type, callable $counter): void
    {
        self::$counters[$type] = $counter;
    }

    public function has(string $type): bool
    {
        return isset(self::$counters[$type]);
    }

    /** @return array<int, string> the registered types */
    public function types(): array
    {
        return array_keys(self::$counters);
    }

    public function count(string $type, User $user, $since): int
    {
        return isset(self::$counters[$type]) ? (int) (self::$counters[$type])($user, $since) : 0;
    }

    /** The same counter under a second name in the answer (a wire key older apps still read). */
    public function alias(string $alias, string $type): void
    {
        self::$aliases[$alias] = $type;
    }

    /** @return array<string, string> alias => type */
    public function aliases(): array
    {
        return self::$aliases;
    }

    public static function flush(): void
    {
        self::$counters = [];
        self::$aliases = [];
    }
}
