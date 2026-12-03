<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A new stream must never take an id a room has: the engine names a broadcast by that id, and the gift sources look a target up by it. The streams that
 * were rooms keep their old ids (live:copy-streams), so the next id starts a million above the highest id of both tables. Only ever raised, never lowered,
 * so a second run, or a server where live:copy-streams already did it, changes nothing.
 */
return new class extends Migration
{
    private const GAP = 1000000;

    public function up(): void
    {
        if (! Schema::hasTable('f_live__streams') || ! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $highest = (int) DB::table('f_live__streams')->max('id');
        if (Schema::hasTable('rooms')) {
            $highest = max($highest, (int) DB::table('rooms')->max('id'));
        }
        $floor = $highest + self::GAP;

        $current = (int) DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))->where('TABLE_NAME', 'f_live__streams')->value('AUTO_INCREMENT');

        if ($current < $floor) {
            DB::statement('ALTER TABLE f_live__streams AUTO_INCREMENT = ' . $floor);
        }
    }

    public function down(): void
    {
    }
};
