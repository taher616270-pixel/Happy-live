<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The profiles table is this feature's: one picture/birthday/place row per user (the gender is the user's own column, the base's). The base schema no longer carries it, so a base installed
 * alone has no such table; a server that had it (every server before the separation) keeps it untouched: the guard skips the create there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('profiles')) {
            return;
        }

        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('avatar')->nullable();
            $table->dateTime('birthday')->nullable();
            $table->string('country')->nullable();
            $table->timestamps();
            $table->string('image_id')->nullable();
            $table->integer('image_size')->nullable();
            $table->string('avatar_thumb')->nullable();
            $table->string('avatar_medium')->nullable();
            $table->string('avatar_large')->nullable();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        // a server that had the table before this migration owns its data: it is never dropped here
    }
};
