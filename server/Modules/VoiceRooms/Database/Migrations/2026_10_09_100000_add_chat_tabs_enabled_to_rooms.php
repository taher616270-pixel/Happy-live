<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('rooms', 'chat_tabs_enabled')) {
            return;
        }

        // Constant-default ADD COLUMN: INSTANT on MySQL 8 / MariaDB 10.3+, no table rebuild or lock.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE rooms ADD COLUMN chat_tabs_enabled TINYINT(1) NOT NULL DEFAULT 0, ALGORITHM=INSTANT');
            return;
        }

        Schema::table('rooms', function (Blueprint $table) {
            $table->boolean('chat_tabs_enabled')->default(false);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('rooms', 'chat_tabs_enabled')) {
            Schema::table('rooms', fn (Blueprint $t) => $t->dropColumn('chat_tabs_enabled'));
        }
    }
};
