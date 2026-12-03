<?php

namespace App\Support;

use App\Models\Language;

/**
 * The one place that decides which stored column a panel-authored string is
 * read from.
 *
 * Before this class the decision was inlined ~129 times as a test of the request language between an Arabic column and an English one,
 * which capped the
 * product at two languages and produced empty strings whenever the second
 * column had never been filled. Every call site now asks for a *field*, and the
 * chain below answers it:
 *
 *      request language  ->  panel default language  ->  English  ->  legacy column
 *
 * Adding a seventh language therefore needs no change here: the moment a row
 * carries `name_xx`, `xx_name` or a `translations` entry, it is picked up.
 */
class LocalizedText
{
    /**
     * Default locale held by the *bare* legacy column (`items.name`,
     * `items.title`, `things.name` …). A statement about how existing
     * rows were authored, not a policy — those columns predate the second
     * language. A handful of tables were authored the other way round
     * (`app_features.name` is English with a `name_ar` beside it), so callers
     * can override it. Both disappear with the twin-column migration.
     */
    public const LEGACY_BASE_LOCALE = 'ar';

    /**
     * Resolve a translatable field on a model that still uses twin columns.
     *
     * @param  object  $model  Eloquent model (or anything with public props)
     * @param  string  $field  logical field name: 'name', 'title', 'description'
     */
    public static function of($model, string $field, ?string $locale = null, string $baseLocale = self::LEGACY_BASE_LOCALE): ?string
    {
        if ($model === null) {
            return null;
        }

        foreach (self::localeChain($locale, $baseLocale) as $code) {
            foreach (self::columnCandidates($field, $code, $baseLocale) as $column) {
                $value = self::read($model, $column);

                if ($value !== null && $value !== '') {
                    return $value;
                }
            }
        }

        return self::read($model, $field);
    }


    /**
     * Resolve using a caller-supplied reader, for values that do not live on a
     * model at all — settings rows keyed `rules_text_{lang}`, config rows
     * keyed `{lang}_{type}`, and similar.
     *
     * @param  callable(string):(string|null)  $reader
     */
    public static function fromReader(callable $reader, ?string $locale = null): ?string
    {
        foreach (self::localeChain($locale) as $code) {
            $value = $reader($code);

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Same chain and the same column-name conventions, but over an arbitrary
     * key/value store — settings rows (`rule_text` / `rule_text_en`) and config
     * rows (`{code}_{type}` images) follow exactly the naming rules that
     * the twin columns do.
     *
     * @param  callable(string):(string|null)  $reader
     */
    public static function fromKeyTemplate(
        callable $reader,
        string $base,
        ?string $locale = null,
        string $baseLocale = self::LEGACY_BASE_LOCALE
    ): ?string {
        foreach (self::localeChain($locale, $baseLocale) as $code) {
            foreach (self::columnCandidates($base, $code, $baseLocale) as $key) {
                $value = $reader($key);

                if ($value !== null && $value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * request language -> panel default -> English -> legacy authoring locale.
     * Deduplicated, so the common case (default == request language) is one step.
     */
    public static function localeChain(?string $locale = null, string $baseLocale = self::LEGACY_BASE_LOCALE): array
    {
        return array_values(array_unique(array_filter([
            $locale ?: app()->getLocale(),
            Language::defaultCode(),
            'en',
            $baseLocale,
        ])));
    }

    /**
     * Column spellings this codebase uses for the same idea. Ordered most to
     * least common so the usual row is found on the first probe.
     */
    private static function columnCandidates(string $field, string $locale, string $baseLocale): array
    {
        $candidates = [
            "{$field}_{$locale}",   // name_ar, title_en, description_en
            "{$locale}_{$field}",   // en_name, ar_description, en_title
        ];

        if ($locale === 'en') {
            $candidates[] = "e_{$field}";  // e.g. e_name
        }

        if ($locale === $baseLocale) {
            $candidates[] = $field;        // items.name, items.title
        }

        return $candidates;
    }

    private static function read($model, string $column): ?string
    {
        if (is_array($model)) {
            $value = $model[$column] ?? null;
        } elseif ($model instanceof \Illuminate\Database\Eloquent\Model) {
            // Raw attributes only. getAttribute() would recurse straight back
            // into the accessor that called us (Area::getNameAttribute ->
            // of() -> getAttribute('name')), and it would also invent values
            // for columns that were never selected.
            $value = $model->getAttributes()[$column] ?? null;
        } else {
            $value = $model->{$column} ?? null;
        }

        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
