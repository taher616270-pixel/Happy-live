<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * On this server the rooms table exists without its `type` column (the
 * voice_rooms migration that adds it is recorded as run), so the room list
 * fails with "Unknown column 'type'". Add it back, idempotently; a healthy
 * database is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rooms') && ! Schema::hasColumn('rooms', 'type')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->string('type', 20)->default('audio');
            });
        }
    }

    public function down(): void
    {
        // nothing: the column is the rooms' own
    }
};
