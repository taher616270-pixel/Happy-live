<?php

namespace App\Support\I18n;

/**
 * I18N-4 / P1: the rule every translated text passes BEFORE it is stored, whoever wrote it (a person, a sheet, the AI, a
 * language file). The panel is shown to the customer's super admin and some translations are printed unescaped, so a text from a
 * lower-privileged editor or from a model must not be able to carry anything the source did not.
 *
 * The rule is "what the text can DO is a subset of what the source can do" - simpler and stronger than sanitising:
 *  - the words of Glossary::KEEP (ID, URL, Token, Firebase...) stay as the source writes them, and the name of a field copied from a provider's
 *    dashboard (Glossary::KEEP_FIELD_NAMES) is the source itself: a translation typed in the panel, filled in by a sheet or the AI may not turn them
 *    into local words (owner, 10-30 and 11-02). A lang FILE is held to it by GlossaryTest (the base) and by the feature's own turn ($kept = false here);
 *  - placeholders: the same ones as the source; plural forms (`{1} ...|[3,10] ...`) only where the source is a plural text - each
 *    language has its own number of forms (Arabic six, English two), so the selectors themselves may differ;
 *  - a source with no `<` gives a text with no `<` at all; otherwise the text is READ as HTML by a small tokenizer (below) and every
 *    tag, every dangerous attribute VALUE (href, src, style...) and every URL must already be in the source;
 *  - never `javascript:`/`vbscript:`/`data:text/html`, never an `on*=` handler, never bidi-override, invisible or control characters.
 *
 * Markup is read by a real tokenizer, not a regex: a regex that ends a tag at the first `>` is fooled by `title=">"`, after which the
 * rest of the tag (`onclick=...`) looks like plain text to it and to the browser like an attribute. Anything the tokenizer cannot
 * read as a well-formed tag is refused outright.
 */
final class TranslationGuard
{
    public const PLACEHOLDERS = 'placeholders';

    public const PLURALS = 'plurals';

    public const KEPT = 'kept';

    public const MARKUP = 'markup';

    public const URLS = 'urls';

    public const SCRIPT = 'script';

    public const CONTROL = 'control';

    public const LENGTH = 'length';

    public const EMPTY = 'empty';

    /** `:name`, `{name}`, `%s` / `%1$s`. A `:` glued to a word ("Note:Please") is not a placeholder; `{0}` / `[2,*]` are plural selectors, handled apart. */
    private const PLACEHOLDER = '/(?<![A-Za-z0-9]):[A-Za-z_][A-Za-z0-9_]*|\{[A-Za-z_][A-Za-z0-9_.]*\}|%(?:\d+\$)?[sdfiu]/';

    private const SELECTOR = '/(?:^|\|)\s*(\{\d+\}|\[[0-9*,\s\-]+\])/';

    private const URL = '~(?:https?|ftp)://[^\s"\'<>]+|\b(?:mailto|tel|sms|whatsapp):[^\s"\'<>]+|\bwww\.[^\s"\'<>]+~i';

    /** attributes whose VALUE is where an attack lives: it must be one the source already has, character for character */
    private const GUARDED_VALUES = ['href', 'src', 'srcset', 'action', 'formaction', 'style', 'data', 'poster', 'background', 'xlink:href', 'cite', 'ping', 'manifest'];

    /** control characters, bidi overrides/isolates, zero-width space, line/paragraph separators, BOM, word joiner, Mongolian vowel separator */
    private const INVISIBLE = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|[\x{202A}-\x{202E}\x{2066}-\x{2069}\x{200B}\x{2028}\x{2029}\x{FEFF}\x{2060}\x{180E}]/u';

