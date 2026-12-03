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
      
            Schema::table('rooms', function (Blueprint $table) {
                $table->integer('image_size')->nullable(); 
            });
    
            // profiles.image_size is the base's (2026_10_21_100000_ensure_the_base_columns_the_moved_migrations_added puts it on a base
            // installed alone): a base that has it already keeps it
            if (! Schema::hasColumn('profiles', 'image_size')) {
                Schema::table('profiles', function (Blueprint $table) {
                    $table->integer('image_size')->nullable();
                });
            }
    
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('image_size');
        });

        // profiles.image_size belongs to the base (2026_10_21_100000 ensures it), so it is never dropped here
    }
};
