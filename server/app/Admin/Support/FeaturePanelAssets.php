<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Features\FeatureRegistry;
use App\Features\PanelAssetsSpec;
use Illuminate\Support\HtmlString;

/**
 * The panel files features declare in slots.panel_assets, loaded in one place after the base bundles (the layout calls tags()).
 * Only features the registry holds (enabled, valid, requirements met) are read, so a switched-off feature loads nothing; a path is
 * listed once however many features name it, and a file that is not published under public/ is skipped rather than a 404.
 * The URL carries the file's modification time, so a changed file is fetched again.
 */
final class FeaturePanelAssets
{
    /** @return list<string> public-relative paths, in feature order */
    public static function paths(string $type, ?FeatureRegistry $registry = null): array
    {
        if (! in_array($type, PanelAssetsSpec::TYPES, true)) {
            return [];
        }
        $registry ??= FeatureRegistry::make();
        $out = [];
        foreach ($registry->order() as $slug) {
            foreach ((array) ($registry->get($slug)['slots']['panel_assets'][$type] ?? []) as $path) {
                if (PanelAssetsSpec::pathProblem($path, $type) === null && is_file(public_path($path))) {
                    $out[$path] = true;
                }
            }
        }

        return array_keys($out);
    }

    public static function tags(string $type, ?FeatureRegistry $registry = null): HtmlString
    {
        $html = '';
        foreach (self::paths($type, $registry) as $path) {
            $url = e(asset($path) . '?v=' . (int) @filemtime(public_path($path)));
            $html .= $type === 'css' ? '<link rel="stylesheet" href="' . $url . '">' . "\n" : '<script src="' . $url . '"></script>' . "\n";
        }

        return new HtmlString($html);
    }
}
