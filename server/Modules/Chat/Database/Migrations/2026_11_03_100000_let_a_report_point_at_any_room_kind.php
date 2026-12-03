<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_reports') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE chat_reports MODIFY target_type VARCHAR(32) NOT NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_reports') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::table('chat_reports')->whereNotIn('target_type', ['message', 'group', 'user'])->update(['target_type' => 'group']);
        DB::statement("ALTER TABLE chat_reports MODIFY target_type ENUM('message','group','user') NOT NULL");
    }
};
