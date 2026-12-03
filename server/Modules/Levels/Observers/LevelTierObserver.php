<?php

namespace Modules\Levels\Observers;

use Modules\Levels\Entities\LevelTier;
use Illuminate\Validation\ValidationException;

class LevelTierObserver
{
    /**
     * Strict-ascending guard on the shared Eloquent save point (grid inline
     * edits + create/edit forms). Level resolution is `where exp <= total
     * orderByDesc(exp)`, so within a type a higher level must always hold a
     * strictly higher exp.
     */
    public function saving(LevelTier $vip): void
    {
        if (! $vip->isDirty(['exp', 'level', 'type'])) {
            return;
        }

        $exp = (int) $vip->exp;
        $level = (int) $vip->level;
        $type = (int) $vip->type;

        $below = LevelTier::where('type', $type)->where('level', '<', $level)
            ->when($vip->exists, fn ($q) => $q->where('id', '!=', $vip->id))
            ->orderByDesc('level')->first();
        if ($below && (int) $below->exp >= $exp) {
            throw ValidationException::withMessages([
                'exp' => __('Exp must be strictly ascending: level :a already holds :x, so level :b needs more than that.', [
                    'a' => $below->level, 'x' => number_format($below->exp), 'b' => $level,
                ]),
            ]);
        }

        $above = LevelTier::where('type', $type)->where('level', '>', $level)
            ->when($vip->exists, fn ($q) => $q->where('id', '!=', $vip->id))
            ->orderBy('level')->first();
        if ($above && (int) $above->exp <= $exp) {
            throw ValidationException::withMessages([
                'exp' => __('Exp must be strictly ascending: level :a holds :x, so level :b must stay below that.', [
                    'a' => $above->level, 'x' => number_format($above->exp), 'b' => $level,
                ]),
            ]);
        }
    }

    public function saved(LevelTier $vip): void
    {
        LevelTier::flushLevelCaches();
        if ($vip->wasRecentlyCreated || $vip->wasChanged(['exp', 'level', 'type'])) {
            self::recalculate((int) $vip->type);
        }
    }

    public function deleted(LevelTier $vip): void
    {
        LevelTier::flushLevelCaches();
        self::recalculate((int) $vip->type);
    }

    public static function recalculate(int $type): void
    {
        $ladder = [2 => 'wealth', 1 => 'charm'][$type] ?? null;
        if ($ladder !== null) {
            \Modules\Levels\Jobs\RecalculateLadderLevels::request($ladder);
        }
    }
}