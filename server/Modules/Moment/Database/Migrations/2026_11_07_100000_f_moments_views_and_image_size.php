<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per (moment, viewer): a view counts once for each user. The gallery keeps the picture's size so the card is laid out before the picture loads.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_moments__views')) {
            Schema::create('f_moments__views', function (Blueprint $table) {
                $table->id();
                $table->foreignId('moment_id')->constrained('moment')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->timestamp('created_at')->nullable();
                $table->unique(['moment_id', 'user_id']);
                $table->index('user_id');
            });
        }

        if (Schema::hasTable('moment_galleries') && ! Schema::hasColumn('moment_galleries', 'width')) {
            Schema::table('moment_galleries', function (Blueprint $table) {
                $table->unsignedInteger('width')->nullable();
                $table->unsignedInteger('height')->nullable();
            });
        }

        if (! Schema::hasIndex('moment', 'moment_created_at_index')) {
            Schema::table('moment', function (Blueprint $table) {
                $table->index('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('f_moments__views');
        if (Schema::hasColumn('moment_galleries', 'width')) {
            Schema::table('moment_galleries', function (Blueprint $table) {
                $table->dropColumn(['width', 'height']);
            });
        }
        if (Schema::hasIndex('moment', 'moment_created_at_index')) {
            Schema::table('moment', function (Blueprint $table) {
                $table->dropIndex('moment_created_at_index');
            });
        }
    }
};
