<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A pair (who follows, who is followed) is one row. Accepting a friend request wrote a second follow beside a follow that was
 * already there, so the person showed twice in the list and the counts were one too many.
 *
 * up(): in each pair that has more than one row the oldest row stays (active if any of them was active) and the others go;
 * the fans and followings of the people touched are counted again from the rows (the friends are counted by 2026_11_03_120000); then the pair is made unique.
 * The rows that go are first copied, whole, to f_profile__follows_duplicates_backup. down(): removes the unique key, puts those rows back
 * (the key first, so they can come back) and drops the copy. A row that stayed active because one of its doubles was active stays active.
 */
return new class extends Migration
{
    private const INDEX = 'follows_pair_unique';

    private const BACKUP = 'f_profile__follows_duplicates_backup';

    public function up(): void
    {
        if (! Schema::hasTable('follows') || $this->hasUniqueKey()) {
            return;
        }

        if (! Schema::hasTable(self::BACKUP)) {
            DB::statement('CREATE TABLE ' . self::BACKUP . ' LIKE follows');
        }
        $touched = [];
        $pairs = DB::table('follows')->select('user_id', 'followed_user_id')->groupBy('user_id', 'followed_user_id')->havingRaw('COUNT(*) > 1')->get();
        foreach ($pairs as $pair) {
            DB::transaction(function () use ($pair, &$touched) {
                $rows = DB::table('follows')->where('user_id', $pair->user_id)->where('followed_user_id', $pair->followed_user_id)->orderBy('id')->lockForUpdate()->get();
                $keep = $rows->first();
                if ($rows->contains(fn ($r) => (int) $r->status === 1) && (int) $keep->status !== 1) {
                    DB::table('follows')->where('id', $keep->id)->update(['status' => 1]);
                }
                $extra = $rows->skip(1)->pluck('id')->all();
                DB::table(self::BACKUP)->insertOrIgnore(DB::table('follows')->whereIn('id', $extra)->get()->map(fn ($r) => (array) $r)->all());
                DB::table('follows')->whereIn('id', $extra)->delete();
            });
            $touched[$pair->user_id] = $touched[$pair->followed_user_id] = true;
        }
        if ($touched !== []) {
            // written here, a migration does not call the application's code: friendships (a later table) have no part in these two numbers
            foreach (array_map('intval', array_keys($touched)) as $id) {
                DB::update('UPDATE users u SET
                    u.number_of_fans = (SELECT COUNT(*) FROM follows f JOIN (SELECT id FROM users WHERE deleted_at IS NULL) lu ON lu.id = f.user_id WHERE f.followed_user_id = u.id),
                    u.number_of_followings = (SELECT COUNT(*) FROM follows f JOIN (SELECT id FROM users WHERE deleted_at IS NULL) lu ON lu.id = f.followed_user_id WHERE f.user_id = u.id)
                    WHERE u.id = ?', [$id]);
            }
        }

        Schema::table('follows', function ($table) {
            $table->unique(['user_id', 'followed_user_id'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('follows') && $this->hasUniqueKey()) {
            Schema::table('follows', function ($table) {
                $table->dropUnique(self::INDEX);
            });
        }
        if (Schema::hasTable('follows') && Schema::hasTable(self::BACKUP)) {
            DB::statement('INSERT IGNORE INTO follows SELECT * FROM ' . self::BACKUP);
            Schema::drop(self::BACKUP);
        }
    }

    private function hasUniqueKey(): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', DB::raw('DATABASE()'))->where('table_name', 'follows')
            ->where('non_unique', 0)->whereIn('index_name', [self::INDEX, 'uniq_follow_pair'])->exists();
    }
};
