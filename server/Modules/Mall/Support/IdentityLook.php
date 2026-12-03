<?php

declare(strict_types=1);

namespace Modules\Mall\Support;

use App\Support\IdentityAttributes;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What the bag says about how a user looks next to the name (the frame, its type, the colour of the name) as identity attributes, and the one place the
 * writers of what a user wears tell the base that it changed (IdentityAttributes::changed: pushed once per 5 seconds per user, after the commit, never throws).
 *
 * A write that goes through the Pack model is seen by PackObserver; a write that goes around it (a builder update or delete) calls [changed] or
 * [around] itself. IdentityLookWritersTest lists every file that writes packs and fails for one that is not classified.
 */
final class IdentityLook
{
    /** the pack type of the frame */
    public const FRAME = 4;

    /** the privilege type of the coloured name (what the VIP switch of that name governs) */
    public const NAME_COLOR = 18;

    /** the most users one write tells about: an ended batch is pushed one by one, and a sweep that ended more than this tells the rest on their next change */
    private const MOST_OWNERS = 2000;

    public static function changed(int $userId): void
    {
        if ($userId > 0) {
            IdentityAttributes::changed($userId);
        }
    }

    /** @param iterable<int|string|null> $userIds */
    public static function changedMany(iterable $userIds): void
    {
        foreach ($userIds as $id) {
            self::changed((int) $id);
        }
    }

    /**
     * Who wears a frame among the rows a builder is about to delete or move: read BEFORE the write (after it the rows are gone), told AFTER it.
     *
     * @param EloquentBuilder|QueryBuilder $rows the packs the write touches
     * @return list<int>
     */
    public static function wornFrameOwners(EloquentBuilder|QueryBuilder $rows): array
    {
        try {
            $query = $rows instanceof EloquentBuilder ? (clone $rows)->toBase() : clone $rows;
            $query->orders = null;
            $query->limit = null;

            return $query->where('packs.type', self::FRAME)->where('packs.is_used', 1)->distinct()->limit(self::MOST_OWNERS)
                ->pluck('packs.user_id')->map(static fn ($id) => (int) $id)->all();
        } catch (Throwable $e) {
            Log::error('identity look: could not read who wears the packs about to change', ['exception' => $e]);

            return [];
        }
    }

    /**
     * Run a builder write on packs and tell the owners of the worn frames it touched.
     *
     * @param callable():mixed $write
     */
    public static function around(EloquentBuilder|QueryBuilder $rows, callable $write): mixed
    {
        $owners = self::wornFrameOwners($rows);
        $result = $write();
        self::changedMany($owners);

        return $result;
    }
}
