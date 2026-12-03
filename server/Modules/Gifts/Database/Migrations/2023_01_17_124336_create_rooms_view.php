<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Anonymous, not `class CreateRoomsView`: a named migration class is declared by
 * whichever code requires the file, and PHP kills the process on the second
 * declaration. Two things require this file in one test process - Laravel's
 * Migrator when RefreshDatabase runs migrate:fresh, and
 * tests/Feature/ViewMigrationsSurviveReinstallTest, which requires every
 * view-creating migration by hand. The feat-root run died on that pair with
 * "Cannot declare class CreateRoomsView, because the name is already in use",
 * taking the last 8 tests and the whole summary with it.
 *
 * Renaming nothing: the `migrations` table records the file name
 * (2023_01_17_124336_create_rooms_view), never the class, so an installed
 * database still sees this migration as run.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("DROP VIEW IF EXISTS rooms_view_with_today_rank");
        // the view reads the rooms' table: a server without the rooms has no view to make
        if (! Schema::hasTable('rooms')) {
            return;
        }
        DB::statement('
        CREATE VIEW rooms_view_with_today_rank AS
        SELECT *,(SELECT SUM(giftPrice) FROM gift_logs WHERE roomowner_id = r.uid AND CAST(created_at AS DATE) = CAST(NOW() AS DATE)) AS today_rank FROM rooms as r;
        ');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("DROP VIEW IF EXISTS rooms_view_with_today_rank");
    }
};
