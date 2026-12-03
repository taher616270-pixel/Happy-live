<?php

namespace App\Support;

use App\Helpers\Common;
use App\Services\SettingsService;

/**
 * The Terms of Service and the Privacy Policy a base ships with, and the one place that turns the text the panel holds into the
 * text a person reads.
 *
 * The defaults carry no brand: the app's name is the placeholder {app_name}, replaced on READ with the panel's app title of the
 * language (so a title changed later reaches the text with nothing re-saved). The panel stores the text with the placeholder in
 * it and the admin edits it freely; a stored text with no placeholder is shown as it is.
 */
final class LegalDocuments
{
    public const PLACEHOLDER = '{app_name}';

    /** the legacy settings key of each text => the fixed page that holds it now (`pages`, Arabic in `content`, English in `content_en`) */
    private const PAGES = [
        'about_us' => 'about',
        'privacy_policy' => 'privacy',
        'terms_of_service' => 'terms',
        'child_safety' => 'child-safety',
    ];

    /** the stored text of a key (about_us_en, privacy_policy_ar ...) with the app name put in; '' when the page holds nothing */
    public static function text(string $key): string
    {
        $lang = str_ends_with($key, '_ar') ? 'ar' : 'en';
        $page = self::PAGES[substr($key, 0, -3)] ?? null;
        $row = $page === null ? null : app(\App\Contracts\PageCatalog::class)->find($page);
        $value = $row === null ? null : ($lang === 'ar' ? $row->content : $row->content_en);

        // the app shows this text: cleaned on the way out, like the public page (a row stored before the cleaning, or by a raw query)
        return HtmlSanitizer::clean(self::fill(is_string($value) ? $value : '', $lang));
    }

    /**
     * One document in the reader's language (about_us, privacy_policy, terms_of_service): that language's text, else the default language's,
     * else English, else Arabic; the app name put in and the HTML cleaned. '' when the page holds nothing.
     */
    public static function textFor(string $doc, ?string $locale = null): string
    {
        $page = self::PAGES[$doc] ?? null;
        $row = $page === null ? null : app(\App\Contracts\PageCatalog::class)->find($page);
        if ($row === null) {
            return '';
        }
        $locale = \App\Models\Language::resolve($locale ?? app()->getLocale());

        return HtmlSanitizer::clean(self::fill(self::pageText($row, $locale), $locale));
    }

    /** the column the default language's text of a page is kept in: the Arabic copy is `content`, every other language's source is `content_en` */
    public static function defaultColumn(): string
    {
        return \App\Models\Language::defaultCode() === 'ar' ? 'content' : 'content_en';
    }

    /** the text the Pages editor shows: the default language's (its own column, else the other copy while a page holds only that) */
    public static function defaultText(\App\Models\Page $page): string
    {
        $column = self::defaultColumn();
        $other = $column === 'content' ? 'content_en' : 'content';

        return trim((string) $page->{$column}) !== '' ? (string) $page->{$column} : (string) $page->{$other};
    }

    /**
     * The text of a page in a language, with the fallback: the language's own text, the default language's, English, Arabic. The Arabic copy
     * is the `content` column, the English one `content_en`, every other language is a translation of the English one (translation screen).
     */
    public static function pageText(\App\Models\Page $page, string $locale): string
    {
        return self::pageShown($page, $locale)[0];
    }

    /**
     * The text pageText() answers and the language it is really written in (a language with no translation answers the English copy, so
     * its language is 'en'): the page that prints it sets its direction from this, not from the visitor's language.
     *
     * @return array{0: string, 1: string} [text, language code]
     */
    public static function pageShown(\App\Models\Page $page, string $locale): array
    {
        $arabic = trim((string) $page->content);
        $english = trim((string) $page->content_en);
        $own = function (string $code) use ($page, $arabic, $english): array {
            if ($code === 'ar') {
                return [$arabic, 'ar'];
            }
            if ($code === 'en') {
                return [$english, 'en'];
            }
            $text = trim(\App\Support\I18n\Translated::of($page, 'content_en', $code));

            return [$text, $text !== '' && $text === $english ? 'en' : $code];
        };

        foreach (array_unique([$locale, \App\Models\Language::defaultCode(), 'en', 'ar']) as $code) {
            [$text, $lang] = $own($code);
            if ($text !== '') {
                return [$text, $lang];
            }
        }

        return ['', $locale];
    }

    /** the page that holds a legacy text key, or null */
    public static function pageOf(string $key): ?string
    {
        return self::PAGES[substr($key, 0, -3)] ?? null;
    }

    public static function fill(string $text, string $lang): string
    {
        if ($text === '' || ! str_contains($text, self::PLACEHOLDER)) {
            return $text;
        }
        $name = trim((string) Common::getSettingValue('app_title_' . $lang)) ?: SettingsService::brandName($lang);

        return str_replace(self::PLACEHOLDER, $name, $text);
    }

    /**
     * @return array<string, string> settings key => default text (the files in resources/legal, one per document and language)
     */
    public static function defaults(): array
    {
        $files = [
            'terms_of_service_en' => 'terms_en',
            'terms_of_service_ar' => 'terms_ar',
            'privacy_policy_en' => 'privacy_en',
            'privacy_policy_ar' => 'privacy_ar',
        ];

        return array_map(static fn (string $file) => trim((string) file_get_contents(resource_path('legal/' . $file . '.html'))), $files);
    }
}
