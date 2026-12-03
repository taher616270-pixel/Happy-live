<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationValue;
use App\Models\Language;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * I18N-4: read one translatable field of a model in the reader's language. The fallback is the same chain the rest of the app
 * uses: the reader's language, then the default language (the column itself), then English, then nothing. The text comes back RAW -
 * the caller escapes it for where it is shown.
 */
final class Translated
{
    public static function of(Model $model, string $field, ?string $locale = null): string
    {
        return self::many([$model], $field, $locale)[$model->getKey()] ?? '';
    }

    /**
     * One query for any number of rows, so a list of 200 frames costs one lookup, not 200.
     *
     * @param  iterable<Model>  $models
     * @return array<int|string, string> model key => text
     */
    public static function many(iterable $models, string $field, ?string $locale = null): array
    {
        $locale = Language::resolve($locale ?? app()->getLocale());
        $default = Language::defaultCode();
        $fallbackCodes = array_values(array_unique(array_filter([$locale, TranslationText::SOURCE_LANGUAGE])));
        $columns = [];
        $hashes = [];

        foreach ($models as $model) {
            $columns[$model->getKey()] = trim((string) $model->getAttribute($field));
            $hashes[ContentKeys::hash($model->getTable(), $model->getKey(), $field)] = $model->getKey();
        }
        if ($columns === []) {
            return [];
        }

        $found = [];
        if ($locale !== $default || $default !== TranslationText::SOURCE_LANGUAGE) {
            foreach (array_chunk(array_keys($hashes), 500) as $chunk) {
                $rows = DB::table('translation_values as v')
                    ->join('translation_keys as k', 'k.id', '=', 'v.key_id')
                    ->where('k.kind', 2)->where('k.status', 1)->whereIn('k.key_hash', $chunk)
                    ->whereIn('v.language_code', $fallbackCodes)->where('v.quarantined', 0)->where('v.text', '!=', '')
                    ->get(['k.key_hash', 'v.language_code', 'v.text']);
                foreach ($rows as $row) {
                    $found[$hashes[$row->key_hash]][$row->language_code] = $row->text;
                }
            }
        }

        $out = [];
        foreach ($columns as $id => $columnText) {
            $own = $locale === $default ? null : ($found[$id][$locale] ?? null);
            $english = $found[$id][TranslationText::SOURCE_LANGUAGE] ?? null;

            $out[$id] = $own ?? ($columnText !== '' ? $columnText : ($english ?? ''));
        }

        return $out;
    }
}
