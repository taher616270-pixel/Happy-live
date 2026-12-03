<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every user has his profile row (the photo and the covers hang on it). A new user gets it from the user_created listener, but a user who
 * existed before the profile was installed has none, and the profile screen showed him no photo. This gives each of them an empty row,
 * once: only users with no row, one insert for each batch of ids, nothing existing is touched, and running it again inserts nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('profiles') || ! Schema::hasTable('users')) {
            return;
        }

        $last = 0;
        do {
            $ids = DB::table('users')
                ->where('users.id', '>', $last)
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('profiles')->whereColumn('profiles.user_id', 'users.id'))
                ->orderBy('users.id')
                ->limit(1000)
                ->pluck('users.id');

            if ($ids->isNotEmpty()) {
                $now = now();
                DB::table('profiles')->insert($ids->map(fn ($id) => ['user_id' => $id, 'created_at' => $now, 'updated_at' => $now])->all());
                $last = (int) $ids->last();
            }
        } while ($ids->count() === 1000);
    }

    public function down(): void
    {
        // nothing to undo: an empty row is what every user has
    }
};
