<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The pictures an admin uploaded in place of an app icon (Settings > App icons), one row per icon key. No row = the picture bundled in the app.
     * The key is the icon's own name (<slug>.<surface>.<name>[.<state>]); the feature is its first part, kept for the panel's grouping and clean-up.
     */
    public function up(): void
    {
        if (Schema::hasTable('app_icons')) {
            return;
        }

        Schema::create('app_icons', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->unique('app_icons_key_unique');
            $table->string('feature', 64)->index('app_icons_feature_index');
            $table->string('surface', 32);
            $table->string('path', 255);
            $table->string('mime', 40);
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('bytes')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        // a table of the admin's uploads is never dropped by a rollback
    }
};
