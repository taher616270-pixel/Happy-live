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
        // guarded (11-14): a server whose users already carry the column from the old single app, with no line of this migration
        // in `migrations` (appgo-test, Meow Live, the clients), refused the whole agencies install with 1060 Duplicate column
        if (Schema::hasColumn('users', 'join_agency_date')) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->string('join_agency_date')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('join_agency_date');
        });
    }
};
