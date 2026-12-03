<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('chat_messages', 'link_preview')) {
            return;
        }

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->json('link_preview')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('chat_messages', 'link_preview')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->dropColumn('link_preview');
            });
        }
    }
};
