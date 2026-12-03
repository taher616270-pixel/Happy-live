<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The owner's switch for the chat tabs of his stream (the same flag the rooms had, now the stream's own). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_live__streams') || Schema::hasColumn('f_live__streams', 'chat_tabs_enabled')) {
            return;
        }

        Schema::table('f_live__streams', function (Blueprint $table) {
            $table->boolean('chat_tabs_enabled')->default(false);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('f_live__streams', 'chat_tabs_enabled')) {
            Schema::table('f_live__streams', fn (Blueprint $t) => $t->dropColumn('chat_tabs_enabled'));
        }
    }
};
