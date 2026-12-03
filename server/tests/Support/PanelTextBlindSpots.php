<?php

namespace Tests\Support;

/**
 * What PanelUiScanner's text rules could not see (panel finish, P8). The first rules need two or more words and a capital
 * first letter inside one kind of call, so these were invisible to the ratchet:
 *
 *   text_php_blind     ->title('Dashboard'), ->description('Description...'), ->header('Users'), $grid->column('x', 'Name'),
 *                      admin_toastr('Saved'), the same with double quotes at any length, and `new Box('user age')`
 *                      (any literal title, lowercase too)
 *   text_markup_blind  in Blade: Swal/alert/toastr with ONE word (lowercase too: alert('failed')), confirm()/prompt()/swal()/$.admin.toastr with any text,
 *                      the object form Swal.fire({title: 'Deleted!', text: '...', confirmButtonText: 'Yes'}), and
 *                      title/placeholder/aria-label="Word" (one word; alt is left out: icon and brand names)
 *                      Also: ->help('...') and ->placeholder('...') on a form field, the English labels inside
 *                      ->options([... 'Active']), a flash message back()->with('success', 'Done'), and the lowercase spelling of
 *                      admin_toastr('saved') - a lowercase message is still a sentence nobody translated
 *   text_js            the same JS rules over public/js (multi-word calls included: PanelUiScanner never read that folder)
 *
 * The metrics are disjoint from text_markup / text_php on purpose: a string is counted by one rule or the other, never both,
 * and PanelUiRatchetTest's own numbers do not move. Same contract as PanelUiScanner: regexes, deterministic, per-file ceilings
 * in tests/baselines/panel-text-blindspots-ratchet.json (PanelTextBlindSpotsRatchetTest). Standalone, no framework.
 */
final class PanelTextBlindSpots
{
    public const METRICS = ['text_php_blind', 'text_markup_blind', 'text_js'];

    /** callees whose multi-word English PanelUiScanner::markupText already counts */
    private const OLD_CALLEES = '(?:Swal\.fire|alert|toastr\.(?:success|error|info|warning))';

    /** every callee a one-word message can sit in (the old rule needed two words) */
    private const ALL_CALLEES = '(?:swal|confirm|prompt|alert|Swal\.fire|toastr\.(?:success|error|info|warning)|\$\.admin\.toastr\.(?:success|error|info|warning))';

    private const ONE_WORD = "[A-Z][A-Za-z'!?.,-]*";

    private const MANY_WORDS = "[A-Z][A-Za-z']*(?:\\s+[A-Za-z'!?.,-]+)+";

    /** @return list<string> repo-relative paths, forward slashes, sorted */
    public static function files(string $metric): array
    {
        $found = [];
        $root = str_replace('\\', '/', PanelUiScanner::root());

        $add = function (string $dir, string $suffix, ?callable $keep = null) use (&$found, $root): void {
            $base = PanelUiScanner::root() . '/' . $dir;
            if (! is_dir($base)) {
                return;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $rel = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
                if (str_ends_with($rel, $suffix) && (! $keep || $keep($rel))) {
                    $found[] = $rel;
                }
            }
        };

        switch ($metric) {
            case 'text_php_blind':
                $add('app/Admin/Controllers', '.php');
                break;
            case 'text_markup_blind':
                $add('resources/views', '.blade.php');
                break;
            case 'text_js':
                $add('public/js', '.js', fn ($rel) => ! str_ends_with($rel, '.min.js') && $rel !== 'public/js/app.js');
                break;
            default:
                throw new \InvalidArgumentException($metric);
        }

        $found = array_values(array_unique($found));
        sort($found);

        return $found;
    }

    public static function count(string $metric, string $source): int
    {
        return match ($metric) {
            'text_php_blind' => self::phpBlind($source),
            'text_markup_blind' => self::markupBlind($source),
            'text_js' => self::jsText($source),
        };
    }