    /** @return list<string> the codes of every rule the text breaks; empty = fine */
    public static function violations(string $source, string $text, ?int $maxLength = null, bool $kept = true): array
    {
        $source = TranslationText::normalize($source);
        $text = TranslationText::normalize($text);
        $found = [];

        if ($text === '') {
            return [self::EMPTY];
        }
        if ($maxLength !== null && mb_strlen($text) > $maxLength) {
            $found[] = self::LENGTH;
        }
        if (preg_match(self::INVISIBLE, $text) === 1) {
            $found[] = self::CONTROL;
        }
        if (! self::placeholdersAllowed($source, $text)) {
            $found[] = self::PLACEHOLDERS;
        }
        if (self::isPlural($text) && ! self::isPlural($source)) {
            $found[] = self::PLURALS;
        }
        if ($kept && (Glossary::termsLost($source, $text) !== [] || (Glossary::isFieldName($source) && $text !== $source))) {
            $found[] = self::KEPT;
        }

        $sourceTags = self::tags($source);
        foreach (self::forms($text) as $form) {
            if (self::hasScriptScheme($form) && ! self::hasScriptScheme($source)) {
                $found[] = self::SCRIPT;
            }
            $tags = self::tags($form);
            if ($tags !== null && self::hasHandler($tags)) {
                $found[] = self::SCRIPT;
            }
            if (! self::markupWithin($source, $sourceTags, $form, $tags)) {
                $found[] = self::MARKUP;
            }
            if (! self::urlsWithin($source, $form)) {
                $found[] = self::URLS;
            }
        }

        return array_values(array_unique($found));
    }

