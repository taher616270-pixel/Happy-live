<?php

declare(strict_types=1);

namespace App\Support;

use App\Features\FeatureRegistry;

/**
 * N5 / S2: a feature's cache. Every key it writes lives under `feature.<slug>.` and the tag `feature:<slug>`, so
 * switching the feature off or removing it is flush() of that tag alone, and no feature can reach a base key
 * (data_user_*, all_settings...) or another feature's key through this class.
 *
 *   FeatureCache::for->remember('catalogue', 600, fn () => ...);
 *   FeatureCache::for('stats')->incr('hits.' . $itemId, 1, 3600);   // atomic
 */
final class FeatureCache
{
    /** a key below the prefix: lowercase segments joined by dots, no empty segment, no traversal */
    private const KEY_PATTERN = '/^[a-z0-9_-]+(\.[a-z0-9_-]+)*$/D';

    private function __construct(private readonly string $slug)
    {
    }

    public static function for(string $slug): self
    {
        if (! preg_match(FeatureRegistry::SLUG_PATTERN, $slug) || str_contains($slug, '__')) {
            throw new \InvalidArgumentException("FeatureCache: '{$slug}' is not a feature slug");
        }

        return new self($slug);
    }

    public function tag(): string
    {
        return 'feature:' . $this->slug;
    }

    /** the full cache key a short key is stored under */
    public function key(string $key): string
    {
        if (strlen($key) > 150 || ! preg_match(self::KEY_PATTERN, $key)) {
            throw new \InvalidArgumentException("FeatureCache({$this->slug}): '{$key}' is not a valid key (lowercase a-z 0-9 _ - segments joined by dots)");
        }

        return 'feature.' . $this->slug . '.' . $key;
    }

    /** @param \DateTimeInterface|\DateInterval|int|null $ttl */
    public function remember(string $key, $ttl, \Closure $callback): mixed
    {
        return TaggedCache::remember([$this->tag()], $this->key($key), $ttl, $callback);
    }

    public function forget(string $key): bool
    {
        return TaggedCache::forget([$this->tag()], $this->key($key));
    }

    /**
     * Atomic counter. A new counter starts at 0 and lives $ttl (null = until flush); later increments keep that expiry.
     *
     * On a store without tags (file, database) the increment runs under a cache lock waited for up to 5 s; under
     * heavier contention it throws Illuminate\Contracts\Cache\LockTimeoutException rather than lose a count (measured:
     * 8 of 2400 calls at 16 processes on the database store). Redis (tags) takes no lock. On Redis, a counter that
     * expires between the SET NX EX and the INCRBY is recreated without the ttl until the next flush (a sub-ms window).
     *
     * @throws \Illuminate\Contracts\Cache\LockTimeoutException
     * @param \DateTimeInterface|\DateInterval|int|null $ttl
     */
    public function incr(string $key, int $by = 1, $ttl = null): int
    {
        return TaggedCache::increment([$this->tag()], $this->key($key), $by, $ttl);
    }

    /** every key of this feature, and nothing else */
    public function flush(): void
    {
        TaggedCache::flush([$this->tag()]);
    }
}
