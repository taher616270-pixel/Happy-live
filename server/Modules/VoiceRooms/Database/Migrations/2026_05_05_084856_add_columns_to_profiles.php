<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // the profile columns are the base's (2026_10_21_100000 ensures them): a base installed alone already has them
        Schema::table('profiles', function (Blueprint $table) {
            foreach (['avatar_thumb', 'avatar_medium', 'avatar_large'] as $column) {
                if (! Schema::hasColumn('profiles', $column)) {
                    $table->string($column)->nullable();
                }
            }
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->string('avatar_thumb')->nullable();
            $table->string('avatar_medium')->nullable();
            $table->string('avatar_large')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // profiles.avatar_* belong to the base (2026_10_21_100000 ensures them), so they are never dropped here
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn(['avatar_thumb', 'avatar_medium', 'avatar_large']);
        });
    }
};
