<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\Language;
use Illuminate\Support\Facades\DB;

/**
 * I18N-2: the completeness counters the panel shows ("you have N texts to translate"). Recomputed from the rows, never
 * incremented by hand, and written with one upsert. A language's "missing" is computed (active keys of the scope minus its
 * values); nothing is stored per missing key, so a new language costs nothing until somebody translates.
 */
final class TranslationStats
{
    /** @return list<array{language_code:string, scope:int, total:int, translated:int, stale:int}> */
    public static function recompute(): array
    {
        $totals = [
            1 => (int) DB::table('translation_keys')->where('kind', TranslationKey::KIND_UI)->where('status', TranslationKey::STATUS_ACTIVE)->where('scope_app', 1)->count(),
            2 => (int) DB::table('translation_keys')->where('kind', TranslationKey::KIND_UI)->where('status', TranslationKey::STATUS_ACTIVE)->where('scope_panel', 1)->count(),
            3 => (int) DB::table('translation_keys')->where('kind', TranslationKey::KIND_CONTENT)->where('status', TranslationKey::STATUS_ACTIVE)->count(),
        ];

        $per = [];
        $ui = DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', TranslationKey::KIND_UI)->where('k.status', TranslationKey::STATUS_ACTIVE)
            ->where('v.quarantined', 0)->where('v.text', '!=', '')
            ->groupBy('v.language_code')
            ->selectRaw('v.language_code,
                SUM(k.scope_app = 1) AS app_done, SUM(k.scope_app = 1 AND v.source_hash <> k.source_hash) AS app_stale,
                SUM(k.scope_panel = 1) AS panel_done, SUM(k.scope_panel = 1 AND v.source_hash <> k.source_hash) AS panel_stale')
            ->get();
        foreach ($ui as $r) {
            $per[$r->language_code][1] = [(int) $r->app_done, (int) $r->app_stale];
            $per[$r->language_code][2] = [(int) $r->panel_done, (int) $r->panel_stale];
        }
        $content = DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', TranslationKey::KIND_CONTENT)->where('k.status', TranslationKey::STATUS_ACTIVE)
            ->where('v.quarantined', 0)->where('v.text', '!=', '')
            ->groupBy('v.language_code')
            ->selectRaw('v.language_code, COUNT(*) AS done, SUM(v.source_hash <> k.source_hash) AS stale')
            ->get();
        foreach ($content as $r) {
            $per[$r->language_code][3] = [(int) $r->done, (int) $r->stale];
        }

        $rows = [];
        foreach (Language::query()->pluck('code') as $code) {
            foreach ($totals as $scope => $total) {
                // the language the keys are written in has nothing to translate
                [$done, $stale] = $code === TranslationText::SOURCE_LANGUAGE ? [$total, 0] : ($per[$code][$scope] ?? [0, 0]);
                $rows[] = ['language_code' => $code, 'scope' => $scope, 'total' => $total, 'translated' => min($done, $total), 'stale' => $stale, 'updated_at' => now()];
            }
        }

        // a language that was purged or deleted leaves no counters behind
        DB::table('translation_stats')->whereNotIn('language_code', array_unique(array_column($rows, 'language_code')) ?: [''])->delete();
        if ($rows !== []) {
            DB::table('translation_stats')->upsert($rows, ['language_code', 'scope'], ['total', 'translated', 'stale', 'updated_at']);
        }

        return $rows;
    }
}
