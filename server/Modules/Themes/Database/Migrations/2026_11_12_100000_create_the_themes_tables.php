<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A theme is a name and one look per page the features declared (slots.theme_looks). Add-only: two new tables, nothing of the base is
 * touched. No theme is seeded: the admin builds one, or makes one from a ready-made template.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('f_themes__themes')) {
            Schema::create('f_themes__themes', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                // the app_ui_variant an app that predates themes still reads for this theme; null for a theme the admin built new
                $table->string('legacy_variant', 40)->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('f_themes__theme_looks')) {
            Schema::create('f_themes__theme_looks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('theme_id');
                $table->string('point', 80);
                $table->string('look_id', 60);
                $table->timestamps();
                $table->unique(['theme_id', 'point']);
                $table->foreign('theme_id')->references('id')->on('f_themes__themes')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('f_themes__theme_looks');
        Schema::dropIfExists('f_themes__themes');
    }
};
