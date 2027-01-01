<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The user's own ON/OFF choice of a switchable privilege (#1309): one row per user and type, absent = ON. A new table: nothing on a live table changes. */
    public function up(): void
    {
        if (Schema::hasTable('user_privilege_switches')) {
            return;
        }

        Schema::create('user_privilege_switches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedTinyInteger('type');
            $table->boolean('is_on')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_privilege_switches');
    }
};
