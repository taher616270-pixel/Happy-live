<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The rewards a room owner wins when his room reaches a level are the rooms' (the room level, its reward intervals, its
 * listener and its message belong to the rooms; the levels dropped them that day). Their three tables are the levels' old ones, kept to the
 * column: an interval of room levels (min..max), the rewards of an interval, and the rows of who won which interval.
 *
 * A server that had them in the levels' tables (level_intervals type 3, their reward_level_intervals and winner_level_intervals) gets every
 * row here, its id kept in legacy_id: the same amounts, the same intervals, and nobody who already won an interval wins it again. Nothing
 * of the levels' tables is changed or deleted. A server without them starts with no interval, as the levels did. Safe to run any number of times.
 */
return new class extends Migration {
    private const INTERVALS = 'f_voice_rooms__level_intervals';

    private const REWARDS = 'f_voice_rooms__level_rewards';

    private const WINNERS = 'f_voice_rooms__level_winners';

    /** the room ladder's type in the levels' shared interval table */
    private const LEGACY_ROOM_TYPE = 3;

    public function up(): void
    {
        if (! Schema::hasTable(self::INTERVALS)) {
            Schema::create(self::INTERVALS, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->string('name')->nullable();
                $table->integer('min');
                $table->integer('max');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable(self::REWARDS)) {
            Schema::create(self::REWARDS, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->unsignedBigInteger('interval_id')->nullable()->index();
                $table->string('type');
                $table->string('target');
                $table->unsignedTinyInteger('expire')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable(self::WINNERS)) {
            Schema::create(self::WINNERS, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->unsignedInteger('user_id');
                $table->unsignedBigInteger('reward_id')->nullable();
                $table->integer('user_level');
                $table->integer('min');
                $table->integer('max');
                $table->string('type');
                $table->unsignedBigInteger('interval_id')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'interval_id']);
            });
        }

        $this->bringTheLevelsRows();
    }

    private function bringTheLevelsRows(): void
    {
        if (! Schema::hasTable('level_intervals') || ! Schema::hasColumn('level_intervals', 'type')) {
            return;
        }

        foreach (DB::table('level_intervals')->where('type', self::LEGACY_ROOM_TYPE)->orderBy('id')->get() as $interval) {
            DB::table(self::INTERVALS)->insertOrIgnore([
                'legacy_id' => $interval->id,
                'name' => $interval->name,
                'min' => $interval->min,
                'max' => $interval->max,
                'created_at' => $interval->created_at,
                'updated_at' => $interval->updated_at,
            ]);
        }

        /** legacy interval id => the rooms' interval id */
        $ids = DB::table(self::INTERVALS)->whereNotNull('legacy_id')->pluck('id', 'legacy_id')->all();
        if ($ids === []) {
            return;
        }

        if (Schema::hasTable('reward_level_intervals')) {
            foreach (DB::table('reward_level_intervals')->whereIn('level_interval_id', array_keys($ids))->orderBy('id')->get() as $reward) {
                DB::table(self::REWARDS)->insertOrIgnore([
                    'legacy_id' => $reward->id,
                    'interval_id' => $ids[$reward->level_interval_id],
                    'type' => $reward->type,
                    'target' => $reward->target,
                    'expire' => $reward->expire,
                    'created_at' => $reward->created_at,
                    'updated_at' => $reward->updated_at,
                ]);
            }
        }

        if (! Schema::hasTable('winner_level_intervals') || ! Schema::hasColumn('winner_level_intervals', 'level_interval_id')) {
            return;
        }

        /** legacy reward id => the rooms' reward id; a winner of a reward that is gone has none (null): its old id is the levels', and here it could name another reward */
        $rewards = DB::table(self::REWARDS)->whereNotNull('legacy_id')->pluck('id', 'legacy_id')->all();
        DB::table('winner_level_intervals')->whereIn('level_interval_id', array_keys($ids))->orderBy('id')
            ->chunk(1000, function ($winners) use ($ids, $rewards) {
                $rows = [];
                foreach ($winners as $winner) {
                    $rows[] = [
                        'legacy_id' => $winner->id,
                        'user_id' => $winner->user_id,
                        'reward_id' => $rewards[$winner->reward_level_interval_id] ?? null,
                        'user_level' => $winner->user_level,
                        'min' => $winner->min,
                        'max' => $winner->max,
                        'type' => $winner->type,
                        'interval_id' => $ids[$winner->level_interval_id],
                        'created_at' => $winner->created_at,
                        'updated_at' => $winner->updated_at,
                    ];
                }
                DB::table(self::WINNERS)->insertOrIgnore($rows);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::WINNERS);
        Schema::dropIfExists(self::REWARDS);
        Schema::dropIfExists(self::INTERVALS);
    }
};
