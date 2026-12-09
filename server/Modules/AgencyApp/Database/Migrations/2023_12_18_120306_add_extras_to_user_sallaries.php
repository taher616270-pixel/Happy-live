<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * Guarded on 2026-09-07, for the same reason its sibling
 * 2023_12_18_120306_add_extras_to_user_target.php already was.
 *
 * This shipped as a bare ADD COLUMN of a NOT NULL json with no default. A client
 * schema is seeded from a dump taken elsewhere, so a client can already carry
 * `extras` while having no row for this migration in its migrations table -
 * exactly the state measured on one client, where the column was present and
 * nullable. On any install in that state the migration would abort the whole
 * `php artisan migrate` mid-run with "Duplicate column name 'extras'", leaving
 * the database half upgraded. On a table that already holds rows, a NOT NULL
 * json column is refused outright.
 *
 * hasColumn() makes it a no-op wherever the column exists, and nullable() makes
 * it addable where it does not. Editing an already-executed migration does not
 * re-run it on databases that recorded it; this only changes what happens on an
 * install that has not.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('user_sallaries', 'extras')) {
            return;
        }

        Schema::table('user_sallaries', function (Blueprint $table) {
            $table->json('extras')->nullable();
        });
    }

    public function down()
    {
        if (! Schema::hasColumn('user_sallaries', 'extras')) {
            return;
        }

        Schema::table('user_sallaries', function (Blueprint $table) {
            $table->dropColumn('extras');
        });
    }
};
