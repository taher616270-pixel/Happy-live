<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('chat_messages', 'link_preview_image')) {
            return;
        }

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->char('link_preview_image', 40)->nullable()->index('chat_messages_link_preview_image_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('chat_messages', 'link_preview_image')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->dropIndex('chat_messages_link_preview_image_idx');
                $table->dropColumn('link_preview_image');
            });
        }
    }
};
