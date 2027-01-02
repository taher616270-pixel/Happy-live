<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The public files a feature owns (its animations, its logos, its card art, its screens' css/js): they live in
 * Modules/<Module>/Resources/public/<path> and are copied to public/<path> when the feature is installed (feature:install,
 * and `php artisan feature:assets` for every enabled feature), and taken away again when it is removed. The path under public/
 * is the path of the URL the data already stores, so nothing stored has to change.
 *
 * A file already at the destination is replaced only by a different version of the same feature file; one that the owner
 * changed on purpose is a feature file all the same, so publishing keeps the packaged one in step. Removal deletes only what
 * still equals the packaged file and that no other enabled feature publishes too.
 */
final class FeatureAssets
{
    public const SOURCE = 'Resources/public';

    /** @return array<string,string> path under public/ (forward slashes) => absolute source file */
    public static function files(string $moduleDir): array
    {
        $root = rtrim(str_replace('\\', '/', $moduleDir), '/') . '/' . self::SOURCE;
        if (! is_dir($root)) {
            return [];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile()) {
                $path = str_replace('\\', '/', $file->getPathname());
                $out[substr($path, strlen($root) + 1)] = $path;
            }
        }
        ksort($out);

        return $out;
    }

    /** @return int how many files were written */
    public static function publish(string $moduleDir, ?string $publicPath = null): int
    {
        $public = rtrim(str_replace('\\', '/', $publicPath ?? public_path()), '/');
        // This host's public/ is read-only for the web user and feature
        // installs run in-process there: publishing must not fail the
        // install. Shipped public copies / module-file routes serve them.
        if (! is_writable($public)) {
            return 0;
        }
        $written = 0;
        foreach (self::files($moduleDir) as $relative => $source) {
            $target = $public . '/' . $relative;
            if (is_file($target) && hash_file('sha256', $target) === hash_file('sha256', $source)) {
                continue;
            }
            if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0775, true) && ! is_dir(dirname($target))) {
                throw new \RuntimeException("cannot create the folder of public/{$relative}");
            }
            if (! copy($source, $target)) {
                throw new \RuntimeException("cannot publish public/{$relative}");
            }
            $written++;
        }

        return $written;
    }

    /**
     * @param list<string> $stillPublishedBy module folders that stay enabled
     *
     * @return int how many files were removed
     */
    public static function unpublish(string $moduleDir, array $stillPublishedBy = [], ?string $publicPath = null): int
    {
        $public = rtrim(str_replace('\\', '/', $publicPath ?? public_path()), '/');
        $kept = [];
        foreach ($stillPublishedBy as $other) {
            $kept += self::files($other);
        }
        $removed = 0;
        foreach (self::files($moduleDir) as $relative => $source) {
            $target = $public . '/' . $relative;
            if (isset($kept[$relative]) || ! is_file($target) || hash_file('sha256', $target) !== hash_file('sha256', $source)) {
                continue;
            }
            if (@unlink($target)) {
                $removed++;
                for ($dir = dirname($target); $dir !== $public && @rmdir($dir); $dir = dirname($dir)) {
                    // an emptied folder goes too, up to public/ itself
                }
            }
        }

        return $removed;
    }
}
