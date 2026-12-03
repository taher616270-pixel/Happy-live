<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_settings', function (Blueprint $table) {
            $table->boolean("chat_with_following")->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('chat_settings', function (Blueprint $table) {
        });
    }
};
