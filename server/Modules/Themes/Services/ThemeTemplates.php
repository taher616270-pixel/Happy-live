<?php

declare(strict_types=1);

namespace Modules\Themes\Services;

/**
 * The ready-made templates the panel offers (Classic, Naqi, Asri, Zujaji, Mico, Naddy Star, V-One): a name and a look per page, one file each in
 * Resources/presets. Every server offers every template (a theme is public, it is not kept for the client it was first made for). A template only makes a theme: the theme is then the admin's own.
 */
final class ThemeTemplates
{
    /** @return list<array{key:string,name:string,looks:array<string,string>}> */
    public static function all(): array
    {
        $out = [];
        foreach (glob(module_path('Themes', 'Resources/presets') . '/*.json') ?: [] as $file) {
            $t = json_decode((string) file_get_contents($file), true);
            if (is_array($t) && is_string($t['name'] ?? null) && is_array($t['looks'] ?? null)) {
                $out[] = ['key' => basename($file, '.json'), 'name' => $t['name'], 'looks' => $t['looks']];
            }
        }

        return $out;
    }

    /** @return array<string,string> point => look id of one template ([] when there is none of that name) */
    public static function looksOf(string $key): array
    {
        foreach (self::all() as $t) {
            if ($t['key'] === $key) {
                return $t['looks'];
            }
        }

        return [];
    }

    /** The roles the panel shows beside a template, so the admin can use the same shades in the designs inside the app. */
    public const SHOWN_ROLES = ['background', 'card', 'text', 'text_secondary', 'primary', 'on_primary', 'secondary', 'header', 'on_header', 'nav_background', 'nav_active', 'nav_inactive'];

    /**
     * The colours of a template, both looks, by role (the ones in [SHOWN_ROLES]): a named theme has its own fixed ones (Resources/palettes, the same as the app's), the default
     * theme wears the panel's own, as they are now.
     *
     * @return array{light:array<string,string>,dark:array<string,string>,fixed:bool}
     */
    public static function palette(string $key, ?string $file = null): array
    {
        $file ??= module_path('Themes', "Resources/palettes/{$key}.json");
        $fixed = is_file($file);
        $both = $fixed ? json_decode((string) file_get_contents($file), true) : \App\Support\PanelColors::resolved();
        $out = [];
        foreach (['light', 'dark'] as $mode) {
            $roles = array_intersect_key((array) ($both[$mode] ?? []), array_flip(self::SHOWN_ROLES));
            $out[$mode] = array_map(static fn ($hex): string => strtoupper((string) $hex), $roles);
        }

        return $out + ['fixed' => $fixed];
    }
}
