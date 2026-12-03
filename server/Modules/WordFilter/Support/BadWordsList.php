<?php

declare(strict_types=1);

namespace Modules\WordFilter\Support;

use Modules\WordFilter\Contracts\BadWords;
use Illuminate\Support\Facades\Cache;
use Modules\WordFilter\Entities\SensitiveWord;

/**
 * The word list as the port and the API read it: the ACTIVE words of one language, from `sensitive_words`, cached per
 * language under a key that carries the table's own state (count + latest updated_at), so a panel edit moves the stamp and
 * every reader sees it at once. One aggregate per request instead of hydrating thousands of rows.
 *
 * One language at a time on purpose (the owner's call, measured): the app compiles one anchored pattern per entry and runs
 * all of them over every message it draws - 245 entries cost 1.29 ms per message, the six lists merged (3,086) 15.24 ms on
 * a desktop VM. And never a fallback to another language's list: a missing list is empty, not Arabic (which cannot match a
 * word of Latin or Devanagari text).
 */
class BadWordsList implements BadWords
{
    public const TTL = 1800;

    /** @var array<string, ?string> language => compiled regex, or null when the list is empty (per request) */
    private array $patterns = [];

    /** @return list<string> the active words of $lang, unique, in table order */
    public function words(string $lang): array
    {
        $stamp = $this->stamp();

        return Cache::remember(
            "bad_words:{$lang}:{$stamp}",
            self::TTL,
            fn () => SensitiveWord::query()
                ->where('lang', $lang)
                ->where('is_active', 1)
                ->orderBy('id')
                ->pluck('term')
                ->map(fn ($term) => is_string($term) && self::normalize(trim($term)) !== '' ? trim($term) : null)
                ->filter()
                ->unique()
                ->values()
                ->all()
        );
    }

    public function languages(): array
    {
        $stamp = $this->stamp();

        return Cache::remember(
            "bad_words_languages:{$stamp}",
            self::TTL,
            fn () => SensitiveWord::query()
                ->where('is_active', 1)
                ->whereNotNull('lang')
                ->whereNotNull('term')
                ->distinct()
                ->orderBy('lang')
                ->pluck('lang')
                ->values()
                ->all()
        );
    }

    /** @return string the state of the list (rows + latest edit): changes with any panel edit, the ETag of GET /api/bad-words */
    public function version(): string
    {
        $stamp = $this->stamp();

        return $stamp;
    }

    /** @return list<string> the active words of every language, unique, in language then table order */
    public function allWords(): array
    {
        return Cache::remember("bad_words_all:{$this->version()}", self::TTL, function () {
            $all = [];
            foreach ($this->languages() as $lang) {
                foreach ($this->words($lang) as $word) {
                    $all[mb_strtolower($word)] ??= $word;
                }
            }

            return array_values($all);
        });
    }

    /** the state of the table: row count and last edit */
    private function stamp(): string
    {
        $row = SensitiveWord::query()
            ->selectRaw('COUNT(*) AS total, COALESCE(MAX(updated_at), 0) AS latest')
            ->first();

        return md5("{$row->total}:{$row->latest}");
    }

    /**
     * The form a text and a listed word are compared in: compatibility-normalised (full-width letters become plain ones), without
     * invisible format characters (zero-width space and joiners, direction marks, BOM), the Arabic tatweel (U+0640) and the Arabic
     * vowel marks (U+064B..U+0652). Spaces and dots between letters and repeated letters are not
     * looked through on purpose: the owner's rule is the whole word, and looking further would refuse honest text. Note: the zero-width
     * non-joiner (U+200C, a letter-shaper in Persian and Urdu) goes too; the list and the text lose it alike, so they still agree. Applied to
     * the list and to the text alike, so both sides agree and a word split by an invisible character is still the word.
     */
    public static function normalize(string $text): string
    {
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text;
        }

        // text that is not valid UTF-8 comes back as it is: the match then fails and the text is refused (matches())
        return preg_replace('/[\p{Cf}\x{0640}\x{064B}-\x{0652}]/u', '', $text) ?? $text;
    }

    /** whether the compatibility folding (NFKC) can run; the intl extension is a requirement of the product (composer.json) */
    protected function hasNormalizer(): bool
    {
        return class_exists(\Normalizer::class);
    }

    public function matches(string $text, string $lang): ?bool
    {
        $pattern = $this->regex($lang);
        if ($pattern === null) {
            return null;
        }
        if (! $this->hasNormalizer()) {
            // without the intl extension the full-width letters cannot be folded, so a word could get through: refuse, never skip
            report(new \RuntimeException('bad words: the intl Normalizer is missing, the text is refused'));

            return true;
        }
        $found = preg_match($pattern, self::normalize($text));
        if ($found === false) {
            // the engine could not run the pattern (a limit): not checkable is not clean - the text is refused
            report(new \RuntimeException('bad words pattern failed: ' . preg_last_error_msg()));

            return true;
        }

        return $found === 1;
    }

    public function clean(string $text, string $lang): string
    {
        $pattern = $this->regex($lang);
        if ($pattern === null) {
            return $text;
        }

        // the text is compared in its normalised form, as in matches(), so what matches is what is starred (the returned text is that form)
        return (string) preg_replace_callback($pattern, fn (array $m) => str_repeat('*', max(4, mb_strlen($m[0]))), self::normalize($text));
    }

    public function regex(string $lang): ?string
    {
        if (array_key_exists($lang, $this->patterns)) {
            return $this->patterns[$lang];
        }
        if (preg_match('/^[A-Za-z]{2,3}(-[A-Za-z]{2,4})?$/', $lang) !== 1) {
            return $this->patterns[$lang] = null;
        }
        $words = $this->words($lang);
        if ($words === []) {
            return $this->patterns[$lang] = null;
        }
        return $this->patterns[$lang] = self::pattern($words);
    }

    /**
     * Whole words only, in every script that spaces its words: a listed "ass" must not star out "class" or "passport". A word written in
     * Chinese or Japanese characters (Han, Hiragana, Katakana) is found anywhere in the text: those scripts put no space between words,
     * so "傻逼" is inside "你是傻逼啊" with letters on both sides.
     *
     * @param list<string> $words
     */
    public static function pattern(array $words): ?string
    {
        $bounded = [];
        $inside = [];
        foreach ($words as $word) {
            $word = self::normalize($word);
            if ($word === '') {
                continue;
            }
            $quoted = preg_quote($word, '/');
            if (preg_match(self::UNSPACED, $word) === 1) {
                $inside[] = $quoted;
            } else {
                $bounded[] = $quoted;
            }
        }
        $parts = [];
        if ($bounded !== []) {
            $parts[] = '(?<![\p{L}\p{N}])(?:' . implode('|', $bounded) . ')(?![\p{L}\p{N}])';
        }
        if ($inside !== []) {
            $parts[] = '(?:' . implode('|', $inside) . ')';
        }

        return $parts === [] ? null : '/' . implode('|', $parts) . '/iu';
    }

    /** a word in a script that puts no space between words */
    private const UNSPACED = '/[\p{Han}\p{Hiragana}\p{Katakana}]/u';

    /** test seam and the panel's own refresh: forget the per-request patterns */
    public function flush(): void
    {
        $this->patterns = [];
    }
}
