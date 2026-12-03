<?php

namespace Tests\Support;

/**
 * Every translation key the panel calls by name, and whether each shipped language really answers it (panel finish, P8).
 *
 * "Panel" is the Blade views (resources/views) and the PHP that builds panel pages and
 * messages (app/Admin, app/ShippingAdmin, and - P8 second pass - the
 * pickers app/Selectables, the traits app/Traits/AdminTraits, the middleware app/Http/Middleware that answers a panel request,
 * and the controllers of app/Http/Controllers that draw a panel page or return a message to it: a file there
 * that talks to the panel through laravel-admin, see usesThePanel()). A key is the literal first argument of __() / trans() /
 * trans_choice() / @lang() / @choice() / Lang::get(), with or without a space before the parenthesis: `trans ('x')` is a call; a computed key (__($row->label)) cannot be
 * read from source and is out of reach.
 *
 * Laravel looks a key up in resources/lang/<locale>.json first (the whole string), and only when that misses and the key holds a
 * dot, as group.item in resources/lang/<locale>/<group>.php. A language "really answers" a key when that lookup ends in text:
 *
 *   missing        nothing answers: the page prints the key itself (or, for a dotted key, the group array's name)
 *   empty          the entry exists and is blank
 *   not_string     the entry is an array (a group name used as a word): echoing it is a 500
 *   untranslated   the entry is the English sentence copied, or Latin letters only in a language written in another script
 *                  (ar, hi, ur) - it is there, it just was never translated
 *
 * Keys with a namespace (vendor::file.key, the packages' and modules' own lang folders) are counted apart: their text does not
 * live in resources/lang.
 *
 * Standalone (no framework): tests/Support/panel_called_keys_baseline.php and PanelCalledKeysTest use it.
 */
final class PanelCalledKeys
{
    /** locale => a character class (PCRE, /u) of the letters that language is written in; null = Latin, no script check */
    private const SCRIPT = [
        'ar' => '\p{Arabic}',
    ];

    /** @var string[] technical words a feature's own tests add (lower case) */
    private static array $featureTechnicalWords = [];

    public static function addTechnicalWords(string ...$words): void
    {
        self::$featureTechnicalWords = array_merge(self::$featureTechnicalWords, array_map('strtolower', $words));
    }

    /**
     * Words that stay Latin in every language of a developer-facing label ("API Key", "Client ID", "Apple Pay"): a value made
     * only of these is a term, not an untranslated sentence.
     */
    private const TECHNICAL = 'api id url uri key secret client app project merchant public private server webhook base test http https path method apple google pay token sdk ssl ip uid json csv pdf ios android web oauth paypal stripe firebase fcm otp sms smtp host port cdn dns html css js utd rtc huawei';

    /** @var array<string, array<string, string>> */
    private static array $json = [];

    /** @var array<string, ?array> */
    private static array $groups = [];

    /** file formats the panel prints as they are in every language (an upload's type): not texts, so they have no language entry and no row on the translation screen */
    public const TECHNICAL_WORDS = ['mp4'];

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * The languages the base is judged in: Arabic and English, every text complete in both. English is the language the texts are
     * written in; Arabic is the owner's, and has to be whole. A customer adds their own languages later, so the other language files of
     * resources/lang stay where they are and are not counted. The one place the coverage guards read the list from.
     *
     * @return list<string>
     */
    public static function locales(): array
    {
        return ['ar', 'en'];
    }

    /** @return list<string> repo-relative paths, forward slashes, sorted */
    public static function files(): array
    {
        $found = [];
        $root = str_replace('\\', '/', self::root());

        $add = function (string $dir, ?callable $keep = null) use (&$found, $root): void {
            $base = self::root() . '/' . $dir;
            if (! is_dir($base)) {
                return;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $rel = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
                if (str_ends_with($rel, '.php') && ! str_contains($rel, '/Tests/') && (! $keep || $keep($rel))) {
                    $found[] = $rel;
                }
            }
        };

        $add('resources/views');
        $add('app/Admin');
        $add('app/ShippingAdmin');
        $add('app/Selectables');
        $add('app/Traits/AdminTraits');
        $add('app/Http/Middleware');
        // app/Http/Controllers also holds the app's API and web-view controllers: only the ones that talk to the panel are read
        $add('app/Http/Controllers', fn ($rel) => ! preg_match('~/Api/~i', $rel) && self::usesThePanel($rel));

        $found = array_values(array_unique($found));
        sort($found);

        return $found;
    }

