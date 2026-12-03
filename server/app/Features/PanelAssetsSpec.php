<?php

declare(strict_types=1);

namespace App\Features;

/**
 * slots.panel_assets: {"css": ["css/x.css"], "js": ["js/x.js"]} - the panel files a feature owns (its screens' own player, style).
 * Each value is a path inside public/ of a file the feature publishes with FeatureAssets (Resources/public/<path>); never a link,
 * never outside public/. The base loads them in one place (App\Admin\Support\FeaturePanelAssets), after its own bundles.
 */
final class PanelAssetsSpec
{
    public const TYPES = ['css', 'js'];

    public const MAX_PER_TYPE = 20;

    /** @return list<array{code:string,path:string,message:string}> */
    public static function problems(mixed $value): array
    {
        $v = [];
        foreach ((array) $value as $type => $list) {
            if (! in_array($type, self::TYPES, true)) {
                $v[] = self::v("slots.panel_assets.{$type}", "panel_assets has only css and js, not '{$type}'");
                continue;
            }
            if (! is_array($list) || ($list !== [] && ! array_is_list($list))) {
                $v[] = self::v("slots.panel_assets.{$type}", "{$type} must be a list of paths");
                continue;
            }
            if (count($list) > self::MAX_PER_TYPE) {
                $v[] = self::v("slots.panel_assets.{$type}", "at most " . self::MAX_PER_TYPE . " {$type} files");
            }
            foreach ($list as $i => $path) {
                $why = self::pathProblem($path, $type);
                if ($why !== null) {
                    $v[] = self::v("slots.panel_assets.{$type}.{$i}", $why);
                }
            }
        }

        return $v;
    }

    public static function pathProblem(mixed $path, string $type): ?string
    {
        if (! is_string($path) || $path === '') {
            return 'the path must be a non-empty string';
        }
        if (str_contains($path, '..')) {
            return "'{$path}' must not contain '..'";
        }
        if (str_contains($path, '//') || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('#^[A-Za-z][A-Za-z0-9+.-]*:#', $path) === 1) {
            return "'{$path}' must be a path inside public/, not a link or an absolute path";
        }
        if (preg_match('#^[A-Za-z0-9_][A-Za-z0-9_./-]*$#D', $path) !== 1) {
            return "'{$path}' has characters a plain file path never needs";
        }
        if (! str_ends_with($path, '.' . $type)) {
            return "'{$path}' must be a .{$type} file";
        }

        return null;
    }

    private static function v(string $path, string $message): array
    {
        return ['code' => 'panel_assets', 'path' => $path, 'message' => $message];
    }
}
