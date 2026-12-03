<?php

namespace App\Admin\Support;

use Illuminate\Support\HtmlString;

/**
 * The admin panel's static CSS/JS, served as a few bundles instead of ~30
 * separate files.
 *
 * The bundles are built by tools/panel-assets (node, output committed under
 * public/build/panel because the production image has no node). What goes into
 * each bundle is declared once, in tools/panel-assets/assets.json; this class
 * reads that same file so the templates never repeat a file list.
 *
 * Anything a page registers that no bundle declares is not bundled: arrange()
 * lists it untouched and only swaps the bundled files for the bundle tag, at
 * the place the first of them used to be. (laravel-admin registers the assets
 * of every form field on every page, so the form-css/form-js bundles are the
 * same files on every request.)
 *
 * If a bundle file is missing, tag() falls back to the individual files, so a
 * forgotten build costs speed, not a broken panel. PanelAssetsBundleTest fails
 * in that case, and when a source changed without a rebuild.
 */
final class PanelAssets
{
    private const DEFINITION = 'tools/panel-assets/assets.json';

    private const MANIFEST = 'public/build/panel/manifest.json';

    /** @var array<string, array{type: string, sources: list<string|array{path: string, media: string}>}>|null */
    private static ?array $definition = null;

    /** @var array<string, array{file: string}>|null */
    private static ?array $manifest = null;

    /** @var array<string, string>|null path => why the panel does not load it */
    private static ?array $dropped = null;

    /** One short id of the panel's current bundles: the layout carries it and so does every pjax answer, so a page left open across a deploy reloads whole. */
    public static function version(): string
    {
        return substr(md5(json_encode(array_map(fn ($b) => $b['file'] ?? '', self::manifest()))), 0, 12);
    }

    /** The <link>/<script> tag(s) for one bundle. */
    public static function tag(string $bundle): HtmlString
    {
        $def = self::definition($bundle);
        $file = self::manifest()[$bundle]['file'] ?? null;

        if ($file !== null && is_file(public_path('build/panel/' . $file))) {
            return new HtmlString(self::element($def['type'], asset('build/panel/' . $file)));
        }

        $html = '';
        foreach ($def['sources'] as $source) {
            $path = is_array($source) ? $source['path'] : $source;
            $media = is_array($source) ? $source['media'] : null;
            $html .= self::element($def['type'], asset(self::publicRelative($path)), $media) . "\n";
        }

        return new HtmlString($html);
    }

    /**
     * The bundle file a page asked for under an address that no longer exists: a page cached by the browser before a deploy (Back, a tab left
     * open, bfcache) names the bundle it was built with, and every deploy replaces the hashed files. Answering the CURRENT file of that bundle
     * keeps such a page styled (the same classes) instead of falling back to the bare AdminLTE look.
     *
     * The answer is cached for five minutes under the retired address, so after a second deploy a proxy may hand out the previous
     * bundle for that long; the page's own address (the manifest's current hash) is never cached by this route.
     *
     * @return string|null the public path of the current file of the bundle named by "<bundle>.<hash>.<css|js>", null for anything else
     */
    public static function currentFileFor(string $requested): ?string
    {
        if (preg_match('/^([a-z][a-z0-9-]*)\.[0-9a-f]{10}\.(css|js)$/', $requested, $m) !== 1) {
            return null;
        }

        $file = self::manifest()[$m[1]]['file'] ?? null;

        return is_string($file) && str_ends_with($file, '.' . $m[2]) && is_file(public_path('build/panel/' . $file))
            ? public_path('build/panel/' . $file)
            : null;
    }

    /**
     * $assets as Admin::css()/Admin::js() hold them (relative paths or full
     * URLs), with every file that belongs to one of $bundles replaced by that
     * bundle's tag, at the place the first of its files was. Entries that
     * belong to no bundle (page-specific assets) come back unchanged, in order:
     * strings for the caller to print, HtmlString for a bundle.
     *
     * A bundle is always printed: when none of its files were registered (a
     * reset Admin asset list) it goes last instead of being lost.
     *
     * @param  iterable<string>  $assets
     * @param  list<string>  $bundles
     * @return list<string|HtmlString>
     */
    public static function arrange(iterable $assets, array $bundles): array
    {
        $assets = self::withoutDropped($assets);
        $owner = [];
        foreach ($bundles as $bundle) {
            foreach (self::sources($bundle) as $path) {
                $owner[$path] ??= $bundle;
            }
        }

        $out = [];
        $placed = [];
        foreach ($assets as $asset) {
            $bundle = $owner[self::normalise((string) $asset)] ?? null;

            if ($bundle === null) {
                $out[] = $asset;

                continue;
            }

            if (!isset($placed[$bundle])) {
                $placed[$bundle] = true;
                $out[] = self::tag($bundle);
            }
        }

        foreach ($bundles as $bundle) {
            if (!isset($placed[$bundle])) {
                $out[] = self::tag($bundle);
            }
        }

        return $out;
    }

