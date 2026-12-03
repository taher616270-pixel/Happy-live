<?php

/**
 * Puts the third-party panel files where the layout and the bundle build read
 * them: public/vendor/laravel-admin and public/vendor/laravel-admin-ext/*.
 *
 * They are copies of composer packages, so git does not carry them (they are
 * ignored). composer runs this after every autoload dump (install, update,
 * dump-autoload, also the Docker build, which runs install with --no-scripts
 * and dumps the autoloader afterwards). It needs no framework boot.
 *
 * Same files `php artisan vendor:publish --tag=laravel-admin-assets --force`
 * writes, then tools/panel-assets/overrides/laravel-admin on top: the few files
 * this panel changes from the package. Only files that differ are written.
 */

$root = dirname(__DIR__, 2);

$slash = static fn (string $p): string => str_replace('\\', '/', $p);

$copy = static function (string $from, string $to, string $unless = '') use ($slash): int {
    if (! is_dir($from)) {
        return 0;
    }
    $base = rtrim($slash($from), '/');
    $n = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $src = $slash($file->getPathname());
        $rel = substr($src, strlen($base) + 1);
        $dest = $to . '/' . $rel;
        if ($unless !== '' && is_file($unless . '/' . $rel)) {
            continue;
        }
        if (is_file($dest) && md5_file($dest) === md5_file($src)) {
            continue;
        }
        if (! is_dir(dirname($dest))) {
            mkdir(dirname($dest), 0775, true);
        }
        copy($src, $dest);
        $n++;
    }

    return $n;
};

$written = 0;
$written += $copy($root . '/vendor/encore/laravel-admin/resources/assets', $root . '/public/vendor/laravel-admin', __DIR__ . '/overrides/laravel-admin');
$written += $copy($root . '/vendor/laravel-admin-ext/grid-sortable/resources/assets', $root . '/public/vendor/laravel-admin-ext/grid-sortable');
$written += $copy(__DIR__ . '/overrides/laravel-admin', $root . '/public/vendor/laravel-admin');

echo "panel assets: {$written} file(s) written\n";