    /** The text as stored, as an entity decoder would hand it on, and as its compatibility form (a fullwidth "＜" is a "<" to NFKC). @return list<string> */
    private static function forms(string $text): array
    {
        $forms = [$text, html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')];
        if (class_exists(\Normalizer::class)) {
            foreach ($forms as $form) {
                $forms[] = \Normalizer::normalize($form, \Normalizer::FORM_KC) ?: $form;
            }
        }

        return array_values(array_unique($forms));
    }

    /**
     * Named placeholders (:name, {name}) compare as a SET - a plural form may repeat one more or fewer times than the source - while
     * printf placeholders (%s, %d) compare as a multiset, because their order and count are the arguments.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function placeholders(string $text): array
    {
        preg_match_all(self::PLACEHOLDER, $text, $m);
        $named = $printf = [];
        foreach ($m[0] as $token) {
            if ($token[0] === '%') {
                $printf[] = $token;
            } else {
                $named[$token] = $token;
            }
        }
        $named = array_values($named);
        sort($named);
        sort($printf);

        return [$named, $printf];
    }

    /**
     * An app plural form is its own key: "{left} days left one" (the app appends the CLDR category to the base text). Its translation
     * may say "one day left" with no number, so for such a key the text may drop placeholders - but never add one the source lacks.
     */
    private static function placeholdersAllowed(string $source, string $text): bool
    {
        $s = self::placeholders($source);
        $t = self::placeholders($text);
        if ($s === $t) {
            return true;
        }
        if (preg_match('/ (?:zero|one|two|few|many|other)$/', $source) !== 1) {
            return false;
        }

        return array_diff($t[0], $s[0]) === [] && array_diff($t[1], $s[1]) === [] && count($t[1]) <= count($s[1]);
    }

    /** @return list<string> */
    /** A text in Laravel's choice form: forms split by `|`, with or without `{n}` / `[a,b]` selectors. */
    private static function isPlural(string $text): bool
    {
        return str_contains($text, '|') || preg_match(self::SELECTOR, $text) === 1;
    }

    private static function hasScriptScheme(string $text): bool
    {
        // browsers ignore tabs, newlines and other whitespace inside a URL scheme, so test the text with all of it removed
        $squeezed = preg_replace('/[\s\x00-\x20]+/u', '', $text) ?? $text;

        return preg_match('/(?:javascript|vbscript):|data:text\/html/i', $squeezed) === 1;
    }

    /** @param list<array{close:bool, name:string, attrs:list<array{0:string,1:string}>}> $tags */
    private static function hasHandler(array $tags): bool
    {
        foreach ($tags as $tag) {
            foreach ($tag['attrs'] as [$name]) {
                if (preg_match('/^on/i', $name) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<array{close:bool, name:string, attrs:list<array{0:string,1:string}>}>|null  $sourceTags
     * @param  list<array{close:bool, name:string, attrs:list<array{0:string,1:string}>}>|null  $tags
     */
    private static function markupWithin(string $source, ?array $sourceTags, string $form, ?array $tags): bool
    {
        if (! str_contains($form, '<')) {
            return true;
        }
        // a source with no markup, a source we cannot read, or a text we cannot read as well-formed tags: refuse
        if (! str_contains($source, '<') || $sourceTags === null || $tags === null) {
            return false;
        }

        $allowedCount = [];
        $allowedPairs = [];
        $allowedNames = [];
        foreach ($sourceTags as $tag) {
            $key = ($tag['close'] ? '/' : '') . $tag['name'];
            $allowedCount[$key] = ($allowedCount[$key] ?? 0) + 1;
            foreach ($tag['attrs'] as [$attr, $value]) {
                $allowedNames[$tag['name']][$attr] = true;
                $allowedPairs[$tag['name']][$attr][$value] = true;
            }
        }

        $used = [];
        foreach ($tags as $tag) {
            $key = ($tag['close'] ? '/' : '') . $tag['name'];
            $used[$key] = ($used[$key] ?? 0) + 1;
            if ($used[$key] > ($allowedCount[$key] ?? 0)) {
                return false;
            }
            foreach ($tag['attrs'] as [$attr, $value]) {
                if (! isset($allowedNames[$tag['name']][$attr])) {
                    return false;
                }
                // an attribute that can carry a URL or a style must carry the source's value, not just have the source's name
                if (in_array($attr, self::GUARDED_VALUES, true) && ! isset($allowedPairs[$tag['name']][$attr][$value])) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Read every tag in $html. Returns null when any `<` is not the start of a well-formed tag (so `a < b`, `<b`, `<!-- -->`, `<?x`, and
     * every half-open or malformed construct are all "unreadable" and refused), otherwise the tags in order with lower-cased names:
     * [{close, name, attrs: [[name, value], ...]}]. A quoted attribute value runs to its closing quote and may contain `>`.
     *
     * @return list<array{close:bool, name:string, attrs:list<array{0:string,1:string}>}>|null
     */
    private static function tags(string $html): ?array
    {
        $tags = [];
        $length = strlen($html);
        $i = 0;

        while (($i = strpos($html, '<', $i)) !== false) {
            $i++;
            $close = $i < $length && $html[$i] === '/';
            if ($close) {
                $i++;
            }
            if (! preg_match('/\G[A-Za-z][A-Za-z0-9]*/', $html, $m, 0, $i)) {
                return null;
            }
            $name = strtolower($m[0]);
            $i += strlen($m[0]);
            $attrs = [];

            while (true) {
                $gap = strspn($html, " \t\n\r\f", $i);
                $i += $gap;
                if ($i >= $length) {
                    return null;
                }
                if ($html[$i] === '>') {
                    $i++;
                    break;
                }
                if ($html[$i] === '/' && ($html[$i + 1] ?? '') === '>') {
                    $i += 2;
                    break;
                }
                if ($close || $gap === 0 || ! preg_match('/\G[A-Za-z_:][-A-Za-z0-9_:.]*/', $html, $a, 0, $i)) {
                    return null; // a closing tag has no attributes; attributes need a gap before them
                }
                $attr = strtolower($a[0]);
                $i += strlen($a[0]);
                $i += strspn($html, " \t\n\r\f", $i);
                $value = '';
                if (($html[$i] ?? '') === '=') {
                    $i++;
                    $i += strspn($html, " \t\n\r\f", $i);
                    $quote = $html[$i] ?? '';
                    if ($quote === '"' || $quote === "'") {
                        $end = strpos($html, $quote, $i + 1);
                        if ($end === false) {
                            return null;
                        }
                        $value = substr($html, $i + 1, $end - $i - 1);
                        $i = $end + 1;
                    } elseif (preg_match('/\G[^\s"\'<>=`]+/', $html, $v, 0, $i)) {
                        $value = $v[0];
                        $i += strlen($v[0]);
                    } else {
                        return null;
                    }
                    if (str_contains($value, '<')) {
                        return null;
                    }
                }
                $attrs[] = [$attr, $value];
            }

            $tags[] = ['close' => $close, 'name' => $name, 'attrs' => $attrs];
        }

        return $tags;
    }

    private static function urlsWithin(string $source, string $text): bool
    {
        $allowed = array_flip(self::urls($source));

        foreach (self::urls($text) as $url) {
            if (! isset($allowed[$url])) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private static function urls(string $text): array
    {
        preg_match_all(self::URL, $text, $m);

        return array_map(fn ($u) => strtolower(rtrim($u, '.,;:)!?')), $m[0]);
    }
}
