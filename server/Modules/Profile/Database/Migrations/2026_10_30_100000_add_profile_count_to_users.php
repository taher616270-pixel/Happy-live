<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The number of photos a user has put on his profile: the picture's file name carries it (so a new photo is a new address), and every upload
 * of the profile adds one. The column was created by the social feature's migration, so a server with the profile and without the social
 * feature had no such column and every upload failed with a server error. It belongs to the profile: this adds it when it is not there
 * (a server that had it keeps its column and its numbers; running this again changes nothing).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'profile_count')) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->integer('profile_count')->default(0);
        });
    }

    public function down(): void
    {
        // nothing to undo: the column holds the numbers the picture file names carry, and a server that had it before keeps it
    }
};
