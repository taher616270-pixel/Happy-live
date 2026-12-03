<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const FIRST = '2024_01_08_083301_create_chat_rooms_table';

    public function up(): void
    {
        $createdIn = DB::table('migrations')->where('migration', self::FIRST)->value('batch');
        if ((int) $createdIn >= (int) DB::table('migrations')->max('batch')) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Chat Feature',
            'slug' => 'chat',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
    }
};
