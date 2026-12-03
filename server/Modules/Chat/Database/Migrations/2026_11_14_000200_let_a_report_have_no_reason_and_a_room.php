<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_reports')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE chat_reports MODIFY reason VARCHAR(32) NULL');
        }

        if (! Schema::hasColumn('chat_reports', 'chat_room_id')) {
            Schema::table('chat_reports', function (Blueprint $table) {
                $table->unsignedBigInteger('chat_room_id')->nullable()->after('reported_user_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_reports')) {
            return;
        }

        if (Schema::hasColumn('chat_reports', 'chat_room_id')) {
            Schema::table('chat_reports', function (Blueprint $table) {
                $table->dropColumn('chat_room_id');
            });
        }

        if (DB::getDriverName() === 'mysql') {
            DB::table('chat_reports')->whereNull('reason')->update(['reason' => 'other']);
            DB::table('chat_reports')->whereNotIn('reason', ['abuse', 'harassment', 'fraud', 'inappropriate_content', 'spam', 'other'])->update(['reason' => 'other']);
            DB::statement("ALTER TABLE chat_reports MODIFY reason ENUM('abuse','harassment','fraud','inappropriate_content','spam','other') NOT NULL");
        }
    }
};
