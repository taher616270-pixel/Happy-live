<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The gender of a person (0 female, 1 male, null not chosen) is a column of the user: the sign-up data screen sends the name and the gender.
 * New users start with 1, as the profile row of a new user always did.
 *
 * A server whose profiles still hold a gender (the personal data used to keep it there) hands it to the new column here, once: the
 * profiles table is only read, never changed, and a server without one skips the copy.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'gender')) {
            Schema::table('users', function (Blueprint $table) {
                $table->integer('gender')->nullable()->default(1);
            });
        }

        if (! Schema::hasTable('profiles') || ! Schema::hasColumn('profiles', 'gender') || ! Schema::hasColumn('profiles', 'user_id')) {
            return;
        }

        // read in steps without a lock, write the ids just read: a gap lock over a range of the users table would stop sign-ups
        $lastUserId = 0;
        do {
            $rows = DB::table('profiles')->where('user_id', '>', $lastUserId)->orderBy('user_id')->limit(1000)->get(['user_id', 'gender']);
            $byGender = [];
            foreach ($rows as $row) {
                $byGender[$row->gender === null ? 'null' : (string) $row->gender][] = (int) $row->user_id;
                $lastUserId = (int) $row->user_id;
            }
            foreach ($byGender as $gender => $ids) {
                DB::table('users')->whereIn('id', $ids)->update(['gender' => $gender === 'null' ? null : (int) $gender]);
            }
        } while ($rows->count() === 1000);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'gender')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('gender');
            });
        }
    }
};
