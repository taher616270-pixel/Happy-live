<?php

namespace Modules\Levels\Entities;

use Modules\Levels\Services\LevelTierCollectionBuilderService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class LevelTier extends Model
{
    use HasFactory;
    use \App\Models\Concerns\TranslatableContent;

    /** the name is one box in the default language; the other languages come from the translation screen */
    protected function translatableFields(): array
    {
        return ['name' => ['max_length' => 191]];
    }

    public static $useCache = true;

    protected $table = 'level_tiers';

    protected $fillable = [
        'type',
        'img',
        'exp',
        'level',
        'di',
        'co',
        'name',
    ];

    public static function getCached(): Collection
    {
        return Cache::rememberForever('level_tiers', fn () => self::all());
    }

    /**
     * Single choke point for every cache keyed on level_tiers rows. Used by the
     * LevelTierObserver (Eloquent writes) and the curve generator (bulk DB writes
     * that bypass observers).
     */
    public static function flushLevelCaches(): void
    {
        foreach (['level_tiers', 'levels_chunks', 'level_tiers_grouped_by_type'] as $key) {
            Cache::forget($key);
        }
        Cache::rememberForever('level_tiers', fn () => self::all());

        // the catalogue keeps this request's ladders: a write inside the request must not be answered from them
        $catalog = app(\Modules\Levels\Contracts\LevelTierCatalog::class);
        if ($catalog instanceof \Modules\Levels\Services\EloquentLevelTierCatalog) {
            $catalog->flush();
        }
    }

    /**
     * The ladders grouped by type, cached. The table is tiny and almost static, so a short cache removes the per-row
     * DB::table('level_tiers')->get() that level_center performs for every user in a list response. Flushed with the other level caches.
     */
    public static function groupedByTypeCached(): Collection
    {
        return Cache::remember('level_tiers_grouped_by_type', now()->addMinutes(10), function () {
            return \Illuminate\Support\Facades\DB::table('level_tiers')->orderBy('level')->get()->groupBy('type');
        });
    }

    public static function collectionBuilder(): LevelTierCollectionBuilderService
    {
        return new LevelTierCollectionBuilderService();
    }
}
