<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'online')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('online')->after('id')->default(false);

        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('online')->after('id')->default(false);
        });
    }
};
