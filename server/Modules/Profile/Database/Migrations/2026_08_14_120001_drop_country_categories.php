<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The country-categories feature is gone (owner-approved 2026-08-14; the admin pages, models and every reader were deleted, GET /countries/categories
 * keeps answering an empty list for the published APK). This drops its storage: the countries.country_category_id column and the country_categories
 * table. It is the country part of 2026_08_14_120000, which left the base when the countries moved here; a server that ran that one has nothing
 * to do. Every step is guarded. down() restores the structures their create migrations defined.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('countries') && Schema::hasColumn('countries', 'country_category_id')) {
            Schema::table('countries', function (Blueprint $table) {
                $table->dropColumn('country_category_id');
            });
        }

        Schema::dropIfExists('country_categories');
    }

    public function down(): void
    {
        if (Schema::hasTable('countries') && ! Schema::hasColumn('countries', 'country_category_id')) {
            Schema::table('countries', function (Blueprint $table) {
                // As created by 2025_12_29_143018 (unsignedBigInteger, nullable).
                $table->unsignedBigInteger('country_category_id')->nullable();
            });
        }

        if (! Schema::hasTable('country_categories')) {
            // As created by 2025_12_29_135641.
            Schema::create('country_categories', function (Blueprint $table) {
                $table->id();
                $table->json('title');
                $table->string('type');
                $table->bigInteger('sort')->default(0);
                $table->timestamps();
            });
        }
    }
};
