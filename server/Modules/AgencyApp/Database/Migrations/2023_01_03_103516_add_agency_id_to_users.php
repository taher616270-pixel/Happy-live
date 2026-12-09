<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddAgencyIdToUsers extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // guarded (11-14): a server whose users already carry the column from the old single app, with no line of this migration
        // in `migrations` (appgo-test, Meow Live, the clients), refused the whole agencies install with 1060 Duplicate column
        if (Schema::hasColumn('users', 'agency_id')) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger ('agency_id')->nullable ()->default (0);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            //
        });
    }
}
