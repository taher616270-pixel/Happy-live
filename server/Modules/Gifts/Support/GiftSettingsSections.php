<?php

namespace Modules\Gifts\Support;

use Closure;

/**
 * The sections of the Gift Settings page that an add-on of the gifts feature contributes (the lucky gifts add-on draws its own
 * economy form there). The page asks for them in registration order; with no add-on installed the page is the combo and
 * platform-share sections alone.
 *
 *   GiftSettingsSections::register('lucky', 'lucky_gifts', fn (): string => view('lucky_gifts::settings_section', [...])->render());
 *
 * A name is registered once: another owner taking it is a LogicException at boot; the same owner again (a provider booting
 * twice in one process) replaces quietly. The closure keeps no state: the worker lives for thousands of requests.
 */
final class GiftSettingsSections
{
    /** @var array<string,array{owner:string,render:Closure}> */
    private static array $sections = [];

    public static function register(string $name, string $owner, Closure $render): void
    {
        if (isset(self::$sections[$name]) && self::$sections[$name]['owner'] !== $owner) {
            throw new \LogicException("gift settings section '{$name}' is already taken by '" . self::$sections[$name]['owner'] . "'");
        }
        self::$sections[$name] = ['owner' => $owner, 'render' => $render];
    }

    /** The html of every registered section, in registration order. */
    public static function render(): string
    {
        $html = '';
        foreach (self::$sections as $section) {
            $html .= (string) ($section['render'])();
        }

        return $html;
    }

    public static function has(string $name): bool
    {
        return isset(self::$sections[$name]);
    }

    /** test seam */
    public static function flush(): void
    {
        self::$sections = [];
    }
}
