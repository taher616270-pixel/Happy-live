<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A country manager's booking writes only the row it created, and only for the country that booked it: `home_carousel_displays.booked_country_id` is
 * that country (null = the row is nobody's booking: an admin's, or one edited by an admin since). It replaces `country_booked`, the yes/no mark the
 * migration 2026_11_09_100000 added: a mark with no country cannot tell the country that booked the row from another country that has the same banner.
 * A row that carried the mark has no country to give it, so it becomes nobody's and no booking rewrites it; the mark was only ever written by that
 * migration's code and nothing else has read it. down() puts the old column back empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('home_carousel_displays')) {
            return;
        }
        if (! Schema::hasColumn('home_carousel_displays', 'booked_country_id')) {
            Schema::table('home_carousel_displays', fn (Blueprint $table) => $table->unsignedBigInteger('booked_country_id')->nullable());
        }
        if (Schema::hasColumn('home_carousel_displays', 'country_booked')) {
            Schema::table('home_carousel_displays', fn (Blueprint $table) => $table->dropColumn('country_booked'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('home_carousel_displays') && ! Schema::hasColumn('home_carousel_displays', 'country_booked')) {
            Schema::table('home_carousel_displays', fn (Blueprint $table) => $table->boolean('country_booked')->default(false));
        }
    }
};
