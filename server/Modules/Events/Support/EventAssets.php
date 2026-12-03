<?php

declare(strict_types=1);

namespace Modules\Events\Support;

/**
 * The address of a file an event page serves from its plugin (its css, its pictures, its clips, its player): the plain address with the plugin's
 * version on it (`?v=1.5.0`). The files are served for a year (`Cache-Control: public, max-age=31536000, immutable`), so the first open of a page goes
 * to the network and the next ones are instant; a new version of the plugin is a new address, and the update reaches the user at once. The page's
 * own html is never cached long: its data changes.
 */
final class EventAssets
{
    /** @var array<string, string> module => version */
    private static array $versions = [];

    public static function version(string $module): string
    {
        return self::$versions[$module] ??= (string) (json_decode((string) @file_get_contents(module_path($module, 'feature.json')), true)['version'] ?? '0');
    }

    /** @param string $path the path under public, e.g. `events/charge_king/png/bg-page@2x.png` */
    public static function url(string $module, string $path): string
    {
        return asset($path) . '?v=' . rawurlencode(self::version($module));
    }
}
