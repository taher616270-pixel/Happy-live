<?php

use Carbon\Carbon;

// Split from app/helper/helpers.php.
// Portal URL builders, subdomain/runtime checks, and route naming.
// Bodies unchanged.

if (!function_exists('asset_versioned')) {

    /**
     * asset() plus ?v=<content hash> for public files that change between
     * deploys (css/engine-skin.css, js/laravel_admin.js). The web server gives
     * /css and /js a long Cache-Control only when the URL carries ?v=, so a
     * changed file must change its URL.
     * Memoised per worker: the files are baked into the image, so a deploy
     * restarts the workers and recomputes.
     */
    function asset_versioned(string $path): string
    {
        // keyed by the file's modification time too: a long-lived worker (Octane) that is not restarted by a deploy would otherwise keep
        // answering the version of the file it first saw, and browsers cache a stylesheet for a week under that address
        static $versions = [];
        $file = public_path($path);
        $key = $path . '|' . (is_file($file) ? (string) filemtime($file) : '-');
        if (!array_key_exists($key, $versions)) {
            $versions[$key] = is_file($file) ? substr((string) md5_file($file), 0, 10) : null;
        }

        return asset($path) . ($versions[$key] !== null ? '?v=' . $versions[$key] : '');
    }
}

if (!function_exists('portal_url')) {
    /**
     * The URL of a path inside a registered panel (AuthenticateWeb::registerPortal): its prefix is config("<key>.route.prefix"), else the
     * segment the panel registered. A panel registered with `always_secure` is always https; the others are https in production or when
     * config("<key>.https") / config("<key>.secure") says so. The features that own a panel name this helper for their own use.
     */
    function portal_url(string $portal, $path = '', $parameters = [], $secure = null)
    {
        if (\Illuminate\Support\Facades\URL::isValidUrl($path)) {
            return $path;
        }

        $row = \App\Http\Middleware\AuthenticateWeb::portal($portal);
        $base = trim(config("{$portal}.route.prefix", $row['segment'] ?? $portal), '/');

        if (! empty($row['always_secure'])) {
            return secure_url($base . '/' . trim($path, '/'), $parameters);
        }

        $secure = $secure ?? (config("{$portal}.https") || config("{$portal}.secure"));

        if (app()->environment(['production', 'Production'])) {
            return secure_url($base . '/' . trim($path, '/'), $parameters);
        }

        return url($base . '/' . trim($path, '/'), $parameters, $secure);
    }
}

if (!function_exists('dashboardName')) {
    /** 'admin', or the segment of the scoped panel (AuthenticateWeb `tenant`) the request is inside. */
    function dashboardName()
    {
        foreach (\App\Http\Middleware\AuthenticateWeb::tenantSegments() as $segment) {
            if (request()->is($segment . '/*')) {
                return $segment;
            }
        }

        return 'admin';
    }
}

if (!function_exists('getToday')) {
    function getToday(): array
    {
        return [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()];
    }
}
