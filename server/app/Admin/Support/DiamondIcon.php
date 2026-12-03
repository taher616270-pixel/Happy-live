<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Helpers\Common;

/**
 * The one way the panel draws a diamond. Each kind of diamond has its own picture setting (the admin uploads it on the owning feature's
 * settings page) and the feature that owns the kind registers it from its provider: the base knows no setting key.
 * A kind with no registered setting, or no picture yet, shows the stock gem icon. A screen never writes a stock diamond icon itself:
 * Blade pages use <x-panel.diamond kind="user">, a stat tile passes :image="DiamondIcon::url('user')", and PHP that builds markup calls html().
 * DiamondIconGuardTest holds the count of the stock icons still hard-coded.
 *
 * A picture is read once per kind per request (kept on the request, so a long-lived Octane worker never carries one over): a grid of
 * 100 rows asks for it 100 times.
 */
final class DiamondIcon
{
    public const FALLBACK_CLASS = 'fa fa-gem';

    private const MEMO = 'diamond_icon.url.';

    /** @var array<string, string> kind => the setting key holding its picture */
    private static array $settingKeys = [];

    /** The feature that owns a kind of diamond registers the setting key of its picture (e.g. `host` => `host_diamond_image`). */
    public static function register(string $kind, string $settingKey): void
    {
        self::$settingKeys[$kind] = $settingKey;
    }

    public static function unregister(string $kind): void
    {
        unset(self::$settingKeys[$kind]);
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_keys(self::$settingKeys);
    }

    /** The picture's address, or null when the kind has none (or is unknown): pass it as `image` and keep the icon class as the fallback. */
    public static function url(string $kind = 'user'): ?string
    {
        $key = self::$settingKeys[$kind] ?? null;
        if ($key === null) {
            return null;
        }
        $bag = request()->attributes;
        $memo = self::MEMO . $kind . '.' . $key;
        if ($bag->has($memo)) {
            return $bag->get($memo);
        }
        $path = Common::getSettingValue($key);
        $url = is_string($path) && trim($path) !== '' ? getImagePath($path) : null;
        $bag->set($memo, $url);

        return $url;
    }

    /** The diamond as inline markup that follows the surrounding font size. */
    public static function html(string $kind = 'user'): string
    {
        $url = self::url($kind);
        if ($url === null) {
            return '<i class="' . self::FALLBACK_CLASS . '" aria-hidden="true"></i>';
        }

        return '<img class="pnl-diamond" src="' . e($url) . '" alt="" aria-hidden="true" loading="lazy" style="height:1.1em;width:auto;vertical-align:-.15em">';
    }
}
