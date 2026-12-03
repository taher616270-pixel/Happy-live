<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('chat_messages', 'forwarded')) {
            return;
        }

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->boolean('forwarded')->default(false);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('chat_messages', 'forwarded')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->dropColumn('forwarded');
            });
        }
    }
};
