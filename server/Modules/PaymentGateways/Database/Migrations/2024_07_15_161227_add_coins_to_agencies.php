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
        // a server without the agencies feature has no agencies table: nothing to add to (and a column that is there stays)
        if (! Schema::hasTable('agencies') || Schema::hasColumn('agencies', 'coins')) {
            return;
        }

        Schema::table('agencies', function (Blueprint $table) {
            $table->integer('coins')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
           $table->dropColumn('coins');
        });
    }
};
