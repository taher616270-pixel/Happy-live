<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.family_id is the families' column (it used to be created by the base's add_fields_to_users). A server that already has it keeps it
 * and its index; a base installed alone has neither.
 */
class AddFamilyIdToUsers extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('users', 'family_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedInteger('family_id')->nullable()->default(0);
            });
        }

        // the index is the families' too: a base installed alone has neither the column nor the index
        if (DB::select("SHOW INDEX FROM `users` WHERE Key_name = 'idx_users_family_id'") === []) {
            Schema::table('users', function (Blueprint $table) {
                $table->index('family_id', 'idx_users_family_id');
            });
        }
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            //
        });
    }
}
