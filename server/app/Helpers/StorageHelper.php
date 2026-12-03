<?php

namespace App\Helpers;

class StorageHelper
{
    /**
     * Get the full public URL for a stored file.
     *
     * Built from getDriverUrl() (app/helper/helpers.php) — the URL of the
     * default filesystem disk, sourced from .env. This is the SAME base every
     * other image-URL builder in the codebase uses; there is no second,
     * panel-editable source to drift out of sync with it.
     *
     * @param string|null $path The file path (can be relative or with storage prefix)
     * @return string The full public URL, or empty string if path is null/empty
     */
    public static function url(?string $path): string
    {
        if (empty($path)) {
            return '';
        }

        // If already a full URL, return as-is
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        // Remove any leading 'storage/' or '/storage/' prefix (legacy paths)
        $path = preg_replace('#^/?storage/#', '', $path);

        $baseUrl = getDriverUrl();

        return $baseUrl ? rtrim($baseUrl, '/') . '/' . ltrim($path, '/') : '';
    }

    /**
     * The inverse of url(): a value the installed app can still prefix itself.
     *
     * Some columns are written back absolute (official_messages.img can carry
     * such rows). The app pastes the storage base in
     * front of whatever it receives, so an absolute value renders as
     * ".../storage/https://.../storage/..." and 404s. Returning the absolute URL
     * from the API instead would fix the new app and break every installed one,
     * which reads these columns as relative — so the normalisation happens here,
     * on read, and the wire format stays exactly what it has always been.
     *
     * Only an absolute URL under one of THIS install's own media bases is
     * rewritten. Everything else — relative paths, and absolute URLs pointing at
     * another host — is returned byte-for-byte, including null, so no field
     * changes type or value for data that was never broken.
     *
     * A foreign host is deliberately left alone: stripping its base would yield
     * a path this install would resolve against its own storage, which either
     * 404s exactly as it does today or, worse, serves a different tenant's file
     * that happens to sit at the same path. Those rows are a data leak to be
     * listed by an audit query and corrected, not something to paper over on
     * every request.
     */
    public static function relative(?string $path): ?string
    {
        if ($path === null || $path === '' || ! preg_match('#^https?://#i', $path)) {
            return $path;
        }

        // Compared without the scheme: rows written when APP_URL still said
        // http:// are the same file as the https:// base serving them today.
        $value = preg_replace('#^https?://#i', '', $path);

        foreach (self::mediaBaseUrls() as $base) {
            $prefix = rtrim(preg_replace('#^https?://#i', '', $base), '/');

            if ($prefix !== '' && str_starts_with(strtolower($value), strtolower($prefix) . '/')) {
                return ltrim(substr($value, strlen($prefix) + 1), '/');
            }
        }

        return $path;
    }

    /**
     * Every base this install has served media from, newest first.
     *
     * getDriverUrl() is the live one. The public-disk URL (APP_URL.'/storage')
     * is listed beside it because it is what the local driver falls back to and
     * what rows carry on an install that has since moved its default disk — all
     * of them derive from that install's own APP_URL, so nothing here is pinned
     * to a single deployment.
     *
     * @return list<string>
     */
    private static function mediaBaseUrls(): array
    {
        $bases = [
            getDriverUrl(),
            config('filesystems.disks.public.url'),
            rtrim((string) config('app.url'), '/') . '/storage',
        ];

        return array_values(array_unique(array_filter($bases, fn($base) => is_string($base) && $base !== '')));
    }

    /**
     * Get URLs for multiple paths at once
     *
     * @param array|null $paths Array of file paths
     * @return array Array of full URLs
     */
    public static function urls(?array $paths): array
    {
        if (empty($paths)) {
            return [];
        }

        return array_map(fn($path) => self::url($path), $paths);
    }
}
