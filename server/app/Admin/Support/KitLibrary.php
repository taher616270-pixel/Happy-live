<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * The catalogue behind the Kit Library page (admin/kit-library, for the platform administrator): every piece of the panel UI kit, drawn live, with
 * its name, when to use it, the code to copy and where it is used. A developer of a feature or an add-on opens it to find what already exists.
 *
 * One file per piece in resources/kit-library/<key>.kit:
 *
 *   name: x-panel.stat-card        what the piece is called in code
 *   group: Statistics & charts     the section of the page (one of GROUPS)
 *   when: One figure with ...      the one line that says when to use it
 *   class: pnl-skel                optional: the class(es) a piece without a component writes (a regex fragment); for the usage count
 *   note: ...                      optional: a warning line (a piece that is going away)
 *   ---
 *   # Title of an example
 *   <x-panel.stat-card ... />      the code: drawn as it is AND shown as it is
 *   ---
 *   # Next example
 *
 * A piece is a component when a file components/panel/<key>.blade.php exists; KitLibraryTest fails when a component has no file here, when a file here
 * names a component that is gone, and when an example does not render.
 */
final class KitLibrary
{
    /** the sections of the page, in order */
    public const GROUPS = ['Pages & layout', 'Statistics & charts', 'Tables & lists', 'Search & filters', 'Forms', 'Buttons & menus', 'Feedback & states', 'Overlays', 'People & profiles', 'Content & data'];

    public static function directory(): string
    {
        return base_path('resources/kit-library');
    }

    /** @return array<string, array{key: string, name: string, group: string, when: string, class: ?string, note: ?string, component: bool, examples: list<array{title: string, code: string}>}> */
    public static function entries(): array
    {
        $out = [];
        foreach (glob(self::directory() . '/*.kit') ?: [] as $file) {
            $key = basename($file, '.kit');
            $entry = self::parse($key, (string) file_get_contents($file));
            $out[$key] = $entry;
        }

        uasort($out, fn (array $a, array $b) => [array_search($a['group'], self::GROUPS, true), $a['key']] <=> [array_search($b['group'], self::GROUPS, true), $b['key']]);

        return $out;
    }

    /** @return array{key: string, name: string, group: string, when: string, class: ?string, note: ?string, component: bool, examples: list<array{title: string, code: string}>} */
    public static function parse(string $key, string $text): array
    {
        $blocks = preg_split('/^---\s*$/m', str_replace("\r\n", "\n", $text)) ?: [];
        $head = [];
        foreach (explode("\n", (string) array_shift($blocks)) as $line) {
            if (preg_match('/^(name|group|when|class|note):\s*(.*)$/', trim($line), $m) === 1) {
                $head[$m[1]] = trim($m[2]);
            }
        }

        $examples = [];
        foreach ($blocks as $block) {
            $block = trim($block, "\n");
            if (trim($block) === '') {
                continue;
            }
            $title = $key;
            if (preg_match('/^#\s*(.+)\n?/', $block, $m) === 1) {
                $title = trim($m[1]);
                $block = substr($block, strlen($m[0]));
            }
            $examples[] = ['title' => $title, 'code' => trim($block, "\n")];
        }

        return [
            'key' => $key,
            'name' => $head['name'] ?? ('x-panel.' . $key),
            'group' => $head['group'] ?? self::GROUPS[0],
            'when' => $head['when'] ?? '',
            'class' => $head['class'] ?? null,
            'note' => $head['note'] ?? null,
            'component' => is_file(resource_path('views/components/panel/' . $key . '.blade.php')),
            'examples' => $examples,
        ];
    }

    /**
     * An example drawn for the page: once for the light stage and once for the dark one. The dark copy gets other ids (and the attributes that point at an
     * id), so the page has no id twice and a tab, a menu or a modal of the dark copy works by itself.
     *
     * @return array{light: string, dark: string, error: ?string}
     */
    public static function render(string $code): array
    {
        try {
            $html = \Illuminate\Support\Facades\Blade::render($code);
        } catch (\Throwable $e) {
            return ['light' => '', 'dark' => '', 'error' => $e->getMessage()];
        }

        $html = self::localize($html);

        preg_match_all('/\bid="([^"]+)"/', $html, $ids);
        $dark = $html;
        foreach (array_unique($ids[1]) as $id) {
            $quoted = preg_quote($id, '/');
            $dark = preg_replace('/\b(id|for|aria-controls|aria-labelledby|aria-describedby|data-pane|data-drawer|data-modal|data-modal-close|form)="' . $quoted . '"/', '$1="' . $id . '-dark"', $dark) ?? $dark;
            $dark = preg_replace('/href="#' . $quoted . '"/', 'href="#' . $id . '-dark"', $dark) ?? $dark;
        }

        return ['light' => $html, 'dark' => $dark, 'error' => null];
    }

    /**
     * The words of a drawn sample in the panel's language: the code of an example stays as written (it is what a developer copies), but what the sample
     * SHOWS - the title of a card, a label, a button, a row of a table - is read through the translator like every other text of the panel. A text counts only
     * when it is the whole text of a node (or of title, placeholder, aria-label, alt, data-label) and the language file has it.
     */
    public static function localize(string $html): string
    {
        $say = function (string $text): string {
            $plain = trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5));
            if ($plain === '' || preg_match('/[A-Za-z]{2}/', $plain) !== 1) {
                return $text;
            }
            $said = __($plain);

