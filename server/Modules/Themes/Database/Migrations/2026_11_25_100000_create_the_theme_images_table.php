<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The pictures a theme brings with it (the header image of the rooms home, light and dark): stored with the theme, so they go when the theme is changed or deleted and are never a
 * picture of the whole app. Add-only: one new table, nothing existing is touched.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('f_themes__theme_images')) {
            Schema::create('f_themes__theme_images', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('theme_id');
                $table->string('slot', 40);
                $table->string('mode', 10);
                $table->string('path', 255);
                $table->timestamps();
                $table->unique(['theme_id', 'slot', 'mode']);
                $table->foreign('theme_id')->references('id')->on('f_themes__themes')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('f_themes__theme_images');
    }
};