    /** Does a controller outside app/Admin draw a panel page or answer the panel (laravel-admin content, form, grid or toastr)? */
    public static function usesThePanel(string $rel): bool
    {
        $source = (string) file_get_contents(self::root() . '/' . $rel);

        return (bool) preg_match('~Encore\\\\Admin|\badmin_toastr\s*\(|\bAdmin::(?:user|script|style)\b|view\(\s*[\'"]admin\.~', $source);
    }

    /**
     * The literal keys a file calls. A key counts only when the literal is the whole first argument (followed by `,` or `)`),
     * so __('a' . $b) is not read as the key 'a'.
     *
     * @return array{keys: list<string>, namespaced: list<string>}
     */
    public static function keysIn(string $source, bool $isBlade): array
    {
        if ($isBlade) {
            $source = preg_replace(['~\{\{--.*?--\}\}~s', '~<!--.*?-->~s'], '', $source);
        } else {
            $source = self::withoutPhpComments($source);
        }

        $keys = [];
        $quoted = [
            '/(?<![\w$])(?<!->)(?:__|trans|trans_choice)\s*\(\s*\'((?:\\\\.|[^\'\\\\])*)\'\s*[,)]/',
            '/(?<![\w$])(?<!->)(?:__|trans|trans_choice)\s*\(\s*"((?:\\\\.|[^"\\\\$])*)"\s*[,)]/',
            '/@(?:lang|choice)\s*\(\s*\'((?:\\\\.|[^\'\\\\])*)\'\s*[,)]/',
            '/@(?:lang|choice)\s*\(\s*"((?:\\\\.|[^"\\\\$])*)"\s*[,)]/',
            '/\bLang::(?:get|choice)\s*\(\s*\'((?:\\\\.|[^\'\\\\])*)\'\s*[,)]/',
            '/\bLang::(?:get|choice)\s*\(\s*"((?:\\\\.|[^"\\\\$])*)"\s*[,)]/',
        ];
        foreach ($quoted as $pattern) {
            if (preg_match_all($pattern, $source, $m)) {
                foreach ($m[1] as $key) {
                    $key = stripcslashes($key);
                    if (trim($key) !== '' && ! str_contains($key, '{{') && ! in_array($key, self::TECHNICAL_WORDS, true)) {
                        $keys[$key] = true;
                    }
                }
            }
        }

        $plain = $namespaced = [];
        foreach (array_keys($keys) as $key) {
            if (preg_match('/^[\w-]+::/', $key)) {
                $namespaced[] = $key;
            } else {
                $plain[] = $key;
            }
        }
        sort($plain);
        sort($namespaced);

        return ['keys' => $plain, 'namespaced' => $namespaced];
    }

