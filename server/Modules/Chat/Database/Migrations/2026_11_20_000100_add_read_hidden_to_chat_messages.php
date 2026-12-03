<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('chat_messages', 'read_hidden')) {
            return;
        }

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->boolean('read_hidden')->default(false);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('chat_messages', 'read_hidden')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->dropColumn('read_hidden');
            });
        }
    }
};
