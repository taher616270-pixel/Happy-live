<?php

declare(strict_types=1);

namespace Modules\Themes\Services;

/**
 * The screenshots the panel shows for a look: real pictures taken from the app's own golden tests (light and dark), one per page and look, shipped in
 * Resources/public/theme-shots/<point>/<look>-<light|dark>.webp. A look with no picture there has none: the panel says so, it never draws a stand-in.
 * Also the header file each theme brings inside the app (Resources/public/theme-headers/<palette>_header.<ext>, copied from the app, keyed by the theme's palette).
 */
final class ThemeShots
{
    /** @return array{light:?string,dark:?string}|null the urls, or null when neither exists */
    public static function for(string $point, string $look): ?array
    {
        $out = [];
        foreach (['light', 'dark'] as $mode) {
            $rel = "theme-shots/{$point}/{$look}-{$mode}.webp";
            $out[$mode] = is_file(module_path('Themes', 'Resources/public/' . $rel)) ? asset($rel) : null;
        }

        return $out['light'] === null && $out['dark'] === null ? null : $out;
    }

    /** Pages that are drawn inside one screenshot of another page: the picture of the screen they sit on (the home carries its header, card, visitors counter and header picture; the room carries its top bar, comments and bottom bar). */
    private const SAME_SCREEN = [
        'voice_rooms.header' => 'voice_rooms.home',
        'voice_rooms.card' => 'voice_rooms.home',
        'voice_rooms.visitors' => 'voice_rooms.home',
        'voice_rooms.header_image' => 'voice_rooms.home',
        'voice_rooms.top_bar' => 'voice_rooms.room',
        'voice_rooms.comments' => 'voice_rooms.room',
        'voice_rooms.bottom_bar' => 'voice_rooms.room',
        'gifts.button' => 'gifts.sheet',
    ];

    /**
     * The picture of a whole template for one page (the app drawn with that template's palette and looks), shipped in Resources/public/shots/<template>/<point with _>-<light|dark>.webp
     * (taken from the app's screenshot tool, test/features/themes/theme_shots_tool_test.dart). A template that fixes the mode to light has only the light one.
     *
     * @return array{light:?string,dark:?string}|null
     */
    public static function forTemplate(string $template, string $point): ?array
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $template) || ! preg_match(DeclaredLooks::POINT, $point)) {
            return null;
        }
        $point = self::SAME_SCREEN[$point] ?? $point;
        $out = [];
        foreach (['light', 'dark'] as $mode) {
            $rel = 'shots/' . $template . '/' . str_replace('.', '_', $point) . "-{$mode}.webp";
            $out[$mode] = is_file(module_path('Themes', 'Resources/public/' . $rel)) ? asset($rel) : null;
        }

        return $out['light'] === null && $out['dark'] === null ? null : $out;
    }

    /** The template's picture of the page when the look is the one that template picks there, else the picture of the look itself. */
    public static function pick(string $point, string $look, ?string $template): ?array
    {
        if ($template !== null && (ThemeTemplates::looksOf($template)[$point] ?? null) === $look) {
            $t = self::forTemplate($template, $point);
            if ($t !== null) {
                return $t;
            }
        }

        return self::for($point, $look);
    }

    /** @return array{url:string,kind:string}|null the header file the app draws for this palette when the panel uploaded none; kind is `image` or `lottie` */
    public static function builtInHeader(?string $palette): ?array
    {
        if ($palette === null || ! preg_match('/^[a-z][a-z0-9_]*$/D', $palette)) {
            return null;
        }
        foreach (['webp' => 'image', 'png' => 'image', 'json' => 'lottie'] as $ext => $kind) {
            $rel = "theme-headers/{$palette}_header.{$ext}";
            if (is_file(module_path('Themes', 'Resources/public/' . $rel))) {
                return ['url' => asset($rel), 'kind' => $kind];
            }
        }

        return null;
    }
}
