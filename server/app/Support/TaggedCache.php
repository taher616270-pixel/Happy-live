<?php

namespace App\Support;

use Illuminate\Cache\TaggableStore;
use Illuminate\Support\Facades\Cache;

/**
 * Tag-style cache invalidation that also works on stores which cannot tag
 * (file, database, dynamodb...).
 *
 * On a TaggableStore (redis, memcached, array) this is a plain
 * Cache::tags($tags)->remember()/flush() - behaviour identical to before.
 * Elsewhere each tag owns a version token baked into the entry key; flush()
 * replaces the token, so every entry written under the old one becomes
 * unreachable (and expires by its own TTL). Both sides must go through this
 * class: a flush via Cache::tags() on a non-tag store throws, and a plain
 * Cache::forget() cannot reach entries stored under a versioned key.
 */
class TaggedCache
{
    /** a tag token outlives its entries by far: when it expires the tag simply starts empty (5 years) */
    private const TOKEN_TTL_SECONDS = 157680000;

    public static function supportsTags(): bool
    {
        return Cache::getStore() instanceof TaggableStore;
    }

    public static function remember(array $tags, string $key, $ttl, \Closure $callback)
    {
        if (self::supportsTags()) {
            return Cache::tags($tags)->remember($key, $ttl, $callback);
        }

        return Cache::remember(self::versionedKey($tags, $key), $ttl, $callback);
    }

    public static function forget(array $tags, string $key): bool
    {
        if (self::supportsTags()) {
            return Cache::tags($tags)->forget($key);
        }

        return Cache::forget(self::versionedKey($tags, $key));
    }

    /**
     * Atomic counter under the tags. A new counter starts at 0 with $ttl (null = no expiry) and keeps that expiry
     * while it is incremented. Redis INCRBY on a tag store; elsewhere the read-add-write of the store runs under a
     * cache lock, because FileStore::increment is a plain get-then-put.
     */
    public static function increment(array $tags, string $key, int $by = 1, $ttl = null): int
    {
        if (self::supportsTags()) {
            $tagged = Cache::tags($tags);
            // with a ttl the store's own atomic add (SET NX EX) starts the counter; without one INCRBY creates it at 0
            // (Repository::add with no ttl is a get-then-put and would race)
            if ($ttl !== null) {
                $tagged->add($key, 0, $ttl);
            }

            return (int) $tagged->increment($key, $by);
        }

        $full = self::versionedKey($tags, $key);
        $bump = static function () use ($full, $by, $ttl): int {
            $ttl === null ? Cache::add($full, 0) : Cache::add($full, 0, $ttl);

            return (int) Cache::increment($full, $by);
        };

        return Cache::getStore() instanceof \Illuminate\Contracts\Cache\LockProvider
            ? Cache::lock('lock:' . $full, 5)->block(5, $bump)
            : $bump();
    }

    public static function flush(array $tags): void
    {
        if (self::supportsTags()) {
            Cache::tags($tags)->flush();

            return;
        }

        foreach ($tags as $tag) {
            Cache::forever(self::tokenKey($tag), bin2hex(random_bytes(8)));
        }
    }

    private static function tokenKey(string $tag): string
    {
        return 'tagged_cache_token:' . $tag;
    }

    private static function versionedKey(array $tags, string $key): string
    {
        $parts = [];
        foreach ($tags as $tag) {
            $k = self::tokenKey($tag);
            $token = Cache::get($k);
            if ($token === null) {
                // with a ttl, add() is the store's own atomic add; with none it is get-then-put, so two processes
                // could each plant a token and write under keys the other never reads (a race test lost counts)
                Cache::add($k, bin2hex(random_bytes(8)), self::TOKEN_TTL_SECONDS);
                $token = Cache::get($k) ?? '0';
            }
            $parts[] = $tag . '.' . $token;
        }

        return 'tagged:' . implode('|', $parts) . ':' . $key;
    }
}
