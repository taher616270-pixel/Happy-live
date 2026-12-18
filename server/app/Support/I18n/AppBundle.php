<?php

namespace App\Support\I18n;

use App\Models\Language;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * I18N-8: the translations the MOBILE APP downloads for one language: {English key => text} for the app's own keys only
 * (namespace '@app', in_bundle). Panel texts, API messages (the server resolves those from X-localization) and content never go in.
 * Cached under the language's app version, so a change in any app text makes the old entry unreachable.
 */
final class AppBundle
{
    private const CACHE_DAYS = 2;

    public static function cacheKey(string $languageCode, int $version): string
    {
        return "i18n.appbundle.{$languageCode}.v{$version}";
    }

    /**
     * The version of every enabled language's app bundle, {code: version}. It rides on /api/config/settings, which the app already asks
     * for at start, so the app learns "my texts changed" without a request of its own and then asks /i18n/delta.
     *
     * @return array<string, int>
     */
    public static function versions(): array
    {
        $out = [];
        foreach (Language::registry() as $code => $row) {
            if ($row['is_enabled']) {
                $out[$code] = \App\Models\I18n\TranslationVersion::current($code, \App\Models\I18n\TranslationVersion::SCOPE_APP);
            }
        }

        return $out;
    }

    /**
     * publish() has already stored the next version's bundle, so a request normally just reads it. When the entry is gone (an evicting
     * cache, a cold start) one request builds it under a lock and the others wait a moment for it instead of each reading 8,000 rows -
     * this endpoint is public and every app in the field asks as soon as its version number changes.
     *
     * @return array<string, string>
     */
    public static function strings(string $languageCode, int $version): array
    {
        $key = self::cacheKey($languageCode, $version);
        if (is_array($hit = Cache::get($key))) {
            return $hit;
        }

        $lock = Cache::lock('i18n.appbundle.build.' . $languageCode, 30);
        if ($lock->get()) {
            try {
                $strings = self::build($languageCode);
                Cache::put($key, $strings, now()->addDays(self::CACHE_DAYS));

                return $strings;
            } finally {
                $lock->release();
            }
        }
        for ($i = 0; $i < 20; $i++) {
            usleep(100_000);
            if (is_array($hit = Cache::get($key))) {
                return $hit;
            }
        }

        return self::build($languageCode);
    }

    /**
     * The language's own texts, then - for every key it has no text at all - the default language's text, so a language that is not
     * finished never shows English inside a default-Arabic (or any other default) app. The source language (English) is exactly what the
     * app's own files already say, so it is never filled from the default: a customer who picks English on purpose gets English.
     *
     * @return array<string, string>
     */
    public static function build(string $languageCode): array
    {
        $strings = self::rows($languageCode);

        $default = Language::defaultCode();
        if (! TranslationText::isSourceLanguage($languageCode) && ! TranslationText::isSourceLanguage($default) && $default !== $languageCode) {
            $strings += self::rows($default);
        }

        // a text equal to its English key is no translation: the app keeps its own file's text for that key (it still counts as "has a
        // text" above, so the default does not overwrite a word the translator chose to leave as it is)
        return array_filter($strings, fn (string $text, string $key) => $text !== (string) $key, ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, string> */
    private static function rows(string $languageCode): array
    {
        $strings = [];

        DB::table('translation_values as v')
            ->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('v.language_code', $languageCode)
            ->where('k.kind', 1)->where('k.status', 1)->where('k.in_bundle', 1)->where('k.namespace', TranslationText::APP_NAMESPACE)
            ->where('v.quarantined', 0)->where('v.text', '!=', '')
            ->select('v.id', 'k.key_text', 'v.text')
            ->orderBy('v.id')
            ->chunkById(2000, function ($rows) use (&$strings) {
                foreach ($rows as $row) {
                    $strings[$row->key_text] = $row->text;
                }
            }, 'v.id', 'id');

        return $strings;
    }
}