    /** @return array<string, array<string, int>> metric => path => count (zeros left out) */
    public static function measure(): array
    {
        $all = [];
        foreach (self::METRICS as $metric) {
            $all[$metric] = [];
            foreach (self::files($metric) as $path) {
                $n = self::count($metric, (string) file_get_contents(PanelUiScanner::root() . '/' . $path));
                if ($n > 0) {
                    $all[$metric][$path] = $n;
                }
            }
        }

        return $all;
    }

    private static function phpBlind(string $source): int
    {
        $source = preg_replace(['~(?<![\w\'"\\\\/*])/\*.*?\*/~s', '~^\s*(?://|#).*$~m'], '', $source);

        // single quotes: one plain word (the old rule needs a space; a hyphen or digit is a header/token name, not prose);
        // double quotes: any length (the old rule reads only single quotes)
        $literal = "(?:'[A-Z][A-Za-z]*[.!?:]*'|\"[A-Z][^\"\$\\\\\\\\]*\")";
        // $request->header('Accept'), response()->header('Location', ...) are HTTP, not a page header
        $notHttp = '(?<!\$request)(?<!request\(\))(?<!response\(\))';

        $patterns = [
            '/' . $notHttp . '->(?:title|description|label)\(\s*' . $literal . '/',
            '/' . $notHttp . '->header\(\s*' . $literal . '\s*\)/',
            '/\badmin_toastr\(\s*' . $literal . '/',
            '/\$(?:grid|form|show|filter)->(?!hidden\b)\w+\(\s*[\'"][a-z_.]+[\'"]\s*,\s*' . $literal . '/',
            // a Box titled by a literal, in any case: `new Box('user age')` is a heading nobody translated
            '/\bnew\s+Box\(\s*[\'"][^\'"$\\\\]*[A-Za-z][^\'"$\\\\]*[\'"]/',
        ];

        $total = 0;
        // the hint under / inside a form field: one capitalised word, or any text with a space ('AIza...' is a sample format, not prose)
        $hint = "(?:'(?!<)(?:[A-Z][a-z]{2,}[^'\$\\\\\\\\]*|(?=[^']*[A-Za-z]{3})[^'\$\\\\\\\\]*\\s[^'\$\\\\\\\\]*)'|\"[^\"\$\\\\\\\\]*[A-Za-z]{3}[^\"\$\\\\\\\\]*\")";
        $patterns[] = '/->(?:help|placeholder)\(\s*' . $hint . '/';

        // a flash message: back()->with('success', 'Done'), redirect()->with('error', "Not allowed")
        $patterns[] = '/->with\(\s*[\'"](?:success|error|warning|info|danger|message|status)[\'"]\s*,\s*(?:\'[A-Z][^\'$\\\\\\\\]*\'|"[A-Z][^"$\\\\\\\\]*")/';

        // admin_toastr in lowercase: one word of 3+ letters, or any lowercase text with a space (a key such as 'admin.saved' is neither)
        $patterns[] = '/\badmin_toastr\(\s*(?:\'(?:[a-z]{3,}[.!?]*|[a-z][^\'$\\\\\\\\_.]*\s[^\'$\\\\\\\\]*)\'|"(?:[a-z]{3,}[.!?]*|[a-z][^"$\\\\\\\\_.]*\s[^"$\\\\\\\\]*)")/';

        $total = 0;
        foreach ($patterns as $pattern) {
            $total += preg_match_all($pattern, $source);
        }

        return $total + self::optionLabels($source);
    }

