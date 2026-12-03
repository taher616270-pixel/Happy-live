<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The weekly star is ranked on two boards, who SENT the most and who RECEIVED the most, and pays up to the tenth place (owner, 2026-11-15).
 *
 *  - rewards.side says which board a prize belongs to ('sender' or 'receiver'); every prize that exists is the sender's, which is what the
 *    page ranked before.
 *  - rewards.rank_from / rank_to say which places a prize is paid to (TOP 1, TOP 2-3, TOP 4-10). A row with neither keeps the meaning it
 *    always had: `level` is the one place it is paid to, so no prize that exists changes who it is paid to.
 *  - winners.side says which board the winner stood on, and the one-winner-per-user guard becomes one per user and board (a user can be the
 *    top sender and the top receiver of the same week).
 *
 * Nothing is deleted or rewritten: only columns and an index are added, and the old unique index is replaced by the wider one.
 */
return new class extends Migration {
    private const OLD_UNIQUE = 'winners_weekly_star_user_unique';

    private const NEW_UNIQUE = 'winners_weekly_star_side_user_unique';

    public function up(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            if (! Schema::hasColumn('rewards', 'side')) {
                $table->string('side', 8)->default('sender')->after('level');
            }
            if (! Schema::hasColumn('rewards', 'rank_from')) {
                $table->unsignedTinyInteger('rank_from')->nullable()->after('side');
            }
            if (! Schema::hasColumn('rewards', 'rank_to')) {
                $table->unsignedTinyInteger('rank_to')->nullable()->after('rank_from');
            }
        });

        Schema::table('winners', function (Blueprint $table) {
            if (! Schema::hasColumn('winners', 'side')) {
                $table->string('side', 8)->default('sender')->after('user_id');
            }
        });

        if (! $this->hasIndex('winners', self::NEW_UNIQUE)) {
            Schema::table('winners', function (Blueprint $table) {
                $table->unique(['weekly_star_id', 'side', 'user_id'], self::NEW_UNIQUE);
            });
        }
        if ($this->hasIndex('winners', self::OLD_UNIQUE)) {
            Schema::table('winners', function (Blueprint $table) {
                $table->dropUnique(self::OLD_UNIQUE);
            });
        }
    }

    public function down(): void
    {
        $duplicates = DB::table('winners')->select('weekly_star_id', 'user_id')->groupBy('weekly_star_id', 'user_id')->havingRaw('COUNT(*) > 1')->exists();
        if (! $duplicates && ! $this->hasIndex('winners', self::OLD_UNIQUE)) {
            Schema::table('winners', function (Blueprint $table) {
                $table->unique(['weekly_star_id', 'user_id'], self::OLD_UNIQUE);
            });
        }
        if ($this->hasIndex('winners', self::NEW_UNIQUE) && ($duplicates === false)) {
            Schema::table('winners', function (Blueprint $table) {
                $table->dropUnique(self::NEW_UNIQUE);
            });
        }
        // the columns stay while a user stands on both boards: dropping them would merge two winners into one row
        if (! $duplicates) {
            Schema::table('winners', fn (Blueprint $table) => $table->dropColumn('side'));
            Schema::table('rewards', fn (Blueprint $table) => $table->dropColumn(['side', 'rank_from', 'rank_to']));
        }
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $index) => $index['name'] === $name);
    }
};
