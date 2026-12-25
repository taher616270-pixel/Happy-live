<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's rule (11-16): an amount holds 9e15 (a buyer who sets $1 = 50,000,000 coins passes an int's 2,147,483,647 with one gift).
 * rooms.exp, rooms.total_game_coins and room_private_messages.price become BIGINT, keeping their nullability and default.
 *
 * Widening loses nothing, and the rows that exist are copied first (id and the amounts) into f_voice_rooms__room_amounts_backup_20261116 and
 * f_voice_rooms__private_message_price_backup_20261116 (no backup is made for an empty table or when it already exists), so an upgrade keeps
 * its data either way.
 *
 * down() leaves the wide columns as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rooms') && Schema::hasColumn('rooms', 'exp') && Schema::hasColumn('rooms', 'total_game_coins')) {
            if (! Schema::hasTable('f_voice_rooms__room_amounts_backup_20261116')) {
                if (DB::table('rooms')->exists()) {
                    Schema::create('f_voice_rooms__room_amounts_backup_20261116', function (Blueprint $table) {
                        $table->unsignedBigInteger('id')->primary();
                        $table->bigInteger('exp')->nullable();
                        $table->bigInteger('total_game_coins')->default(0);
                    });
                    DB::table('f_voice_rooms__room_amounts_backup_20261116')->insertUsing(['id', 'exp', 'total_game_coins'], DB::table('rooms')->select('id', 'exp', 'total_game_coins'));
                }
            }
            Schema::table('rooms', function (Blueprint $table) {
                $table->bigInteger('exp')->nullable()->change();
                $table->bigInteger('total_game_coins')->default(0)->change();
            });
        }

        if (Schema::hasTable('room_private_messages') && Schema::hasColumn('room_private_messages', 'price')) {
            if (! Schema::hasTable('f_voice_rooms__private_message_price_backup_20261116')) {
                if (DB::table('room_private_messages')->exists()) {
                    Schema::create('f_voice_rooms__private_message_price_backup_20261116', function (Blueprint $table) {
                        $table->unsignedBigInteger('id')->primary();
                        $table->bigInteger('price')->nullable();
                    });
                    DB::table('f_voice_rooms__private_message_price_backup_20261116')->insertUsing(['id', 'price'], DB::table('room_private_messages')->select('id', 'price'));
                }
            }
            Schema::table('room_private_messages', function (Blueprint $table) {
                $table->bigInteger('price')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // A wide column is not narrowed back: it would cut a value the rule exists to keep (the ratchet also forbids declaring a narrow amount).
    }
};
