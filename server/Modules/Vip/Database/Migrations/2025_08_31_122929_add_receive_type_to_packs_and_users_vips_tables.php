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
        // the base (2026_10_21_100000) may already have added packs.receive_type on a server that never ran this file; packs is the
        // inventory feature's table, absent on a server without it
        if (Schema::hasTable('packs') && ! Schema::hasColumn('packs', 'receive_type')) {
            Schema::table('packs', function (Blueprint $table) {
                $table->string('receive_type')->nullable();
            });
        }

        if (! Schema::hasColumn('users_vips', 'receive_type')) {
            Schema::table('users_vips', function (Blueprint $table) {
                $table->string('receive_type')->nullable();
            });
        }
    }

    public function down(): void
    {
        // packs.receive_type belongs to the base (2026_10_21_100000 ensures it), so it is never dropped here
        if (Schema::hasColumn('users_vips', 'receive_type')) {
            Schema::table('users_vips', function (Blueprint $table) {
                $table->dropColumn('receive_type');
            });
        }
    }
};
