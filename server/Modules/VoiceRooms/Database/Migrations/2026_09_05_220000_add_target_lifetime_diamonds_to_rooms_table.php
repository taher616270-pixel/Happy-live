<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The unified Room Target feature (تارجت الغرفة) needs a counter of diamonds a
 * room's hosts have ever received, incremented in real time as gifts land
 * (SendGiftService::send(), the same place the receivers' own diamond ledger
 * is credited) so a tier can be detected the moment it is crossed instead of
 * waiting on a nightly batch (Room Cup's model: Modules/RoomCup/Console/
 * CalculateRoomCupRewards only ever looks at yesterday/last week/last month).
 *
 * rooms.total_diamond already exists but nothing writes to it (verified: zero
 * increment/save sites touch it outside migrations) - it cannot be reused as
 * a live counter without first auditing every reader of the dead column, so
 * this is a new column instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->unsignedBigInteger('target_lifetime_diamonds')->default(0)
                ->after('total_diamond')
                ->comment('Ever-increasing diamonds credited to this room\'s hosts; feeds Room Target tier detection. Never reset.');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('target_lifetime_diamonds');
        });
    }
};
