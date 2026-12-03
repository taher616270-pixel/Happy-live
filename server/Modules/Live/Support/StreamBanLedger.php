<?php

declare(strict_types=1);

namespace Modules\Live\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Live\Services\LiveStreamEngine;

/**
 * The engine bans a person per broadcast (identity + room_name), one row for the pair, so who asked for it is kept here:
 * the strongest ban wins (a kick of a minute never shortens a ban), and lifting what the panel did leaves the host's ban where it is.
 */
final class StreamBanLedger
{
    public const HOST = 'host';

    public const PANEL = 'panel';

    public const ACCOUNT = 'account';

    private const TABLE = 'f_live__stream_bans';

    /** a ban's strength: forever is the strongest */
    public static function rank(?Carbon $until): int
    {
        return $until === null ? PHP_INT_MAX : $until->timestamp;
    }

    private static function rowRank(object $row): int
    {
        return $row->expires_at === null ? PHP_INT_MAX : Carbon::parse($row->expires_at)->timestamp;
    }

    private static function running(): \Illuminate\Database\Query\Builder
    {
        return DB::table(self::TABLE)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** the strongest running ban on the pair (leaving out the rows of one source when asked), or null when none */
    public static function strongest(int $streamId, int $userId, ?string $exceptSource = null): ?object
    {
        $best = null;
        foreach (self::running()->where('stream_id', $streamId)->where('user_id', $userId)->get() as $row) {
            if ($exceptSource !== null && $row->source === $exceptSource) {
                continue;
            }
            if ($best === null || self::rowRank($row) > self::rowRank($best)) {
                $best = $row;
            }
        }

        return $best;
    }

    /** true when what is already running is at least as strong as the new ban: the engine already holds him at least as long */
    public static function isHeld(int $streamId, int $userId, ?Carbon $until): bool
    {
        $best = self::strongest($streamId, $userId);

        return $best !== null && self::rowRank($best) >= self::rank($until);
    }

    /** records the ban of one source; it never replaces a stronger one of the same source that is still running */
    public static function record(int $streamId, int $userId, string $source, ?Carbon $until): ?object
    {
        $own = DB::table(self::TABLE)->where(['stream_id' => $streamId, 'user_id' => $userId, 'source' => $source])->first();
        if ($own !== null && self::rowRank($own) > time() && self::rowRank($own) >= self::rank($until)) {
            return $own;
        }
        DB::table(self::TABLE)->updateOrInsert(
            ['stream_id' => $streamId, 'user_id' => $userId, 'source' => $source],
            ['expires_at' => $until, 'updated_at' => now(), 'created_at' => $own->created_at ?? now()]
        );

        return $own;
    }

    /** puts the row of one source back as [record] found it (nothing, or the row it had): the engine refused the ban it was written for */
    public static function restore(int $streamId, int $userId, string $source, ?object $before): void
    {
        $row = ['stream_id' => $streamId, 'user_id' => $userId, 'source' => $source];
        if ($before === null) {
            DB::table(self::TABLE)->where($row)->delete();

            return;
        }
        DB::table(self::TABLE)->where($row)->update(['expires_at' => $before->expires_at, 'updated_at' => $before->updated_at]);
    }

    /** one at a time per (stream, user): the engine's ban of a pair is written, read and lifted under it, so a lift never lands between a ban and its record */
    public static function exclusive(int $streamId, int $userId, \Closure $work): mixed
    {
        return \Illuminate\Support\Facades\Cache::lock('live_stream_ban:' . $streamId . ':' . $userId, 20)->block(3, $work);
    }

    public static function forget(int $streamId, int $userId, string $source): void
    {
        DB::table(self::TABLE)->where(['stream_id' => $streamId, 'user_id' => $userId, 'source' => $source])->delete();
    }

    /** @return list<object> every row of one source on a user */
    public static function ofSource(int $userId, string $source): array
    {
        return DB::table(self::TABLE)->where('user_id', $userId)->where('source', $source)->get()->all();
    }

    /** @return list<object> the bans of the host and the panel that are still running on this user */
    public static function runningOfUser(int $userId): array
    {
        return self::running()->where('user_id', $userId)->whereIn('source', [self::HOST, self::PANEL])->get()->all();
    }

    /** @return list<array{user_id:int,name:?string,expires_at:?string}> who is kept out of this stream now (the strongest of each), the longest first */
    public static function listForStream(int $streamId): array
    {
        $rows = self::running()->where('stream_id', $streamId)->get()->groupBy('user_id')
            ->map(fn ($g) => $g->sortByDesc(fn ($r) => self::rowRank($r))->first());
        $names = DB::table('users')->whereIn('id', $rows->keys())->pluck('name', 'id');

        return $rows->sortByDesc(fn ($r) => self::rowRank($r))->map(fn ($r) => [
            'user_id' => (int) $r->user_id,
            'name' => $names[$r->user_id] ?? null,
            'expires_at' => $r->expires_at === null ? null : Carbon::parse($r->expires_at)->toIso8601String(),
        ])->values()->all();
    }

    public static function forgetAccount(int $userId): void
    {
        DB::table(self::TABLE)->where('user_id', $userId)->where('source', self::ACCOUNT)->delete();
    }

    /** sends the strongest running ban of the pair to the engine again, for what is left of it; false when none is running */
    public static function reapply(LiveStreamEngine $engine, int $streamId, int $userId, ?array &$outcome = null, ?string $exceptSource = null): bool
    {
        $best = self::strongest($streamId, $userId, $exceptSource);
        if ($best === null) {
            return false;
        }
        $seconds = $best->expires_at === null ? null : max(1, Carbon::parse($best->expires_at)->timestamp - now()->timestamp);
        $engine->banUser((string) $userId, (string) $streamId, null, $seconds, $outcome);

        return true;
    }
}
