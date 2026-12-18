<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\Language;
use Illuminate\Support\Facades\DB;

/**
 * What is STILL untranslated for a reader after the default language has filled in what it can. A text a language lacks is shown in the
 * default language's text (the app bundle, the panel and the content all do this), so the number the owner cares about is not "how many texts
 * does this language lack" but "how many texts has nobody got, neither the language nor the default" - the words that would appear in English.
 *
 *  app / panel : an active key of the scope with no text in the language and none in the default language
 *  content     : an active content key whose own column (the default language's text) is empty and which has no text in the language or in English
 *
 * The source language (English) has nothing to translate: its gap is 0. Counted fresh from the rows, nothing is stored.
 */
final class DefaultLanguageGap
{
    private const SCOPES = [1 => 'scope_app', 2 => 'scope_panel'];

    /** @return list<array{language_code:string, scope:int, total:int, missing:int, filled_by_default:int, default_language_gap:int}> */
    public static function compute(): array
    {
        $default = Language::defaultCode();
        $rows = [];
        foreach (Language::query()->orderBy('id')->pluck('code') as $code) {
            $code = (string) $code;
            foreach ([1, 2, 3] as $scope) {
                $total = self::count($scope, []);
                if ($code === TranslationText::SOURCE_LANGUAGE) {
                    $rows[] = ['language_code' => $code, 'scope' => $scope, 'total' => $total, 'missing' => 0, 'filled_by_default' => 0, 'default_language_gap' => 0];

                    continue;
                }
                // a content key's default-language text is its column, never a value: the default has nothing missing there
                $missing = ($scope === 3 && $code === $default) ? 0 : self::count($scope, [$code]);
                $gap = self::count($scope, array_values(array_unique([$code, $default])), true);
                $rows[] = ['language_code' => $code, 'scope' => $scope, 'total' => $total, 'missing' => $missing, 'filled_by_default' => max(0, $missing - $gap), 'default_language_gap' => $gap];
            }
        }

        return $rows;
    }

    /** active keys of the scope that have no text in any of $codes ([] = all of them); $composed adds the content fallback (column, then English) */
    private static function count(int $scope, array $codes, bool $composed = false): int
    {
        $q = DB::table('translation_keys as k')->where('k.status', TranslationKey::STATUS_ACTIVE);
        if ($scope === 3) {
            $q->where('k.kind', TranslationKey::KIND_CONTENT);
            if ($composed) {
                // the default language's text of a content key is the column it was read from; English is the last link
                $codes[] = TranslationText::SOURCE_LANGUAGE;
                // MySQL TRIM strips spaces only; PHP trim (how the column is normalised and read) also strips tab and newline
                $q->whereRaw("COALESCE(k.source_text, '') REGEXP '^[[:space:]]*$'");
            }
        } else {
            $q->where('k.kind', TranslationKey::KIND_UI)->where('k.' . self::SCOPES[$scope], 1);
        }
        if ($codes !== []) {
            $q->whereNotExists(fn ($e) => $e->selectRaw('1')->from('translation_values as v')
                ->whereColumn('v.key_id', 'k.id')->whereIn('v.language_code', array_values(array_unique($codes)))
                ->where('v.quarantined', 0)->where('v.text', '!=', ''));
        }

        return (int) $q->count();
    }
}
