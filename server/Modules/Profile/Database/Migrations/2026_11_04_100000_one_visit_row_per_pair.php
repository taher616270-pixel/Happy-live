<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A pair (who looked, whose profile) is one row, and the database now says so: two visits at the same moment both found no row and both
 * wrote one, so the visitor showed twice in the list.
 *
 * up(): in each pair that has more than one row the oldest row stays, with the newest of their stamps (created_at is the day the row counts
 * from, updated_at the last visit), and the others go; then the pair is made unique. The rows that go are first copied, whole, to
 * f_profile__profile_visitors_duplicates_backup. It works BATCH pairs at a time, three statements per batch, so a table with hundreds of
 * thousands of doubled pairs takes seconds, not an hour. down(): removes the unique key, puts those rows back and drops the copy (the
 * stamps the kept row took stay on it).
 */
return new class extends Migration
{
    private const INDEX = 'profile_visitors_pair_unique';

    private const BACKUP = 'f_profile__profile_visitors_duplicates_backup';

    private const BATCH = 5000;

    public function up(): void
    {
        if (! Schema::hasTable('profile_visitors') || $this->hasUniqueKey()) {
            return;
        }

        while (($oldest = $this->oldestOfTheDoubledPairs()) !== []) {
            if (! Schema::hasTable(self::BACKUP)) {
                DB::statement('CREATE TABLE ' . self::BACKUP . ' LIKE profile_visitors');
            }
            $this->merge($oldest);
        }

        Schema::table('profile_visitors', function ($table) {
            $table->unique(['user_id', 'visitor_id'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('profile_visitors') && $this->hasUniqueKey()) {
            Schema::table('profile_visitors', function ($table) {
                $table->dropUnique(self::INDEX);
            });
        }
        if (Schema::hasTable('profile_visitors') && Schema::hasTable(self::BACKUP)) {
            DB::statement('INSERT IGNORE INTO profile_visitors SELECT * FROM ' . self::BACKUP);
            Schema::drop(self::BACKUP);
        }
    }

    /** @return list<int> the oldest row (lowest id) of up to BATCH pairs that have more than one row */
    private function oldestOfTheDoubledPairs(): array
    {
        return DB::table('profile_visitors')->selectRaw('MIN(id) AS oldest')->groupBy('user_id', 'visitor_id')->havingRaw('COUNT(*) > 1')
            ->limit(self::BATCH)->pluck('oldest')->map(fn ($id) => (int) $id)->all();
    }

    /** @param  list<int>  $oldest  one batch: the other rows of these pairs are copied whole, the oldest takes the newest stamps, the others are deleted */
    private function merge(array $oldest): void
    {
        $in = implode(',', $oldest);

        DB::transaction(function () use ($in) {
            DB::statement('INSERT IGNORE INTO ' . self::BACKUP . " SELECT v.* FROM profile_visitors v JOIN profile_visitors o ON o.user_id = v.user_id AND o.visitor_id = v.visitor_id WHERE o.id IN ({$in}) AND v.id <> o.id");
            DB::statement("UPDATE profile_visitors o JOIN (SELECT k.id AS oldest, MAX(v.created_at) AS created_at, MAX(v.updated_at) AS updated_at FROM profile_visitors k JOIN profile_visitors v ON v.user_id = k.user_id AND v.visitor_id = k.visitor_id WHERE k.id IN ({$in}) GROUP BY k.id) m ON m.oldest = o.id SET o.created_at = m.created_at, o.updated_at = m.updated_at");
            DB::statement("DELETE v FROM profile_visitors v JOIN profile_visitors o ON o.user_id = v.user_id AND o.visitor_id = v.visitor_id WHERE o.id IN ({$in}) AND v.id <> o.id");
        });
    }

    private function hasUniqueKey(): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', DB::raw('DATABASE()'))->where('table_name', 'profile_visitors')
            ->where('non_unique', 0)->where('index_name', self::INDEX)->exists();
    }
};