    /**
     * $assets minus whatever the given bundles already carry (their tag is
     * printed elsewhere, e.g. head-js in the layout head).
     *
     * @param  iterable<string>  $assets
     * @param  list<string>  $bundles
     * @return list<string>
     */
    public static function withoutBundled(iterable $assets, array $bundles): array
    {
        $assets = self::withoutDropped($assets);
        $owned = [];
        foreach ($bundles as $bundle) {
            $owned += array_flip(self::sources($bundle));
        }

        $out = [];
        foreach ($assets as $asset) {
            if (!isset($owned[self::normalise((string) $asset)])) {
                $out[] = $asset;
            }
        }

        return $out;
    }

    /**
     * $assets minus the files assets.json lists under "dropped": laravel-admin registers them, the panel loads something else
     * instead (SweetAlert2 7 -> 11), and the reason is written next to the entry.
     *
     * @param  iterable<string>  $assets
     * @return list<string>
     */
    public static function withoutDropped(iterable $assets): array
    {
        $dropped = [];
        foreach (array_keys(self::dropped()) as $path) {
            $dropped[self::publicRelative($path)] = true;
        }

        $out = [];
        foreach ($assets as $asset) {
            if (!isset($dropped[self::normalise((string) $asset)])) {
                $out[] = $asset;
            }
        }

        return $out;
    }

    /** Public-relative paths of every file in the bundle. */
    public static function sources(string $bundle): array
    {
        return array_map(
            fn ($s) => self::publicRelative(is_array($s) ? $s['path'] : $s),
            self::definition($bundle)['sources']
        );
    }

    public static function forget(): void
    {
        self::$definition = null;
        self::$manifest = null;
        self::$dropped = null;
    }

    /** "https://host/js/x.js?v=2" and "js/x.js" are the same asset. */
    private static function normalise(string $asset): string
    {
        $parts = parse_url($asset) ?: [];

        // Another host's file is never one of ours, whatever its path. Ours is the
        // request host and the asset host (ASSET_URL may point at a CDN).
        if (isset($parts['host']) && !in_array($parts['host'], [request()->getHost(), parse_url(asset(''), PHP_URL_HOST)], true)) {
            return $asset;
        }

        return ltrim(urldecode($parts['path'] ?? $asset), '/');
    }

    private static function publicRelative(string $repoPath): string
    {
        return preg_replace('~^public/~', '', $repoPath);
    }

    private static function element(string $type, string $url, ?string $media = null): string
    {
        $url = e($url);

        if ($type === 'css') {
            return '<link rel="stylesheet" href="' . $url . '"' . ($media ? ' media="' . e($media) . '"' : '') . '>';
        }

        return '<script src="' . $url . '"></script>';
    }

    private static function definition(string $bundle): array
    {
        self::$definition ??= json_decode((string) file_get_contents(base_path(self::DEFINITION)), true, 512, JSON_THROW_ON_ERROR)['bundles'];

        return self::$definition[$bundle] ?? throw new \InvalidArgumentException("Unknown panel asset bundle [{$bundle}]");
    }

    /** @return array<string, string> */
    private static function dropped(): array
    {
        return self::$dropped ??= json_decode((string) file_get_contents(base_path(self::DEFINITION)), true, 512, JSON_THROW_ON_ERROR)['dropped'] ?? [];
    }

    private static function manifest(): array
    {
        if (self::$manifest === null) {
            $path = base_path(self::MANIFEST);
            self::$manifest = is_file($path)
                ? (json_decode((string) file_get_contents($path), true)['bundles'] ?? [])
                : [];
        }

        return self::$manifest;
    }
}
