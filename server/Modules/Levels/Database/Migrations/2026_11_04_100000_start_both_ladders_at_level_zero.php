<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-04: on the wealth and the charm ladders the first level is 0, with zero experience. A user with no experience is level 0 on both, and
 * level 1 is a step above zero (500 on both, until the admin changes it). The wealth ladder of Meow Live had its level 1 at 0 experience, so every new
 * account that opened the levels screen was level 1 on wealth and level 0 on charm.
 *
 * On a server whose ladder has level 1 at 0 experience, that level moves up to 500 (or to one below the next level, when the next level is lower than
 * 501), and the users who sit at level 1 with less experience than that go down to 0. Only level 1 moves, so nobody on another level changes. A ladder
 * whose level 1 is already above zero is not touched. The old exp of every moved level is saved to a file first and `down` puts it back.
 *
 * The users are written in one query per thousand ids, not through the model: no event, no reward job and no queue worker is needed. Each query is its own
 * transaction that tries three times (a deadlock with a user's own write is tried again) and checks again, where it writes, that the user is still at level 1
 * with less experience than the step (somebody who passed it a moment ago stays). The users are done last and from the file the ladder move was saved in, not
 * from what this run moved: a run that was cut off after the ladder moved (a deploy stopped, a lock wait) leaves users at level 1 below the step, and running
 * it again finishes them. Only a row still at the step this migration set is finished (a step the admin changed since is not ours); a run with nothing left
 * to do changes nothing and writes no second file.
 */
return new class extends Migration
{
    /** The first step above zero experience that the shipped ladders have. */
    private const FIRST_STEP = 500;

    /** ladder type => the user column that holds its stored level and the experience behind it (the total the ladder is read with: own + admin offset) */
    private const LADDERS = [
        2 => ['column' => 'sender_level', 'exp' => 'COALESCE(total_diamond_send, 0) + COALESCE(sub_sender_num, 0)'],
        1 => ['column' => 'received_level', 'exp' => 'COALESCE(total_diamond_received, 0) + COALESCE(sub_receiver_num, 0)'],
    ];

    private const CACHES = ['level_tiers', 'level_tiers_data', 'levels_chunks', 'level_tiers_grouped_by_type', 'level_tiers_by_type'];

    public function up(): void
    {
        if (! Schema::hasTable('level_tiers')) {
            return;
        }

        $moves = [];
        foreach (array_keys(self::LADDERS) as $type) {
            $first = DB::table('level_tiers')->where(['type' => $type, 'level' => 1, 'exp' => 0])->first();
            if ($first === null) {
                continue;
            }
            $next = DB::table('level_tiers')->where('type', $type)->where('exp', '>', 0)->min('exp');
            $to = $next === null ? self::FIRST_STEP : min(self::FIRST_STEP, (int) $next - 1);
            if ($to >= 1) {
                $moves[] = ['type' => $type, 'id' => (int) $first->id, 'from' => 0, 'to' => $to];
            }
        }
        if ($moves !== []) {
            $dir = storage_path('app/backups');
            File::ensureDirectoryExists($dir);
            if (File::put($dir . '/levels-first-step-' . now()->format('Ymd-His') . '.json', json_encode($moves)) === false) {
                throw new RuntimeException('could not save the first steps of the ladders before moving them');
            }

            DB::transaction(function () use ($moves) {
                foreach ($moves as $m) {
                    DB::table('level_tiers')->where('id', $m['id'])->update(['exp' => $m['to'], 'updated_at' => now()]);
                }
            }, 3);
        }

        foreach ($this->savedMoves() as $m) {
            if ((int) DB::table('level_tiers')->where('id', $m['id'])->value('exp') === (int) $m['to']) {
                $this->lowerTheUsersBelow((int) $m['type'], (int) $m['to']);
            }
        }

        // every run, also the one that moves nothing: a run cut off after the ladder moved leaves the old steps in the file cache, and the next run has no move to make
        $this->forgetCaches();
    }

    public function down(): void
    {
        if (! Schema::hasTable('level_tiers')) {
            return;
        }

        foreach ($this->savedMoves() as $m) {
            $taken = DB::table('level_tiers')->where(['type' => $m['type'], 'exp' => $m['from']])->exists();
            if (! $taken) {
                DB::table('level_tiers')->where(['id' => $m['id'], 'exp' => $m['to']])->update(['exp' => $m['from'], 'updated_at' => now()]);
            }
        }
        $this->forgetCaches();
    }

    /** @return list<array{type:int,id:int,from:int,to:int}> the moves of the newest file this migration saved (none when it never saved one) */
    private function savedMoves(): array
    {
        $saved = collect(File::glob(storage_path('app/backups/levels-first-step-*.json')))->sort()->last();

        return $saved ? (json_decode(File::get($saved), true) ?: []) : [];
    }

    /** The users at level 1 who have less experience than the new first step: level 0, a thousand ids at a time. */
    private function lowerTheUsersBelow(int $type, int $step): void
    {
        $column = self::LADDERS[$type]['column'];
        if (! Schema::hasColumn('users', $column)) {
            return;
        }

        $after = 0;
        do {
            $ids = DB::table('users')->where($column, 1)->whereRaw(self::LADDERS[$type]['exp'] . ' < ?', [$step])
                ->where('id', '>', $after)->orderBy('id')->limit(1000)->pluck('id');
            if ($ids->isEmpty()) {
                return;
            }
            DB::transaction(fn () => DB::table('users')->whereIn('id', $ids)->where($column, 1)->whereRaw(self::LADDERS[$type]['exp'] . ' < ?', [$step])->update([$column => 0]), 3);
            $after = (int) $ids->last();
        } while (true);
    }

    private function forgetCaches(): void
    {
        foreach (self::CACHES as $key) {
            Cache::forget($key);
        }
    }
};
