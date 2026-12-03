<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-11/12: the strip a costly gift draws across the app depends on what the gift is worth: "from 2000 to 9999 this strip, from
 * 10,000 to 19,999 that one, and so on", with a default strip for the rest. One row per range. A coin value holds up to 9x10^15 (big numbers
 * rule 2026-11-16), so both ends are BIGINT; no `max_coins` means "and above" (only the last range may leave it open).
 *
 * New table: nothing existing is touched. down() drops only this table (it holds nothing but what an admin typed on the new screen).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_gifts__banner_ranges')) {
            return;
        }

        Schema::create('f_gifts__banner_ranges', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('min_coins');
            $table->unsignedBigInteger('max_coins')->nullable();
            $table->string('banner_image', 255);
            $table->string('image_type', 32)->default('image');
            $table->boolean('status')->default(true);
            $table->timestamps();

            $table->index(['status', 'min_coins'], 'f_gifts__banner_ranges_status_min_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_gifts__banner_ranges');
    }
};
