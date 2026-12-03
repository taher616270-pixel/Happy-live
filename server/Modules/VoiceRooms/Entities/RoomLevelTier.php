<?php

namespace Modules\VoiceRooms\Entities;

use App\Support\FeatureCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/**
 * The room-level ladder: the rows of the shared `level_tiers` table whose type is 4 (and no other type, see TYPE). The
 * rooms read and write only their own type; the table itself is the platform's shared ladder store.
 *
 * Level resolution is `where exp <= total orderByDesc(exp)`, so within the type a higher level must always hold a strictly
 * higher exp: the guard in saving() is the one the shared ladder observer applies to every type.
 */
class RoomLevelTier extends Model
{
    use \App\Models\Concerns\TranslatableContent;

    public const TYPE = 4;

    public const CACHE_KEY = 'room_levels_all';

    protected $table = 'level_tiers';

    protected $fillable = ['type', 'img', 'exp', 'level', 'di', 'co', 'name'];

    /** the name is one box in the default language; the other languages come from the translation screen */
    protected function translatableFields(): array
    {
        return ['name' => ['max_length' => 191]];
    }

    /** fired after any write to the ladder, so whoever caches the shared table can drop it (the rooms do not know who) */
    public const CHANGED_EVENT = 'level_tiers.changed';

    protected static function booted(): void
    {
        static::addGlobalScope('room_type', fn (Builder $q) => $q->where('level_tiers.type', self::TYPE));

        static::creating(function (self $tier): void {
            $tier->type = self::TYPE;
        });

        static::saving(function (self $tier): void {
            $tier->type = self::TYPE;
            if (! $tier->isDirty(['exp', 'level'])) {
                return;
            }
            $exp = (int) $tier->exp;
            $level = (int) $tier->level;

            $below = self::query()->where('level', '<', $level)
                ->when($tier->exists, fn ($q) => $q->where('id', '!=', $tier->id))
                ->orderByDesc('level')->first();
            if ($below && (int) $below->exp >= $exp) {
                throw ValidationException::withMessages([
                    'exp' => __('Room level: Exp must be strictly ascending: level :a already holds :x, so level :b needs more than that.', [
                        'a' => $below->level, 'x' => number_format($below->exp), 'b' => $level,
                    ]),
                ]);
            }

            $above = self::query()->where('level', '>', $level)
                ->when($tier->exists, fn ($q) => $q->where('id', '!=', $tier->id))
                ->orderBy('level')->first();
            if ($above && (int) $above->exp <= $exp) {
                throw ValidationException::withMessages([
                    'exp' => __('Room level: Exp must be strictly ascending: level :a holds :x, so level :b must stay below that.', [
                        'a' => $above->level, 'x' => number_format($above->exp), 'b' => $level,
                    ]),
                ]);
            }
        });

        static::saved(fn () => self::flushCaches());
        static::deleted(fn () => self::flushCaches());
    }

    public static function flushCaches(): void
    {
        FeatureCache::for('rooms')->forget(self::CACHE_KEY);
        Event::dispatch(self::CHANGED_EVENT, [self::TYPE]);
    }
}
