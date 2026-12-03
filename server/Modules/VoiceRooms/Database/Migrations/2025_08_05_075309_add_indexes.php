<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->index(['room_status', 'type', 'pin']);
            $table->index(['room_status', 'top_room', 'pin', 'hour_hot']);
            $table->index(['room_status', 'type', 'pin', 'hour_hot']);
            $table->index('pin', 'hour_hot');
            $table->index(['created_at']);
            $table->index(['session']);
            $table->index(['is_top']);
            $table->index(['id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index(['id', 'deleted_at']);
            // the country column is the country feature's: a server without it has nothing to index
            if (Schema::hasColumn('users', 'country_id')) {
                $table->index(['id', 'country_id', 'lat', 'long']);
            }
        });

        // packs is the inventory feature's table: a server without it has nothing to index
        if (Schema::hasTable('packs')) {
            Schema::table('packs', function (Blueprint $table) {
                $table->index(['user_id', 'type', 'is_used', 'expire', 'deleted_at']);
                $table->index(['type', 'is_used', 'expire']);
            });
        }

        Schema::table('room_visitors', function (Blueprint $table) {
            $table->index(['room_id']);
        });
    }

    public function down(): void
    {
        Schema::table('room_visitors', fn (Blueprint $t) => $t->dropIndex(['room_id']));
        if (Schema::hasTable('packs')) {
            Schema::table('packs', function (Blueprint $t) {
                $t->dropIndex(['user_id', 'type', 'is_used', 'expire', 'deleted_at']);
                $t->dropIndex(['type', 'is_used', 'expire']);
            });
        }

        Schema::table('users', function (Blueprint $t) {
            $t->dropIndex(['id', 'deleted_at']);
            if (Schema::hasColumn('users', 'country_id')) {
                $t->dropIndex(['id', 'country_id', 'lat', 'long']);
            }
        });

        Schema::table('rooms', function (Blueprint $t) {
            $t->dropIndex(['room_status', 'type', 'pin']);
            $t->dropIndex(['room_status', 'top_room', 'pin', 'hour_hot']);
            $t->dropIndex(['room_status', 'type', 'pin', 'hour_hot']);
            $t->dropIndex('pin', 'hour_hot');
            $t->dropIndex(['created_at']);
            $t->dropIndex(['session']);
            $t->dropIndex(['is_top']);
            $t->dropIndex(['id']);
        });
    }

};
