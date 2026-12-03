<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The one country catalogue carries the country's name in every language the
 * product speaks: {"en":"Egypt","ar":"مصر",...}. The legacy `name` (Arabic)
 * and `e_name` (English) columns stay as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('countries') || Schema::hasColumn('countries', 'translations')) {
            return;
        }

        Schema::table('countries', function (Blueprint $table) {
            $table->json('translations')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('countries') && Schema::hasColumn('countries', 'translations')) {
            Schema::table('countries', function (Blueprint $table) {
                $table->dropColumn('translations');
            });
        }
    }
};
