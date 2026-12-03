<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * What still draws the panel outside the kit (ONE presentation, the kit): the CSS and scripts PHP injects into a page
 * (Admin::style / Admin::script / Admin::css / Admin::js), the libraries under public/vendor, and the legacy markup of the admin views
 * (Bootstrap 3 grid and box classes, form-control, btn btn-*, style="…", <style>).
 */
final class PanelPresentationScanner
{
    private const INJECT = '/\bAdmin::(style|script|css|js)\s*\(/';

    /** the markers of a view that is not on the kit; each is counted per file */
    private const LEGACY_VIEW = [
        'bootstrap_grid' => '/\bcol-(?:xs|sm|md|lg)-\d/',
        'adminlte_box' => '/class="[^"]*\bbox(?:-[a-z]+)?\b/',
        'bootstrap_button' => '/\bbtn(?:-(?:default|primary|success|info|warning|danger|sm|xs|lg|circle))+\b/',
        'form_control' => '/\bform-control\b/',
        // a style that only hands the kit a runtime value (style="--c:#112233", style="--w:40") is not presentation: the look is the kit's
        'style_attribute' => '/\sstyle="(?!(?:--[\w-]+:[^;"]*;?\s*)+")/',
        'style_block' => '/<style\b/',
        'icheck' => '/icheck/i',
        'bootstrap_js' => '/data-toggle=|data-dismiss=|data-target=|\.(?:modal|dropdown|tooltip|popover|collapse)\(/',
        'jquery' => '/\$\(|jQuery|\$\.(?:ajax|get|post|pjax)/',
        'hex_colour' => '/(?<![&\w\/=])#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/',
    ];

    /**
     * the panel's own stylesheets (the kit): every other file in public/css is legacy, goes down to nothing and none is added.
     * panel-engine.css (the Bootstrap 3 / AdminLTE vocabulary the engine prints, in tokens) and panel-widgets.css (the engine's date pickers,
     * grid switches, menu tree ...) replace the vendor stylesheets the panel no longer loads; they are kit, written on the tokens.
     */
    public const KIT_CSS = ['panel-kit.css', 'panel-shell.css', 'panel-engine.css', 'panel-widgets.css'];

    /** the skin of the laravel-admin engine (Bootstrap 3 / AdminLTE markup it prints): exempt like the engine's libraries, written down in the baseline's 'engine' reason */
    public const ENGINE_SKIN = 'engine-skin.css';

    /**
     * Views that are not the panel: the token sources (the one place a colour is written, resources/views/css) and the mail templates (an e-mail
     * client reads inline styles and nothing else).
     */
    private const NOT_THE_PANEL = ['resources/views/css/', 'resources/views/vendor/mail/', 'resources/views/emails/', 'resources/views/mail/'];

    /** @return array<string, int> the non-kit stylesheets of public/css => bytes */
    public static function legacyCss(string $root): array
    {
        $out = [];
        foreach (glob($root . '/public/css/*.css') ?: [] as $file) {
            if (! in_array(basename($file), [...self::KIT_CSS, self::ENGINE_SKIN], true)) {
                $out[basename($file)] = (int) filesize($file);
            }
        }
        ksort($out);

        return $out;
    }

    /** @return array<string, array<string, int>> file => ['style'|'script'|'css'|'js' => count] for app/ */
    public static function injections(string $root): array
    {
        $out = [];
        foreach (['app'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                $code = self::withoutComments((string) file_get_contents($file->getPathname()));
                if (preg_match_all(self::INJECT, $code, $m) > 0) {
                    $rel = ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root))), '/');
                    $out[$rel] = array_count_values($m[1]);
                    ksort($out[$rel]);
                }
            }
        }
        ksort($out);

        return $out;
    }

    /** @return list<string> the directories of public/vendor */
    public static function libraries(string $root): array
    {
        $dirs = array_map('basename', glob($root . '/public/vendor/*', GLOB_ONLYDIR) ?: []);
        sort($dirs);

        return $dirs;
    }

    /** @return array<string, array<string, int>> view => marker => count, for every view of the base (resources/views: the pages, the kit's components, the vendor/admin overrides) */
    public static function views(string $root): array
    {
        $out = [];
        foreach (['resources/views'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $rel = ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root))), '/');
                foreach (self::NOT_THE_PANEL as $prefix) {
                    if (str_starts_with($rel, $prefix)) {
                        continue 2;
                    }
                }
                $src = preg_replace(['#\{\{--.*?--\}\}#s', '#<!--.*?-->#s'], '', (string) file_get_contents($file->getPathname()));
                $counts = [];
                foreach (self::LEGACY_VIEW as $kind => $pattern) {
                    $n = preg_match_all($pattern, (string) $src);
                    if ($n > 0) {
                        $counts[$kind] = $n;
                    }
                }
                if ($counts) {
                    $out[ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root))), '/')] = $counts;
                }
            }
        }
        ksort($out);

        return $out;
    }

    private static function withoutComments(string $code): string
    {
        $out = '';
        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }
}
