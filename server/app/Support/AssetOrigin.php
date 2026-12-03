<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Routing\UrlGenerator;

/**
 * Where asset() points. Behind a reverse proxy that does not forward the public host, the app sees "localhost" as its own host and
 * every default image the panel builds with asset() (the placeholder avatar...) becomes https://localhost/images/... : a broken image
 * on a customer's panel. A real APP_URL is the install's own address, so assets are built from it
 * unless ASSET_URL already says otherwise.
 */
final class AssetOrigin
{
    private const LOCAL_HOSTS = ['', 'localhost', '127.0.0.1', '::1'];

    /** @return bool whether the asset origin was set from APP_URL */
    public static function apply(UrlGenerator $url, ?string $appUrl, ?string $assetUrl): bool
    {
        if ($assetUrl !== null && trim($assetUrl) !== '') {
            return false;
        }

        $host = strtolower((string) parse_url((string) $appUrl, PHP_URL_HOST));
        if (in_array($host, self::LOCAL_HOSTS, true)) {
            return false;
        }

        // the generator has no setter for the origin it was built with (ASSET_URL); this is the same field, set later
        $origin = rtrim((string) $appUrl, '/');
        (function () use ($origin): void {
            $this->assetRoot = $origin;
        })->call($url);

        return true;
    }
}
