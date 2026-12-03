<?php

namespace App\Support\Uploads;

/**
 * Registry of declared upload scopes. A scope slug is registered once; an unknown slug is refused. The base ships admin_media;
 * a feature registers its own (one may keep a legacy 'pre-sign' prefix, so old object names stay readable and writable).
 */
final class UploadScopes
{
    public const ADMIN_MEDIA = 'admin_media';

    /** the base's own object-key prefixes - a feature scope may never claim them (FeatureValidator reads these) */
    public const LEGACY_PRESIGN_PREFIX = 'pre-sign';

    public const ADMIN_MEDIA_PREFIX = 'files';

    public const RESERVED_PREFIXES = [self::LEGACY_PRESIGN_PREFIX, self::ADMIN_MEDIA_PREFIX];

    /** @var array<string, UploadScope> */
    private static array $scopes = [];

    public static function register(UploadScope $scope): UploadScope
    {
        self::boot();
        self::add($scope);

        return $scope;
    }

    public static function get(string $slug): UploadScope
    {
        self::boot();

        return self::$scopes[$slug] ?? throw new UnknownUploadScope("Upload scope '{$slug}' is not declared.");
    }

    public static function has(string $slug): bool
    {
        self::boot();

        return isset(self::$scopes[$slug]);
    }

    /** The scope whose prefix is the first segment of this object key, or null for a legacy / unscoped key. */
    public static function forObject(string $objectKey): ?UploadScope
    {
        self::boot();
        $first = explode('/', $objectKey, 2)[0];
        foreach (self::$scopes as $scope) {
            if ($scope->prefix === $first) {
                return $scope;
            }
        }

        return null;
    }

    public static function flush(): void
    {
        self::$scopes = [];
    }

    private static function boot(): void
    {
        if (isset(self::$scopes[self::ADMIN_MEDIA])) {
            return;
        }
        self::add(new UploadScope(self::ADMIN_MEDIA, 50 * 1024 * 1024, array_merge(
            ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'video/mp4'],
            array_keys(UploadMimes::storeOnly())
        ), self::ADMIN_MEDIA_PREFIX));
    }

    private static function add(UploadScope $scope): void
    {
        if (isset(self::$scopes[$scope->slug])) {
            throw new \LogicException("Upload scope '{$scope->slug}' is already registered.");
        }
        foreach (self::$scopes as $other) {
            if ($other->prefix === $scope->prefix) {
                throw new \LogicException("Upload prefix '{$scope->prefix}' already belongs to scope '{$other->slug}'.");
            }
        }
        self::$scopes[$scope->slug] = $scope;
    }
}
