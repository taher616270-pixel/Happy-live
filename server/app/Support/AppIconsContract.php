<?php

declare(strict_types=1);

namespace App\Support;

/**
 * docs/app-icons.json: the contract between the server and the app about the icons the panel may replace. It lists every icon a feature names in its
 * feature.json (slots.app_icons) and the base's own (the bottom bar's seven slots, a pair each), with what the app needs to draw it (tint, size,
 * formats, rtl_flip) and what the tests compare: the app's bundled file (`asset`) and the sha256 of the server's copy of it (`default`, published from
 * Resources/public), which must be the same picture. Read from the files, not from the database or the features that are switched on, so every checkout
 * builds the same file: `php tools/app-icons-contract.php` writes it, a test fails when it is not what that writes.
 */
final class AppIconsContract
{
    public const SLOTS = 7;

    public const FILE = 'docs/app-icons.json';

    /** @return array{version:int,icons:list<array<string,mixed>>} */
    public static function build(string $root): array
    {
        $icons = [];
        for ($slot = 1; $slot <= self::SLOTS; $slot++) {
            foreach (['active', 'inactive'] as $state) {
                $icons[] = [
                    'key' => AppIcons::NAV_PREFIX . $slot . '.' . $state, 'feature' => 'base', 'surface' => 'nav', 'tint' => 'none',
                    'size' => 192, 'formats' => ['webp', 'png'], 'max_kb' => 64, 'rtl_flip' => false, 'asset' => null, 'default' => null, 'sha256' => null,
                ];
            }
        }
        $manifests = glob(rtrim($root, '/\\') . '/Modules/*/feature.json') ?: [];
        sort($manifests);
        foreach ($manifests as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            $slug = is_array($m) ? ($m['slug'] ?? null) : null;
            foreach ((array) ($m['slots']['app_icons'] ?? []) as $item) {
                if (! is_string($slug) || ! is_array($item) || ! is_string($item['key'] ?? null)) {
                    continue;
                }
                $source = is_string($item['default'] ?? null) ? dirname($file) . '/Resources/public/' . $item['default'] : null;
                $icons[] = [
                    'key' => $item['key'], 'feature' => $slug, 'surface' => (string) ($item['surface'] ?? ''), 'tint' => (string) ($item['tint'] ?? ''),
                    'size' => (int) ($item['size'] ?? 192), 'formats' => array_values((array) ($item['formats'] ?? [])),
                    'max_kb' => (int) ($item['max_kb'] ?? (in_array('svg', (array) ($item['formats'] ?? []), true) ? 24 : 64)),
                    'rtl_flip' => (bool) ($item['rtl_flip'] ?? false), 'asset' => $item['asset'] ?? null, 'default' => $item['default'] ?? null,
                    'sha256' => $source !== null && is_file($source) ? hash('sha256', self::normalised((string) file_get_contents($source), (string) $item['default'])) : null,
                ];
                if (($item['hidden_in_base'] ?? false) === true) {
                    $icons[array_key_last($icons)]['hidden_in_base'] = true;
                }
                if (is_array($item['ratio'] ?? null)) {
                    // only an icon with a ratio carries these: the others' lines stay as they were
                    $icons[array_key_last($icons)] += ['ratio' => array_values($item['ratio']), 'min_width' => (int) ($item['min_width'] ?? AppIconFile::MIN_SIDE), 'max_width' => (int) ($item['max_width'] ?? AppIconFile::MAX_SIDE)];
                }
            }
        }
        usort($icons, fn ($a, $b) => strcmp($a['key'], $b['key']));

        return ['version' => 1, 'icons' => $icons];
    }

    /** an svg is hashed with LF line ends so a checkout with CRLF has the same hash */
    private static function normalised(string $bytes, string $path): string
    {
        return str_ends_with($path, '.svg') ? str_replace("\r\n", "\n", $bytes) : $bytes;
    }

    public static function render(array $contract): string
    {
        return json_encode($contract, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
}
