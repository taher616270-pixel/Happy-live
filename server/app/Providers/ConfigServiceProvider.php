<?php

namespace App\Providers;

use App\Helpers\CacheHelper;
use App\Helpers\Common;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;

class ConfigServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Hermetic build: warming these caches opens DB + cache (Redis)
        // connections during boot, which package:discover / view:cache trigger
        // at image-build time when no services are up (getaddrinfo for "redis"
        // fails, DB refused). Guard so a clean build never depends on a running
        // stack; at runtime the services are always present and this behaves
        // exactly as before (the values are re-warmed on the first real request).
        try {
            CacheHelper::cacheConfig();
        } catch (\Throwable $e) {
            // no services during build — skip warm-up, runtime will populate.
        }
    }
}
