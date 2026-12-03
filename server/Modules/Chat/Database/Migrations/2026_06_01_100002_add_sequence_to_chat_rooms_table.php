<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_rooms', function (Blueprint $table) {
            if (!Schema::hasColumn('chat_rooms', 'last_seq')) {
                $table->unsignedBigInteger('last_seq')->default(0)->after('type');
            }
            if (!Schema::hasColumn('chat_rooms', 'last_message_id')) {
                $table->unsignedBigInteger('last_message_id')->nullable()->after('last_seq');
            }
            if (!Schema::hasColumn('chat_rooms', 'last_message_at')) {
                $table->timestamp('last_message_at')->nullable()->after('last_message_id');
            }
        });

        DB::statement("ALTER TABLE `chat_rooms` MODIFY `type` VARCHAR(20) NOT NULL DEFAULT 'friends'");
    }

    public function down(): void
    {
        Schema::table('chat_rooms', function (Blueprint $table) {
            $columns = ['last_message_at', 'last_message_id', 'last_seq'];
            foreach ($columns as $column) {
                if (Schema::hasColumn('chat_rooms', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        DB::statement("ALTER TABLE `chat_rooms` MODIFY `type` VARCHAR(255) NOT NULL DEFAULT 'friends'");
    }
};