            return ! is_string($said) || $said === $plain ? $text : (string) preg_replace_callback('/\S(?:.*\S)?/s', fn () => e($said), $text, 1);
        };

        $html = preg_replace_callback('~(<(script|style)\b.*?</\2>)|>([^<>]+)<~is', fn (array $m) => ($m[1] ?? '') !== '' ? $m[0] : '>' . $say($m[3]) . '<', $html) ?? $html;

        // what a text box holds is a sample too (a radio, a checkbox or a hidden field keeps its value: it is what the form would send)
        $html = preg_replace_callback('~<input\b[^>]*>~', function (array $m) use ($say): string {
            if (preg_match('~\btype="(?:radio|checkbox|hidden|submit|button|reset|color|range)"~', $m[0]) === 1) {
                return $m[0];
            }

            return preg_replace_callback('~\bvalue="([^"]*)"~', fn (array $v) => 'value="' . $say($v[1]) . '"', $m[0]) ?? $m[0];
        }, $html) ?? $html;

        // the hints of a stat card's periods travel as JSON in one attribute: they are shown by the card's script, so they are said here
        $html = preg_replace_callback('~data-period-data="([^"]*)"~', function (array $m) use ($say): string {
            $data = json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true);
            if (! is_array($data)) {
                return $m[0];
            }
            foreach ($data as $period => $figures) {
                if (is_array($figures) && isset($figures['hint']) && is_string($figures['hint'])) {
                    $data[$period]['hint'] = trim(html_entity_decode($say($figures['hint']), ENT_QUOTES | ENT_HTML5));
                }
            }

            return 'data-period-data="' . e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT)) . '"';
        }, $html) ?? $html;

        return preg_replace_callback('~\b(title|placeholder|aria-label|alt|data-label)="([^"]*)"~', fn (array $m) => $m[1] . '="' . $say($m[2]) . '"', $html) ?? $html;
    }

    /** @return list<string> the names of the kit's components (the files of components/panel) */
    public static function components(): array
    {
        $names = array_map(fn ($f) => basename($f, '.blade.php'), glob(resource_path('views/components/panel/*.blade.php')) ?: []);
        sort($names);

        return $names;
    }

    /** @return array<string, string> entry key => the class pattern of a piece that is no component */
    public static function patternClasses(): array
    {
        $out = [];
        foreach (self::entries() as $key => $entry) {
            if (! $entry['component'] && $entry['class'] !== null) {
                $out[$key] = '/' . str_replace('/', '\/', $entry['class']) . '/';
            }
        }

        return $out;
    }

    /**
     * @return array<string, array{count: int, screens: list<string>}> where each piece is used: the scan of the views of what is installed
     *         (resources/kit-library/usage.json, not in the repository: written on first use, rebuilt by tools/panel-assets/kit-usage.php)
     */
    public static function usage(): array
    {
        $file = self::directory() . '/usage.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (is_array($data['pieces'] ?? null)) {
            return $data['pieces'];
        }

        $pieces = KitUsage::scan(base_path(), self::components(), self::patternClasses());
        @file_put_contents($file, json_encode(['about' => 'Where the panel UI kit is used: a scan of the views of what is installed. Rebuild with php tools/panel-assets/kit-usage.php', 'pieces' => $pieces], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "
");

        return $pieces;
    }

    /**
     * The tokens the kit reads, light and dark: [group => [token => ['light' => value, 'dark' => value]]]. Read from the rendered token sheet, so a
     * customer's accent shows too. Groups: colours, type, space & shape, shadows, other.
     *
     * @return array<string, array<string, array{light: ?string, dark: ?string}>>
     */
    public static function tokens(): array
    {
        $css = view('css.theme-token-values')->render();
        $light = self::block($css, '/:root,\s*\.light-mode\s*\{/');
        $dark = self::block($css, '/html\.dark-mode,\s*\.dark-mode\s*\{/');

        $names = array_values(array_unique(array_merge(array_keys($light), array_keys($dark))));
        $groups = ['Colours' => [], 'Type' => [], 'Space & shape' => [], 'Shadows' => [], 'Other' => []];
        foreach ($names as $name) {
            $value = ['light' => $light[$name] ?? null, 'dark' => $dark[$name] ?? null];
            $group = match (true) {
                (bool) preg_match('/^(font|fs|fw|lh)(-|$)/', $name) => 'Type',
                (bool) preg_match('/^(gap|space|radius|ctl|pad|row|h|w)(-|$)|^form-max/', $name) => 'Space & shape',
                str_starts_with($name, 'shadow') => 'Shadows',
                self::looksLikeColour((string) ($value['light'] ?? $value['dark'])) => 'Colours',
                default => 'Other',
            };
            $groups[$group][$name] = $value;
        }

        return array_filter($groups);
    }

    /** @return array<string, string> token => value of the first block the pattern opens */
    private static function block(string $css, string $opening): array
    {
        if (preg_match($opening, $css, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }
        $start = $m[0][1] + strlen($m[0][0]);
        $end = strpos($css, '}', $start);
        $body = preg_replace('#/\*.*?\*/#s', '', substr($css, $start, $end === false ? null : $end - $start)) ?? '';
        preg_match_all('/--([a-z0-9-]+)\s*:\s*([^;]+);/i', $body, $pairs, PREG_SET_ORDER);

        $out = [];
        foreach ($pairs as $pair) {
            $out[$pair[1]] = trim(preg_replace('/\s+/', ' ', $pair[2]) ?? '');
        }

        return $out;
    }

    private static function looksLikeColour(string $value): bool
    {
        return (bool) preg_match('/^(#|rgb|hsl|color-mix|var\(--(?!font|fs|fw|lh|gap|radius|shadow))/i', trim($value));
    }
}
