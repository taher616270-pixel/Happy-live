<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationKey;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The rows one translation tab shows - one language, one tab (app / panel / content), one filter, one search. The screen pages through
 * them and the sheet exports exactly them, so what you export is what you were looking at.
 */
final class TranslationRows
{
    public const FILTERS = ['all', 'missing', 'stale', 'unclassified'];

    public static function query(string $language, string $scope, string $filter = 'all', string $search = '', string $group = ''): Builder
    {
        return DB::table('translation_keys as k')
            ->leftJoin('translation_values as v', fn ($j) => $j->on('v.key_id', '=', 'k.id')->where('v.language_code', '=', $language))
            ->where('k.status', TranslationKey::STATUS_ACTIVE)
            ->when($scope === 'app', fn ($q) => $q->where('k.kind', TranslationKey::KIND_UI)->where('k.scope_app', 1))
            ->when($scope === 'panel', fn ($q) => $q->where('k.kind', TranslationKey::KIND_UI)->where('k.scope_panel', 1))
            ->when($scope === 'content', fn ($q) => $q->where('k.kind', TranslationKey::KIND_CONTENT))
            ->when($group !== '', fn ($q) => $q->where('k.context', $group))
            // the source language is the text itself: it has nothing missing and nothing stale, its rows hold no value of their own
            ->when($filter === 'missing', fn ($q) => $language === TranslationText::SOURCE_LANGUAGE ? $q->whereRaw('1 = 0') : $q->where(fn ($w) => $w->whereNull('v.id')->orWhere('v.text', '')))
            ->when($filter === 'stale', fn ($q) => $language === TranslationText::SOURCE_LANGUAGE ? $q->whereRaw('1 = 0') : $q->whereNotNull('v.id')->whereColumn('v.source_hash', '!=', 'k.source_hash'))
            ->when($filter === 'unclassified', fn ($q) => $q->where('k.unclassified', 1))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . addcslashes($search, '\\%_') . '%';
                $q->where(fn ($w) => $w->where('k.key_text', 'like', $like)->orWhere('k.source_text', 'like', $like)->orWhere('v.text', 'like', $like));
            });
    }
}