    /**
     * The English labels of ->options([...]): `->options(['Active', 'Inactive'])` and `->options([1 => 'Active', 0 => 'Inactive'])`.
     * A key (the literal before =>) is a value of the data, not a label; __('...') values are translated.
     */
    private static function optionLabels(string $source): int
    {
        $total = 0;

        if (preg_match_all('/->options\(\s*\[(.*?)\]\s*\)/s', $source, $calls)) {
            foreach ($calls[1] as $body) {
                $body = preg_replace('/(?<![\w$])(?<!->)(?:__|trans|trans_choice)\(\s*(?:\'[^\']*\'|"[^"]*")[^)]*\)/', '', $body);
                $total += preg_match_all('/(?<![\w\'"])(?:\'[A-Z][a-z][^\'$\\\\]*\'|"[A-Z][a-z][^"$\\\\]*")(?!\s*=>)/', $body);
            }
        }

        return $total;
    }

    private static function markupBlind(string $source): int
    {
        $source = preg_replace(['~\{\{--.*?--\}\}~s', '~<!--.*?-->~s'], '', $source);

        // The whole file, not only <script> bodies: a partial holds bare JS (its parent owns the tag), and an onclick="confirm('...')"
        // attribute is JS too.
        $total = self::jsCalls($source, false);

        $plain = preg_replace(['~<script\b.*?</script>~is', '~<style\b.*?</style>~is'], '', $source);
        $plain = preg_replace('~@php\b.*?@endphp~s', '', $plain);
        $plain = preg_replace(['~\{!!.*?!!\}~s', '~\{\{.*?\}\}~s'], '', $plain);

        // alt is left out (icon and brand names: alt="Logo"), and so is a sample format such as placeholder="AIza..."
        $total += preg_match_all('/\b(?:title|placeholder|aria-label)="[A-Z][a-z]{2,}[a-z\']*[.!?:]*"/', $plain);

        return $total;
    }

    private static function jsText(string $source): int
    {
        return self::jsCalls($source, true);
    }

    /**
     * @param  bool  $includeOldRule  count the multi-word calls PanelUiScanner::markupText already counts in Blade (a .js file
     *                                is not read by that rule at all, so there they are new)
     */
    private static function jsCalls(string $js, bool $includeOldRule): int
    {
        $js = preg_replace(['~(?<![\w\'"\\\\/*:])/\*.*?\*/~s', '~(?<![:\w\'"\\\\/])//[^\n]*~'], '', $js);

        $quoted = fn (string $inner) => '[\'"]' . $inner . '[\'"]';

        $total = 0;
        // lowercase messages: alert('failed'), toastr.success('saved'), confirm('delete this row'); the old rule needs a capital
        $total += preg_match_all('/(?<![\w.$])' . self::ALL_CALLEES . '\(\s*' . $quoted("[a-z]{3,}[!?.]*") . '\s*[,)]/', $js);
        $total += preg_match_all('/(?<![\w.$])' . self::ALL_CALLEES . '\(\s*' . $quoted("[a-z][a-z']*(?:\\s+[A-Za-z'!?.,-]+)+") . '/', $js);
        // one word, any of the callees
        $total += preg_match_all('/(?<![\w.$])' . self::ALL_CALLEES . '\(\s*' . $quoted(self::ONE_WORD) . '/', $js);
        // several words, the callees the old rule did not know
        $total += preg_match_all('/(?<![\w.$])(?:swal|confirm|prompt)\(\s*' . $quoted(self::MANY_WORDS) . '/', $js);
        if ($includeOldRule) {
            // in Blade the old rule's \btoastr\.success\( already matches inside $.admin.toastr.success(
            $total += preg_match_all('/\$\.admin\.toastr\.(?:success|error|info|warning)\(\s*' . $quoted(self::MANY_WORDS) . '/', $js);
            $total += preg_match_all('/(?<![\w.$])' . self::OLD_CALLEES . '\(\s*' . $quoted(self::MANY_WORDS) . '/', $js);
        }
        // Swal.fire({title: 'Deleted!', text: 'Gone', confirmButtonText: 'Yes'}): the object form
        $total += preg_match_all('/\b(?:title|text|html|confirmButtonText|cancelButtonText)\s*:\s*[\'"][A-Z][^\'"{}$\\\\]*[\'"]/', $js);

        return $total;
    }
}
