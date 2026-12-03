<?php

namespace Tests\Support;

/**
 * Counts hand-made empty states, badges/pills/chips and boxed cards - the three things <x-panel.empty>, <x-panel.badge>
 * and <x-panel.card> replace - per file: class tokens in class="..." / class='...' (PHP-built HTML included) and CSS
 * selectors in inline <style>, Admin::style() strings and public/css.
 *
 * Framework classes are not counted (`card`, `box`, `badge`, `label`, `nav-pills`, Font Awesome `fa-*`), nor the
 * components' own `pnl-*`. The stat cards have their own stricter guard (NoAdHocStatCardsTest).
 */
final class PanelPrimitivesScanner
{
    private const FAMILIES = [
        'empty' => '[\w-]*empty-state[\w-]*',
        'badge' => '[\w-]*-(?:badge|pill|chip)|[\w-]*-meta-tag|feature-tag',
        'card' => '[\w-]*-card',
    ];

    /** @return array<string, array<string, int>> family => file => count */
    public static function measure(): array
    {
        $root = dirname(__DIR__, 2);
        $out = array_fill_keys(array_keys(self::FAMILIES), []);
        $attr = '/class\s*=\s*(["\'])((?:(?!\1).)*)\1/s';

        foreach (['resources/views', 'app', 'public/css'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $name = $f->getFilename();
                if (!str_ends_with($name, '.php') && !str_ends_with($name, '.css')) {
                    continue;
                }
                $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
                if (str_starts_with($rel, 'resources/views/components/panel/')) {
                    continue;
                }
                $src = (string) file_get_contents($f->getPathname());
                $src = preg_replace(['#\{\{--.*?--\}\}#s', '#<!--.*?-->#s', '#/\*.*?\*/#s'], '', $src);
                preg_match_all($attr, $src, $m);

                foreach (self::FAMILIES as $family => $names) {
                    $token = '/(?<![\w-])(?!pnl-|fa-|credit-card|[\w-]*stat-card|[\w-]*stat-box|summary-card|finance-card)(?:' . $names . ')(?![\w-])/';
                    $selector = '/(?<![\w-])\.(?!pnl-|fa-|credit-card|[\w-]*stat-card|[\w-]*stat-box|summary-card|finance-card)(?:' . $names . ')(?![\w-])/';
                    $n = preg_match_all($selector, $src);
                    foreach ($m[2] as $value) {
                        $n += preg_match_all($token, $value);
                    }
                    if ($n > 0) {
                        $out[$family][$rel] = $n;
                    }
                }
            }
        }
        foreach ($out as &$files) {
            ksort($files);
        }

        return $out;
    }
}
