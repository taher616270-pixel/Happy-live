<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('notification_templates') || ! Schema::hasColumn('notification_templates', 'type_key')) {
            return;
        }
        DB::table('notification_templates')->where('key', 'chat.message')->whereNull('type_key')->update(['type_key' => 'chat.message']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('notification_templates') || ! Schema::hasColumn('notification_templates', 'type_key')) {
            return;
        }
        DB::table('notification_templates')->where('key', 'chat.message')->where('type_key', 'chat.message')->update(['type_key' => null]);
    }
};
