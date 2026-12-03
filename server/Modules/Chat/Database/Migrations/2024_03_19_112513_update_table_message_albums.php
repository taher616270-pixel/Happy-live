<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('message_albums', function (Blueprint $table) {
            $table->string('frame')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('message_albums', function (Blueprint $table) {
            $table->string('frame')->nullable();
        });
    }
};
