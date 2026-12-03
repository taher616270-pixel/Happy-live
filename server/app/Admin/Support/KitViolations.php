<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * Where a feature's panel screens leave the kit (docs/PANEL-UI-KIT.md): the views of a module drawn with Bootstrap / AdminLTE markup, a style or a
 * colour of their own, jQuery, a raw table, or a script/style injected from PHP. Files only, no boot: give it the module's directory and it answers
 * a list of {file (relative to the module), line (real), message}. The patterns are those of the base ratchet (tests/Support/PanelPresentationScanner), with the word boundaries its jquery marker lost.
 */
final class KitViolations
{
    /** kind => pattern: the markers of a view that is not on the kit */
    public const PATTERNS = [
        'bootstrap_grid' => '/\bcol-(?:xs|sm|md|lg)-\d/',
        'adminlte_box' => '/class="[^"]*\bbox(?:-[a-z]+)?\b/',
        'bootstrap_button' => '/\bbtn(?:-(?:default|primary|success|info|warning|danger|sm|xs|lg|circle))+\b/',
        'form_control' => '/\bform-control\b/',
        // a style that only hands the kit a runtime value (style="--c:#112233", style="--w:40") is not presentation: the look is the kit's
        'style_attribute' => '/\sstyle="(?!(?:--[\w-]+:[^;"]*;?\s*)+")/',
        'style_block' => '/<style\b/',
        'icheck' => '/icheck/i',
        'bootstrap_js' => '/data-toggle=|data-dismiss=|data-target=|\.(?:modal|dropdown|tooltip|popover|collapse)\(/',
        'jquery' => '/\$\(|\bjQuery\b|\$\.(?:ajax|get|post|pjax)\b/',
        'hex_colour' => '/(?<![&\w\/=])#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/',
    ];

    /** what each kind says to the developer */
    public const MESSAGES = [
        'bootstrap_grid' => 'Bootstrap grid class (col-*): lay the page out with x-panel.card / form-section columns, not a grid of your own.',
        'adminlte_box' => 'AdminLTE box: use x-panel.card.',
        'bootstrap_button' => 'Bootstrap button (btn-*): use x-panel.button.',
        'form_control' => 'form-control: use x-panel.field with pnl-input / pnl-select / pnl-textarea.',
        'style_attribute' => 'Inline style: the look belongs to the kit (a runtime value may be handed over as style="--name:value").',
        'style_block' => '<style> block: a screen carries no CSS of its own; a new look is designed and enters the kit.',
        'icheck' => 'iCheck: use x-panel.switch-item / x-panel.choices.',
        'bootstrap_js' => 'Bootstrap plugin call (data-toggle / data-target / .modal()): use x-panel.modal, x-panel.drawer, x-panel.menu or x-panel.tabs.',
        'jquery' => 'jQuery in a view: use the kit components and data-* hooks (panel-kit.js), or plain JavaScript.',
        'hex_colour' => 'Hard-coded colour: use the kit tones (badge/stat-card tone) or a token.',
        'raw_table' => 'Raw <table>: use x-panel.table / x-panel.data-table (class pnl-table).',
        'injection' => 'Admin::style/script/css/js injected from PHP: the kit has the style, and behaviour goes in a data-* hook or the screen\'s own view.',
    ];

    /** the directories of a module that are not panel screens */
    private const SKIP_DIRS = ['/Tests/', '/vendor/', '/node_modules/', '/Database/', '/Resources/lang/', '/Resources/assets/', '/emails/', '/excel/', '/webview/', '/pdf/', '/mail/'];

    /** @return list<array{file: string, line: int, message: string}> */
    public static function scan(string $moduleDir): array
    {
        $root = rtrim(str_replace('\\', '/', $moduleDir), '/');
        if (! is_dir($root)) {
            return [];
        }

        $out = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $rel = ltrim(substr($path, strlen($root)), '/');
            foreach (self::SKIP_DIRS as $skip) {
                if (str_contains('/' . $rel, $skip)) {
                    continue 2;
                }
            }

            $isView = str_ends_with($path, '.blade.php');
            if (! $isView && ! str_ends_with($path, '.php')) {
                continue;
            }

            $source = (string) file_get_contents($path);
            if ($isView) {
                $source = self::blank($source, ['#\{\{--.*?--\}\}#s', '#<!--.*?-->#s']);
                foreach (self::PATTERNS as $kind => $pattern) {
                    self::collect($out, $rel, $source, $pattern, self::MESSAGES[$kind]);
                }
                self::collect($out, $rel, $source, '/<table\b(?![^>]*\bpnl-table\b)/', self::MESSAGES['raw_table']);
            } else {
                self::collect($out, $rel, self::withoutComments($source), '/\bAdmin::(?:style|script|css|js)\s*\(/', self::MESSAGES['injection']);
            }
        }

        usort($out, fn (array $a, array $b) => [$a['file'], $a['line']] <=> [$b['file'], $b['line']]);

        return $out;
    }

    /** @param list<array{file: string, line: int, message: string}> $out */
    private static function collect(array &$out, string $rel, string $source, string $pattern, string $message): void
    {
        if (preg_match_all($pattern, $source, $m, PREG_OFFSET_CAPTURE) === 0) {
            return;
        }
        foreach ($m[0] as [, $offset]) {
            $out[] = ['file' => $rel, 'line' => substr_count($source, "\n", 0, $offset) + 1, 'message' => $message];
        }
    }

    /** the comments go, the line breaks inside them stay: a line number is still the file's */
    private static function blank(string $source, array $patterns): string
    {
        foreach ($patterns as $pattern) {
            $source = preg_replace_callback($pattern, fn (array $m) => str_repeat("\n", substr_count($m[0], "\n")), $source) ?? $source;
        }

        return $source;
    }

    private static function withoutComments(string $code): string
    {
        $out = '';
        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $out .= str_repeat("\n", substr_count($token[1], "\n"));

                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }
}