    /** Comments blanked out; a key named inside a warning about that key is not a call. */
    private static function withoutPhpComments(string $source): string
    {
        $out = '';
        foreach (@token_get_all($source) as $token) {
            if (is_array($token)) {
                $text = $token[1];
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    $text = str_repeat("\n", substr_count($text, "\n"));
                }
                $out .= $text;
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    private static function json(string $locale, ?string $module = null): array
    {
        $id = $locale . '|' . ($module ?? '');
        if (! isset(self::$json[$id])) {
            $file = self::root() . "/resources/lang/{$locale}.json";
            self::$json[$id] = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        }

        return self::$json[$id];
    }

    private static function group(string $locale, string $group): ?array
    {
        $id = "{$locale}/{$group}";
        if (! array_key_exists($id, self::$groups)) {
            $dir = self::root() . "/resources/lang/{$locale}";
            // exact case: Windows would open countries.php for the key "Countries", Linux would not
            $path = is_dir($dir) && in_array("{$group}.php", scandir($dir), true) ? "{$dir}/{$group}.php" : null;
            $loaded = $path !== null ? require $path : null;
            self::$groups[$id] = is_array($loaded) ? $loaded : null;
        }

        return self::$groups[$id];
    }

    /**
     * What Laravel's translator would hand back for the key: the JSON string, else the group file's entry, else null (it would
     * print the key). An array is returned as is.
     *
     * @return string|array|null
     */
    public static function lookup(string $locale, string $key, ?string $module = null)
    {
        $json = self::json($locale, $module);
        if (array_key_exists($key, $json)) {
            return $json[$key];
        }

        if (! str_contains($key, '.')) {
            // no dot: Laravel reads it as a group name with no item and returns the whole group array when the file exists
            $group = self::group($locale, $key);

            return $group;
        }

        [$group, $item] = explode('.', $key, 2);
        $value = self::group($locale, $group);
        // like Arr::get: the whole item as a literal key first ('login.loading' in dashboard.php), then the dotted walk
        if (is_array($value) && array_key_exists($item, $value)) {
            return $value[$item];
        }
        foreach (explode('.', $item) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * Why a language does not really answer the key, or null when it does.
     *
     * @return 'missing'|'empty'|'not_string'|'untranslated'|null
     */
    public static function gap(string $locale, string $key, ?string $module = null): ?string
    {
        $value = self::lookup($locale, $key, $module);

        if ($value === null) {
            return 'missing';
        }
        if (is_array($value)) {
            return 'not_string';
        }
        $value = (string) $value;
        if (trim($value) === '') {
            return 'empty';
        }

        $english = self::lookup('en', $key, $module);
        $english = is_string($english) && trim($english) !== '' ? $english : $key;

        return self::isUntranslated($locale, $value, $english) ? 'untranslated' : null;
    }

    /**
     * Is $value, the text a language gives for a key, an untranslated copy? $english is what the English language answers for the
     * same key (or the key itself).
     */
    public static function isUntranslated(string $locale, string $value, string $english): bool
    {
        if ($locale === 'en') {
            return false;
        }

        $words = preg_split('/\s+/', trim($value));

        $technical = array_flip(array_merge(explode(' ', self::TECHNICAL), self::$featureTechnicalWords));
        $onlyTerms = true;
        foreach ($words as $word) {
            $onlyTerms = $onlyTerms && isset($technical[strtolower(trim($word, '.,:;!?()-_'))]);
        }
        if ($onlyTerms) {
            return false;
        }

        // the English sentence copied: two words or more, and the same text the English language answers (or the key itself)
        if (count($words) >= 2 && preg_match('/[A-Za-z]{3}/', $value) && trim($value) === trim($english)) {
            return true;
        }

        // a language written in another script that answers with Latin letters only: 3+ letters in a row, no letter of its own script
        if (isset(self::SCRIPT[$locale]) && count($words) >= 2
            && preg_match('/[A-Za-z]{3}/', $value) && ! preg_match('/' . self::SCRIPT[$locale] . '/u', $value)) {
            return true;
        }

        return false;
    }

    /**
     * Per file: the keys it calls and the languages that do not really answer each ($onlyLocales narrows the languages asked).
     *
     * @return array{files: array<string, array<string, array<string, string>>>, namespaced: array<string, int>, keys: int, files_scanned: int}
     *         files: path => key => locale => gap
     */
    public static function measure(?array $onlyLocales = null): array
    {
        $locales = $onlyLocales ?? self::locales();
        $files = [];
        $namespaced = [];
        $distinct = [];
        $scanned = 0;

        foreach (self::files() as $path) {
            $scanned++;
            $found = self::keysIn((string) file_get_contents(self::root() . '/' . $path), str_ends_with($path, '.blade.php'));
            foreach ($found['namespaced'] as $key) {
                $namespaced[$path] = ($namespaced[$path] ?? 0) + 1;
            }
            foreach ($found['keys'] as $key) {
                $distinct[$key] = true;
                foreach ($locales as $locale) {
                    if (($why = self::gap($locale, $key, null)) !== null) {
                        $files[$path][$key][$locale] = $why;
                    }
                }
            }
        }
        ksort($files);

        return ['files' => $files, 'namespaced' => $namespaced, 'keys' => count($distinct), 'files_scanned' => $scanned];
    }

    /**
     * The per-file number the ratchet holds: (key, language) pairs that do not really answer.
     *
     * @param  array<string, array<string, array<string, string>>>  $files
     * @return array<string, int>
     */
    public static function gapsPerFile(array $files): array
    {
        $out = [];
        foreach ($files as $path => $keys) {
            $out[$path] = array_sum(array_map('count', $keys));
        }
        ksort($out);

        return $out;
    }
}
