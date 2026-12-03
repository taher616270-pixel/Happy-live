<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The advanced-login feature's app switch is the app_features row 'advanced_login'. feature:install creates it (closed), but a
 * server that signed users up by phone or a social account before this was a feature never ran feature:install, so it has no
 * row; a missing row means open on both sides yet cannot be seen or switched in the panel's app-features screen.
 *
 * This puts the row there, OPEN, so nothing changes for the users and the owner can see and close it. Insert-if-missing: a row
 * that exists (open or closed) is never touched, and running it again changes nothing.
 *
 * Only on a server that HAD those sign-ups: the evidence is a user with a phone or a social id. The feature has no tables of its
 * own, so the batch of its migrations cannot tell an old server from feature:install's own run; the users can. On a server
 * without such users feature:install's closed row stays closed.
 */
return new class extends Migration {
    private const IDENTITY_COLUMNS = ['phone', 'google_id', 'huawei_id', 'apple_id'];

    public function up(): void
    {
        if (! Schema::hasTable('app_features') || ! Schema::hasTable('users')) {
            return;
        }

        $present = array_values(array_filter(self::IDENTITY_COLUMNS, fn (string $c): bool => Schema::hasColumn('users', $c)));
        if ($present === []) {
            return;
        }

        $had = DB::table('users')->where(function ($q) use ($present): void {
            foreach ($present as $column) {
                $q->orWhere(function ($w) use ($column): void {
                    $w->whereNotNull($column)->where($column, '!=', '');
                });
            }
        })->exists();

        if (! $had) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Advanced Login Feature',
            'slug' => 'advanced_login',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
