<?php

namespace Modules\Gifts\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * One range of the gift banner (owner 2026-11-11): a costly gift worth `min_coins`..`max_coins` draws this strip. The whole table is a few rows
 * and is read on every costly gift, so it is kept as one cache entry that any save or delete forgets (GiftBannerLook reads active()).
 */
class GiftBannerRange extends Model
{
    public const CACHE_KEY = 'gift_banner_ranges:active';

    protected $table = 'f_gifts__banner_ranges';

    protected $guarded = [];

    protected $casts = [
        'min_coins' => 'integer',
        'max_coins' => 'integer',
        'status' => 'boolean',
    ];

    protected static function booted(): void
    {
        $forget = fn () => Cache::forget(self::CACHE_KEY);
        static::saved($forget);
        static::deleted($forget);
    }

    /** @return list<array{min:int,max:?int,img:string,type:string}> the active ranges, the highest start first */
    public static function active(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, fn (): array => self::query()
            ->where('status', 1)
            ->orderByDesc('min_coins')
            ->get(['min_coins', 'max_coins', 'banner_image', 'image_type'])
            ->map(fn (self $r): array => [
                'min' => (int) $r->min_coins,
                'max' => $r->max_coins === null ? null : (int) $r->max_coins,
                'img' => (string) $r->banner_image,
                'type' => (string) $r->image_type,
            ])
            ->all());
    }

    /**
     * Does another active range overlap [$min, $max] (max null = no end)? The screen refuses a save that makes two ranges answer one gift.
     */
    public static function overlaps(int $min, ?int $max, ?int $exceptId = null): bool
    {
        return self::query()
            ->where('status', 1)
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where(fn ($q) => $q->whereNull('max_coins')->orWhere('max_coins', '>=', $min))
            ->when($max !== null, fn ($q) => $q->where('min_coins', '<=', $max))
            ->exists();
    }
}
